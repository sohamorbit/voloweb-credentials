<?php

namespace App\Offers;

use App\Communication\Hub;
use App\Communication\Letter;
use App\Communication\Postbox;
use App\Communication\Transport;
use App\Support\ModuleCatalog;
use App\Support\Portal;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class OfferMail
{
    public static function identity(string $key, ?string $address = null): object
    {
        if (! Hub::enabled() || ! in_array($key, ['careers', 'internships'], true)) {
            Portal::error('Enable Communication Center and choose Careers or Internships.');
        }
        $sender = DB::table('com_senders')->where('code', $key)->firstOrFail();
        Postbox::ready($sender);
        if ($address !== null && $address !== $sender->email) {
            Portal::error('The approved sender changed. Review delivery in HR.');
        }

        return $sender;
    }

    /** Read-only preflight. Never open an SMTP connection when staff view an offer. */
    public static function readiness(): array
    {
        $result = [];
        $enabled = Hub::enabled();
        $live = $enabled && (bool) Hub::prefs()['live'];
        foreach (['internships' => 'Internships', 'careers' => 'Careers'] as $key => $label) {
            $issue = null;
            $s = $enabled ? DB::table('com_senders')->where('code', $key)->first() : null;
            if (! $enabled) {
                $issue = 'Enable Communication Center.';
            } elseif (! $s || ! DB::table('com_accounts')->where('code', $s->account)->exists()) {
                $issue = 'Configure the SMTP account.';
            } else {
                try {
                    // Keep the global switch separate so both outstanding steps are visible.
                    Postbox::ready($s, true);
                    if (! $s->tested) {
                        $issue = 'Select “Send test to my inbox” for this sender.';
                    }
                } catch (ValidationException $e) {
                    $issue = $e->errors()['communication'][0] ?? 'Review sender authorization.';
                }
            }
            $result[$key] = [
                'label' => $label,
                'issue' => $issue,
                'live' => $live,
                'ready' => $live && $issue === null,
                'email' => $s?->email,
            ];
        }

        return $result;
    }

    private static function send(object $o, object $sender, string $to, string $subject, string $body, array $context, array $files = []): string
    {
        $subject .= ' · '.$o->reference;
        $context += [
            'section' => 'Private offer',
            'reference' => $o->reference,
            'role' => $o->data['profile']['designation'],
        ];
        $letter = Letter::brand(Hub::prefs(), $sender, $subject, $body, '', [], false, $context);
        $letter['to'] = $to;
        Cache::lock('com-limits', 10)->block(3, fn () => Hub::limit($o->approver));

        return Transport::submit($sender, $letter, $files);
    }

    public static function invite(object $o, string $key, int $actor): void
    {
        if (! in_array($o->state, ['Approved', 'Expired', ...Offers::OPEN]) || Offers::deadline($o)->isPast()) {
            Portal::error('This offer is closed or past its acceptance deadline.');
        }
        Offers::samePerson($o);
        Offers::bytes($o);
        $sender = self::identity($key);
        $recipient = $o->data['profile']['email'];
        if (strcasecmp($recipient, $sender->email) === 0) {
            Portal::error('Choose distinct candidate and issuer mailboxes.');
        }
        $token = bin2hex(random_bytes(32));
        $expiry = Offers::deadline($o)->min(now('UTC')->addHours(72));
        $base = rtrim(config('app.url'), '/');
        if (! str_starts_with($base, 'https://') && ! app()->environment(['local', 'testing'])) {
            Portal::error('Configure the secure HTTPS application URL first.');
        }
        $url = $base.'/sign#'.$token;
        $body = '<p>Hello '.e($o->data['name']).',</p><p>'.e($o->data['org']['organization']).' has prepared an offer for you. Open the private link and enter the code we send to this email address. You can then read and download the letter before deciding whether to sign or decline.</p>';
        $id = self::send($o, $sender, $recipient, 'Private offer for review', $body, [
            'mode' => 'invitation',
            'label' => 'Action requested',
            'heading' => 'Your offer is ready to review',
            'preview' => 'Review your private letter and respond by the deadline.',
            'url' => $url,
            'expiry' => $expiry->setTimezone(Portal::settings()['timezone'])->format('j M Y, g:i a T'),
        ]);
        DB::table('hr_offers')->where('id', $o->id)->update([
            'sender' => $key,
            'mailbox' => $sender->email,
            'generation' => $o->generation + 1,
            'token_hash' => hash('sha256', $token),
            'expires' => $expiry->toDateTimeString(),
            'otp' => null,
            'challenge' => null,
            'otp_until' => null,
            'attempts' => 0,
        ]);
        Offers::state($o, 'Sent', $actor, ($o->generation ? 'Replacement' : 'Initial').' invitation · '.$sender->email.' · '.$id);
    }

    public static function code(object $o, string $code): void
    {
        self::send(
            $o,
            self::identity($o->sender, $o->mailbox),
            $o->data['profile']['email'],
            'Your private offer code',
            'Enter this code on the private signing page you just opened. Only use it for your own offer.',
            [
                'mode' => 'otp',
                'section' => 'Account security',
                'code' => $code,
                'heading' => 'Verify your email address',
                'preview' => 'Your one-time code expires in 10 minutes.',
            ]
        );
    }

    public static function work(?int $only = null): void
    {
        if (! app(ModuleCatalog::class)->active('hr') || ! Schema::ready()) {
            return;
        }
        Offers::expire();
        if (! Hub::enabled() || ! Hub::prefs()['live']) {
            return;
        }
        $q = fn () => DB::table('hr_offer_copies');
        $q()->where('state', 'Sending')->where('updated_at', '<', now('UTC')->subMinutes(15))->update(['state' => 'Check provider']);
        $list = $q()->when($only, fn ($q) => $q->where('offer', $only))->where('state', 'Queued')->orderBy('id')->limit(4)->get();
        foreach ($list as $row) {
            $item = fn () => $q()->where('id', $row->id);
            if (! $item()->where('state', 'Queued')->update(['state' => 'Sending', 'attempts' => DB::raw('attempts+1'), 'updated_at' => now('UTC')])) {
                continue;
            }
            $state = 'Failed';
            $stage = 'offer';
            $msg = 'Check SMTP settings and the original sender.';
            try {
                $o = Offers::load($row->offer);
                if ($o->state !== 'Signed') {
                    throw new \LogicException();
                }
                $stage = 'sender';
                $sender = self::identity($o->sender, $o->mailbox);
                $to = $row->party === 'issuer' ? $o->mailbox : $o->data['profile']['email'];
                $stage = 'pdf';
                $file = Hub::file(Offers::bytes($o, true), $o->reference.'-signed.pdf');
                $body = $row->party === 'issuer'
                    ? '<p>'.e($o->data['name']).' accepted and signed the offer. The signed PDF is attached for your private HR records.</p>'
                    : '<p>Hello '.e($o->data['name']).',</p><p>Thank you for signing your offer. We’ve recorded your acceptance. Please save the attached PDF for your records.</p>';
                $stage = 'dispatch';
                $msg = self::send($o, $sender, $to, 'Signed offer letter', $body, [
                    'mode' => 'signed',
                    'heading' => $row->party === 'issuer' ? 'Offer accepted and signed' : 'Your signed offer letter',
                    'preview' => 'A private copy of the signed letter is attached.',
                ], [$file]);
                $state = 'Sent';
            } catch (ValidationException $e) {
                $msg = $e->errors()['signed_pdf'][0] ?? $e->errors()['communication'][0] ?? $e->errors()['form'][0] ?? $msg;
                if (str_contains($msg, 'uncertain')) {
                    $state = 'Check provider';
                }
            } catch (\Throwable $failure) {
                $incident = strtoupper(bin2hex(random_bytes(5)));
                logger()->error('Signed offer copy interrupted', [
                    'reference' => $incident,
                    'stage' => $stage,
                    'exception' => $failure::class,
                    'source' => basename($failure->getFile()).':'.$failure->getLine(),
                ]);
                if ($stage === 'dispatch') {
                    $state = 'Check provider';
                    $msg = 'Delivery is uncertain. Check the provider log before retrying. Reference '.$incident.'.';
                } else {
                    $msg = 'The copy could not be prepared. No email was submitted. Reference '.$incident.'.';
                }
            }
            $item()->update(['state' => $state, 'updated_at' => now('UTC')]);
            Offers::event($row->offer, 'Signed copy · '.$row->party.' · '.$state, null, $msg);
        }
    }
}
