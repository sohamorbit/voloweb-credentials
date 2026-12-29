<?php

namespace App\Communication;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\DataPart;

final class Transport
{
    public static function account(string $key): ?array
    {
        $raw = DB::table('com_accounts')->where('code', $key)->value('secret');

        return $raw ? Crypt::decrypt($raw) : null;
    }

    // Only return fixed messages. Server replies and exception text may contain credentials.
    private static function diagnosis(\Throwable $problem, bool $zepto): string
    {
        $reason = strtolower($problem->getMessage());
        $code = (int) $problem->getCode();
        if ($code === 535 || $code === 534) {
            return "SMTP $code · Login rejected. ".($zepto
                ? 'Use a matching username and password from the same ZeptoMail Agent. Check account status, credits and sending IP rules.'
                : 'Check the SMTP login, account status and sending IP rules.');
        }
        if ($code === 530) {
            return 'SMTP 530 · The server requires a secure login. Check the SMTP endpoint and encryption mode.';
        }
        if ($code === 504 || $problem instanceof \UnexpectedValueException) {
            return 'SMTP AUTH unavailable. Check the submission hostname and ask the host whether outbound SMTP is redirected.';
        }
        if ($code >= 400 && $code < 500) {
            return "SMTP $code · Temporary refusal. Check the provider’s access limits and try again later.";
        }
        if ($code >= 500 && $code < 600) {
            return "SMTP $code · The provider refused the connection or login. Check the account and allowed sending IPs.";
        }

        return match (true) {
            str_contains($reason, 'certificate'), str_contains($reason, 'peer name'), str_contains($reason, 'did not match') => 'TLS certificate check failed. Check the SMTP hostname, PHP CA bundle and possible cPanel SMTP redirection. Keep certificate verification on.',
            str_contains($reason, 'timed out'), str_contains($reason, 'timeout') => 'SMTP timed out. Check outbound SMTP access on this port, the encryption mode and the provider IP allowlist.',
            str_contains($reason, 'refused'), str_contains($reason, 'unreachable'), str_contains($reason, 'permission denied'), str_contains($reason, 'no route'), str_contains($reason, 'operation not permitted') => 'SMTP port blocked, refused or unreachable. Ask your host to check outbound access to the provider on this port.',
            str_contains($reason, 'getaddrinfo'), str_contains($reason, 'resolve') => 'SMTP hostname lookup failed. Check the provider hostname and DNS on the hosting server.',
            str_contains($reason, 'tls required') => 'The server did not offer STARTTLS. Check the port and ask your host about SMTP redirection.',
            str_contains($reason, 'starttls'), str_contains($reason, 'ssl operation'), str_contains($reason, 'crypto'), str_contains($reason, 'handshake') => 'TLS negotiation failed. Check OpenSSL, the trusted CA bundle and the port and encryption combination.',
            str_contains($reason, 'closed unexpectedly'), str_contains($reason, 'empty code') => 'The SMTP server closed the connection early. Check the provider’s IP rules and the SMTP port and encryption mode.',
            $problem instanceof \Error => 'PHP could not start SMTP. Check the PHP socket functions, OpenSSL and the installed Symfony Mailer version.',
            default => 'Could not establish an authenticated SMTP session. Check the provider connection log and outbound mail policy.',
        };
    }

