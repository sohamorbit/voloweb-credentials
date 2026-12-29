<?php

namespace App\Support;

use App\Communication\Flow;
use App\Communication\Hub;
use App\Communication\Letter;
use App\Models\CredentialVersion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Mime\Part\DataPart;

class Delivery
{
    public static function send(string $kind, int $actor, ?CredentialVersion $version = null, ?array $draft = null, ?string $testTo = null): bool
    {
        if (Hub::enabled()) {
            return Flow::credential($kind, $actor, $version, $testTo);
        }
        $s = Portal::settings();
        $data = $version?->snapshot ?? $draft;
        if (! $data || HrPrivacy::privateRecord($data)) {
            return false;
        }
        $event = $testTo ? 'Test' : 'Delivery';
        $ok = false;
        try {
            if (! Portal::configureSmtp($s)) {
                throw new \RuntimeException();
            }
            $t = DB::table('email_templates')->whereName($kind)->firstOrFail();
            $url = $version?->link();
            $valid = $version?->validity() === 'valid';
            if (! $testTo && ! $valid && ! in_array($kind, ['revoked', 'verification'])) {
                throw new \RuntimeException();
            }
            $map = [
                '{title}' => $data['title'],
                '{name}' => $data['name'],
                '{organization}' => $data['organization'],
                '{number}' => $data['number'] ?? 'Pending',
            ];
            $body = strtr($t->body, $map);
            $subject = ($testTo ? '[DRAFT TEST] ' : '').strtr($t->subject, $map);
            $path = null;
            if ($t->attach && $valid) {
                $path = Storage::disk('local')->path($version->pdf);
                if (! is_file($path) || ! hash_equals($version->sha256, hash_file('sha256', $path))) {
                    throw new \RuntimeException();
                }
            }
            $prefs = [
                'company_name' => $s['organization'],
                'website_url' => $s['website'],
                'support' => $s['support'],
                'accent' => $s['accent'],
                'company_address' => $s['address'],
                'logo' => $s['logo'],
            ];
            $sender = (object) ['name' => $s['organization'].' Credentials'];
            $card = [
                'title' => $data['title'],
                'name' => $data['name'],
                'id' => $data['number'] ?? 'Pending',
                'status' => $version?->validity() ?? 'draft',
                'date' => $data['issue_date'] ?? '',
                'url' => $url ?? '',
                'download' => $valid && $s['downloads'],
                'linkedin' => '',
            ];
            $letter = Letter::brand($prefs, $sender, $subject, nl2br(e($body), false), '', $card, false, ['draft' => (bool) $testTo]);
            Mail::html($letter['html'], function ($msg) use ($data, $subject, $path, $testTo, $letter) {
                $msg->to($testTo ?? $data['email'])->subject($subject);
                $mime = $msg->getSymfonyMessage();
                $mime->text($letter['plain']);
                foreach ($letter['images'] as $key => $image) {
                    $mime->addPart((new DataPart(base64_decode($image), $key.'.png', 'image/png'))->asInline()->setContentId($key.'@credentials.invalid'));
                }
                if ($path) {
                    $msg->attach($path, ['as' => Renderer::filename($data), 'mime' => 'application/pdf']);
                }
            });
            $ok = true;
        } catch (\Throwable $e) {
            $ok = false;
        }
        DB::table('email_logs')->insert([
            'actor_id' => $actor,
            'version_id' => $version?->id,
            'event' => $event.($ok ? ' accepted by SMTP' : ' failed'),
            'detail' => $kind,
            'created_at' => now(),
        ]);

        return $ok;
    }
}
