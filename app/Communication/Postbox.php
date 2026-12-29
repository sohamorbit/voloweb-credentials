<?php

namespace App\Communication;

use App\Models\CredentialVersion;
use App\Models\User;
use App\Offers\OfferMail;
use App\Support\ModuleCatalog;
use App\Support\Portal;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class Postbox
{
    public const TABLE = 'com_messages';

    public const SENT = ['Sent', 'Delivered', 'Bounced'];

    public const UNKNOWN = 'Acceptance uncertain. Check the provider log. Automatic retry is blocked.';

    public static function input(object $row): array
    {
        return Crypt::decrypt($row->payload);
    }

    public static function ready(object $sender, bool $test = false): void
    {
        Hub::check($sender->verified && $sender->authorized_by, 'Verify this sender in Email Settings before sending.');
        Hub::check($sender->email === $sender->reply || DB::table('com_senders')->where('email', $sender->reply)->whereNotNull('verified')->exists(), 'The reply-to address needs verification.');
        Hub::check(User::find($sender->authorized_by)?->can('manage-modules'), 'Reauthorize this sender with an active Super Admin.');
        if (! $test) {
            $name = Library::SENDERS[$sender->code][0] ?? 'This sender';
            $issues = [];
            if (! $sender->tested) {
                $issues[] = $name.' needs a test. Open Sender Identities and select “Send test to my inbox”.';
            }
            if (! Hub::prefs()['live']) {
                $issues[] = 'Live email is off. After receiving the test, enable live sending in Notifications.';
            }
            Hub::check(! $issues, implode(' ', $issues));
        }
    }

    public static function save(array $i, User $u, string $action = 'draft', ?object $existing = null): int
    {
        Hub::check(in_array($action, ['draft', 'preview', 'test', 'send', 'schedule', 'queue'], true), 'Choose a delivery action.');
        $sending = in_array($action, ['send', 'schedule', 'queue', 'test']);
        $test = $action === 'test';
        $sender = Hub::senders($u)->get($i['sender']);
        Hub::check($sender && in_array($i['category'], Hub::categories($u), true), 'This sender or category is unavailable.');
        if (! empty($i['target'])) {
            if (str_starts_with($i['target'], 'hr:')) {
                Letter::hr((int) substr($i['target'], 3), $u);
            } else {
                Hub::check(Hub::admin($u) || $i['category'] === 'Credentials', 'Choose an authorized profile.');
            }
        }
        Hub::check(empty($i['request_id']) || ($i['category'] === 'Verification' && Hub::admin($u)), 'Verification requests require a Super Admin.');
        Hub::check(empty($i['document_id']) || $u->can('hr'), 'HR access required.');
        Hub::check(empty($i['version_id']) || $i['category'] === 'Credentials', 'Choose a credential category.');
        $i['body'] = Letter::clean($i['body'] ?? '');
        $i['files'] ??= [];
        if (! empty($i['version_id']) && empty($i['target'])) {
            $recipient = CredentialVersion::find($i['version_id'])?->credential?->recipient_id;
            if ($recipient) {
                $i['target'] = 'recipient:'.$recipient;
            }
        }
        $due = now('UTC');
        $state = 'Draft';
        $finger = null;
        if ($action === 'schedule') {
            Hub::check(! empty($i['when']), 'Choose a future delivery time.');
            $due = CarbonImmutable::createFromFormat('Y-m-d\TH:i', $i['when'], Portal::settings()['timezone'])->utc()->startOfMinute();
            Hub::check($due->isFuture(), 'Schedule a future time.');
            $state = 'Scheduled';
        } elseif ($sending) {
            $state = 'Queued';
        }
        $subject = $i['subject'] ?? '';
        $recipient = $i['to'] ?? '';
        if ($action !== 'draft') {
            $out = Letter::build($i, $u);
            $subject = $out['subject'];
            $recipient = $test ? $u->email : $out['to'];
            if ($sending) {
                self::ready($sender, $test);
                if ($test) {
                    Hub::check(Hub::admin($u) || (! $out['files'] && ! $out['cc'] && ! $out['bcc'] && $out['sender']->code !== 'founder'), 'Private test messages require a Super Admin.');
                }
                $i['stamp'] = $out['stamp'];
                $i['test'] = $test;
                $finger = hash('sha256', $out['stamp'].'|'.$recipient.'|'.(int) $test);
                if ($test) {
                    $subject = '[TEST] '.$subject;
                }
            }
        }
        if ($sending && ! $test) {
            Hub::check(! empty($i['approval']), 'Confirm the recipient, authorization and final content.');
        }
        $nonce = $existing?->nonce ?? ($i['nonce'] ?? (string) Str::uuid());
        $lock = 'com-save-'.($finger ?: $nonce);
        $i['files'] = Hub::persist($i['files']);
        try {
            $id = Cache::lock($lock, 30)->block(4, function () use ($i, $existing, $sending, $finger, $state, $sender, $subject, $recipient, $nonce, $u, $due, $test) {
                return DB::transaction(function () use ($i, $existing, $sending, $finger, $state, $sender, $subject, $recipient, $nonce, $u, $due, $test) {
                    if ($existing) {
                        $current = DB::table(self::TABLE)->lockForUpdate()->find($existing->id);
                        Hub::check($current && $current->state === 'Draft' && (int) $current->revision === (int) ($i['revision'] ?? 0), 'The draft changed. Reopen the latest copy.');
                    } else {
                        Hub::check(! DB::table(self::TABLE)->where('nonce', $nonce)->exists(), 'This request was already saved. Check Drafts or Delivery Logs.');
                    }
                    if ($finger) {
                        Hub::check(! DB::table(self::TABLE)->where('fingerprint', $finger)->where(function ($q) {
                            $q->whereIn('state', ['Queued', 'Scheduled', 'Sending'])->orWhere('error', self::UNKNOWN)->orWhere(fn ($q) => $q->whereIn('state', self::SENT)->where('sent', '>', now('UTC')->subMinutes(10)));
                        })->exists(), 'An identical email is already queued or was recently submitted. Check Delivery Logs.');
                    }
                    $data = [
                        'nonce' => $nonce,
                        'actor' => $existing?->actor ?? $u->id,
                        'approver' => $sending ? $u->id : null,
                        'category' => $i['category'],
                        'template' => $i['template'] ?? null,
                        'sender' => $sender->code,
                        'from_email' => $sender->email,
                        'recipient' => $recipient,
                        'subject' => $subject,
                        'target' => $i['target'] ?? null,
                        'version_id' => $i['version_id'] ?? null,
                        'request_id' => $i['request_id'] ?? null,
                        'document_id' => $i['document_id'] ?? null,
                        'payload' => Crypt::encrypt($i),
                        'state' => $state,
                        'due' => $sending ? $due : null,
                        'fingerprint' => $finger,
                        'updated_at' => now('UTC'),
                    ];
                    if ($existing) {
                        $id = $existing->id;
                        DB::table(self::TABLE)->where('id', $id)->update($data + ['revision' => $existing->revision + 1]);
                    } else {
                        $id = DB::table(self::TABLE)->insertGetId($data + ['created_at' => now('UTC')]);
                    }
                    Hub::event($test ? 'Test email queued' : ($data['request_id'] && $sending ? 'Verification response approved' : 'Email '.$state), $id, $data['request_id'], $u->id);

                    return $id;
                });
            });
        } catch (\Throwable $e) {
            $old = $existing ? array_column(self::input($existing)['files'], 'path') : [];
            foreach (array_diff(array_column($i['files'], 'path'), $old) as $path) {
                Storage::disk('local')->delete($path);
            }
            if ($e instanceof UniqueConstraintViolationException) {
                Hub::error('This message was already saved.');
            }
            throw $e;
        }
        if (in_array($action, ['test', 'send'])) {
            self::dispatch($id);
        }

        return $id;
    }

    public static function dispatch(int $id): void
    {
        if (! Hub::enabled()) {
            return;
        }
        $q = DB::table(self::TABLE)->where('id', $id);
        if (! (clone $q)->whereIn('state', ['Queued', 'Scheduled'])->where('due', '<=', now('UTC'))->update([
            'state' => 'Sending',
            'claimed' => now('UTC'),
            'attempts' => DB::raw('attempts + 1'),
            'updated_at' => now('UTC'),
        ])) {
            return;
        }
        $m = $q->first();
        $attempted = false;
        try {
            $u = User::find($m->approver);
            Hub::check($u?->active && $u->can('module-communication'), 'The approving account no longer has access.');
            $i = self::input($m);
            $test = ! empty($i['test']);
            if (! empty($i['automated'])) {
                Hub::check(DB::table('com_templates')->where('code', $m->template)->where('sender', $m->sender)->where('automate', true)->exists(), 'This workflow or sender changed. Review it manually.');
            }
            $letter = Letter::build($i, $u);
            $sender = $letter['sender'];
            self::ready($sender, $test);
            Hub::check(hash_equals($i['stamp'], $letter['stamp']), 'Source details, sender, signature or branding changed. Review a new draft.');
            if ($test) {
                Hub::check($u->email === $m->recipient, 'The test address has changed.');
                $letter['to'] = $u->email;
                $letter['subject'] = $m->subject;
                $letter['cc'] = $letter['bcc'] = [];
            }
            $to = [$letter['to'], ...$letter['cc'], ...$letter['bcc']];
            if (Hub::prefs()['stop_bounced']) {
                foreach ($to as $address) {
                    Hub::check(! DB::table(self::TABLE)->where(['recipient' => $address, 'state' => 'Bounced'])->exists(), 'A provider bounce was recorded for this address.');
                }
            }
            Cache::lock('com-limits', 10)->block(3, fn () => Hub::limit($u->id, count($to)));
            $messageId = Transport::submit($sender, $letter, $letter['files'], function () use (&$attempted) {
                $attempted = true;
            });
            $i['archive'] = [
                'html' => $letter['html'],
                'images' => $letter['images'],
                'cc' => $letter['cc'],
                'bcc' => $letter['bcc'],
                'attachments' => array_column($letter['files'], 'name'),
            ];
            DB::transaction(function () use ($q, $i, $messageId, $id, $m, $test) {
                $q->update([
                    'state' => 'Sent',
                    'error' => null,
                    'sent' => now('UTC'),
                    'updated_at' => now('UTC'),
                    'message_id' => $messageId,
                    'payload' => Crypt::encrypt($i),
                ]);
                Hub::event($test ? 'Test accepted by SMTP' : ($m->request_id ? 'Verification response sent' : 'SMTP accepted'), $id, $m->request_id, $m->approver);
            });
        } catch (\Throwable $e) {
            $err = $attempted ? self::UNKNOWN : ($e instanceof ValidationException ? collect($e->errors())->flatten()->first() : 'Could not prepare this message. Check account, documents and storage.');
            $q->update(['state' => 'Failed', 'error' => mb_substr($err, 0, 240), 'updated_at' => now('UTC')]);
            Hub::event('Email failed', $id, $m->request_id, $m->approver, mb_substr($err, 0, 190));
        }
    }

    public static function work(): void
    {
        OfferMail::work();
        if (! Hub::enabled()) {
            return;
        }
        date_default_timezone_set(Portal::settings()['timezone']);
        config(['app.timezone' => date_default_timezone_get()]);
        DB::table(self::TABLE)->where('state', 'Sending')->where('claimed', '<', now('UTC')->subMinutes(20))->update(['state' => 'Failed', 'error' => self::UNKNOWN, 'updated_at' => now('UTC')]);
        if (! Hub::prefs()['live']) {
            DB::table('settings')->updateOrInsert(['key' => 'communication.worker'], ['value' => now('UTC')->toIso8601String()]);

            return;
        }
        $start = microtime(true);
        foreach (DB::table(self::TABLE)->whereIn('state', ['Queued', 'Scheduled'])->where('due', '<=', now('UTC'))->orderBy('due')->limit(12)->pluck('id') as $id) {
            if (microtime(true) - $start > 42 || app(ModuleCatalog::class)->state('communication', true) !== 'active') {
                break;
            }
            self::dispatch($id);
        }
        DB::table('settings')->updateOrInsert(['key' => 'communication.worker'], ['value' => now('UTC')->toIso8601String()]);
    }

    public static function transition(object $row, string $action, ?string $reference = null): void
    {
        $query = DB::table(self::TABLE)->where(['id' => $row->id, 'state' => $row->state, 'revision' => $row->revision]);
        $data = ['updated_at' => now('UTC'), 'revision' => $row->revision + 1];
        if ($action === 'cancel') {
            Hub::check(in_array($row->state, ['Queued', 'Scheduled']), 'Only pending messages can be returned to drafts.');
            Hub::check($row->approver == auth()->id() || Hub::admin(), 'Only the approving user or a Super Admin can cancel a message.');
            $data += ['state' => 'Draft', 'due' => null, 'approver' => null, 'fingerprint' => null];
        } elseif ($action === 'retry') {
            Hub::check($row->state === 'Failed' && $row->attempts < 3 && $row->error !== self::UNKNOWN, 'This attempt is not eligible for retry.');
            Hub::check($row->approver == auth()->id(), 'Only the original approver can retry.');
            Hub::check(! DB::table(self::TABLE)->where('fingerprint', $row->fingerprint)->where('id', '!=', $row->id)->whereIn('state', ['Scheduled', 'Queued', 'Sending', 'Sent', 'Delivered'])->exists(), 'A matching message already exists.');
            $data += ['state' => 'Queued', 'due' => now('UTC'), 'error' => null];
        } else {
            Hub::check(Hub::admin() && in_array($action, ['Delivered', 'Bounced']) && $row->state === 'Sent' && filled($reference), 'Record provider evidence for a sent message.');
            $data += ['state' => $action];
        }
        DB::transaction(function () use ($query, $data, $row, $reference) {
            Hub::check($query->update($data) === 1, 'The delivery state changed. Refresh the history.');
            Hub::event('Email '.$data['state'], $row->id, $row->request_id, null, $reference);
        });
        if ($action === 'retry') {
            self::dispatch($row->id);
        }
    }
}