    public static function open(string $key): EsmtpTransport
    {
        $config = self::account($key);
        Hub::check($config, 'Configure the selected SMTP account first.');
        $host = strtolower(trim($config['host']));
        $zepto = $host === 'smtp.zeptomail.in';
        try {
            if ($zepto) {
                Hub::check(
                    in_array([(int) $config['port'], $config['security']], [[587, 'tls'], [465, 'ssl']], true),
                    'ZeptoMail requires port 587 with STARTTLS or port 465 with SSL / implicit TLS.'
                );
            }
            Hub::check(! empty($config['username']) && ! empty($config['smtp_pass']), 'Save the SMTP username and password first.');
            Hub::check(
                extension_loaded('openssl') && function_exists('stream_socket_client') && function_exists('stream_socket_enable_crypto'),
                'PHP SMTP support is missing. Ask your host to enable OpenSSL, stream_socket_client and stream_socket_enable_crypto.'
            );
            if (! app()->environment('testing')) {
                Hub::check(function_exists('gethostbynamel'), 'PHP hostname lookup is disabled. Ask the host to enable gethostbynamel.');
                $ips = gethostbynamel($host) ?: [];
                Hub::check(count($ips) > 0, 'SMTP DNS lookup failed. Check the provider hostname and public IPv4 resolution on this server.');
                foreach ($ips as $ip) {
                    Hub::check(filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE), 'Use the public SMTP hostname shown in your email provider settings.');
                }
            }
            $smtp = new class ($host, (int) $config['port'], $config['security'] === 'ssl') extends EsmtpTransport {
                public function authenticate(): void
                {
                    $this->start();
                    if (empty($this->getCapabilities()['AUTH'])) {
                        $this->stop();
                        throw new \UnexpectedValueException();
                    }
                }
            };
            $domain = parse_url((string) config('app.url'), PHP_URL_HOST);
            if (is_string($domain) && str_contains($domain, '.') && filter_var($domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
                $smtp->setLocalDomain($domain);
            }
            $smtp->setRequireTls(true)->setUsername($config['username'])->setPassword($config['smtp_pass']);
            $smtp->getStream()->setTimeout((float) $config['timeout']);
            $smtp->getStream()->setStreamOptions(['ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'allow_self_signed' => false,
                'peer_name' => $host,
            ]]);
            $smtp->authenticate();
        } catch (\Throwable $error) {
            DB::table('com_accounts')->where('code', $key)->update(['state' => 'Failed', 'checked' => now()]);
            if ($error instanceof ValidationException) {
                throw $error;
            }
            Hub::error(self::diagnosis($error, $zepto));
        }
        DB::table('com_accounts')->where('code', $key)->update(['state' => 'Connected', 'checked' => now()]);

        return $smtp;
    }

    public static function submit(object $sender, array $letter, array $files = [], ?callable $before = null): string
    {
        $message = (new Email())->from(new Address($sender->email, $sender->name))->replyTo($sender->reply)->to($letter['to'])->subject($letter['subject'])->html($letter['html'])->text($letter['plain']);
        if (! empty($letter['cc'])) {
            $message->cc(...$letter['cc']);
        }
        if (! empty($letter['bcc'])) {
            $message->bcc(...$letter['bcc']);
        }
        foreach ($letter['images'] ?? [] as $key => $image) {
            $message->addPart((new DataPart(base64_decode($image), $key.'.png', 'image/png'))->asInline()->setContentId($key.'@credentials.invalid'));
        }
        foreach ($files as $file) {
            $part = new DataPart(Hub::bytes($file), $file['name'], $file['mime']);
            if (isset($file['cid'])) {
                $part->setContentId($file['cid']);
            }
            $message->addPart($part);
        }
        $smtp = self::open($sender->account);
        try {
            if ($before) {
                $before();
            }
            $sent = $smtp->send($message);
            if (! $sent) {
                throw new \RuntimeException();
            }

            return substr($sent->getMessageId(), 0, 240);
        } catch (\Throwable) {
            Hub::error('SMTP acceptance is uncertain. Check the provider log before sending another copy.');
        } finally {
            try {
                $smtp->stop();
            } catch (\Throwable) {
            }
        }
    }

    public static function test(object $sender, string $to, ?string $code = null): string
    {
        Hub::limit(auth()->id());
        $body = $code
            ? 'Enter this code in Communication Center to confirm access to '.$sender->email.'.'
            : 'This is a test of the sending identity '.$sender->email.'. Reply to confirm reply routing. No personnel records are attached.';
        $subject = $code ? 'Confirm your sending address' : 'Test message from '.$sender->name;
        $context = $code
            ? [
                'mode' => 'mailbox',
                'section' => 'Sender verification',
                'code' => $code,
                'preview' => 'Your confirmation code expires in 10 minutes.',
            ]
            : ['section' => 'Email settings', 'heading' => 'Test your sending address'];
        $letter = Letter::brand(Hub::prefs(), $sender, $subject, e($body), '', [], false, $context);

        return self::submit($sender, ['to' => $to] + $letter);
    }
}
