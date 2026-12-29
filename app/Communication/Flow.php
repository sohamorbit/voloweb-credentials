<?php

namespace App\Communication;

use App\Models\CredentialVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class Flow
{
    public static function issuedCode(CredentialVersion $v): string
    {
        if (in_array($v->validity(), ['revoked', 'expired'])) {
            return $v->validity();
        }
        if ($v->version > 1) {
            return 'reissued';
        }

        return match (DB::table('credential_types')->where('id', $v->snapshot['type_id'])->value('code')) {
            'INT','IND' => 'intern_issued','IEX','EXP' => 'experience_issued','TRN' => 'training_issued','ACH' => 'achievement_issued','LOR' => 'lor_issued',default => 'issued'
        };
    }

    public static function credential(string $kind, int $actor, ?CredentialVersion $v, ?string $testTo = null): bool
    {
        try {
            $u = User::findOrFail($actor);
            if (! $u->can('module-communication')) {
                return false;
            }
            if ($testTo) {
                $sender = Hub::senders($u)->get('credentials');
                Postbox::ready($sender, true);
                Transport::test($sender, $u->email);
                Hub::event('Credential mail transport tested', actor: $actor);

                return true;
            }
            if (! $v || ! $u->allows('issue')) {
                return false;
            }
            $code = match ($kind) {
                'verification' => $v->validity() === 'valid' ? 'credential_link' : self::issuedCode($v),'internship' => 'intern_issued','issued' => self::issuedCode($v),default => $kind
            };
            $i = Letter::template($code, ['version_id' => $v->id, 'target' => 'recipient:'.$v->credential->recipient_id, 'approval' => true]);
            $id = Postbox::save($i, $u, 'send');

            return DB::table('com_messages')->where('id', $id)->value('state') === 'Sent';
        } catch (\Throwable) {
            Hub::event('Credential email blocked', actor: $actor, detail: 'Check approved version, template and sender.');

            return false;
        }
    }

    public static function issued(?CredentialVersion $v, int $actor): void
    {
        try {
            if (! $v || ! Hub::enabled()) {
                return;
            }
            $code = self::issuedCode($v);
            if (! DB::table('com_templates')->where(['code' => $code, 'automate' => true])->exists() && $v->validity() === 'valid' && $v->version == 1) {
                $code = 'issued';
            }
            self::trigger($code, 'recipient:'.$v->credential->recipient_id, ['version_id' => $v->id], $code.'-'.$v->id, User::findOrFail($actor));
        } catch (\Throwable) {
            report(new \RuntimeException('Check credential mail automation.'));
        }
    }

    public static function trigger(string $code, string $target, array $fields = [], ?string $key = null, ?User $actor = null, bool $manual = false): ?int
    {
        $step = null;
        try {
            if (! Hub::enabled()) {
                return null;
            }
            $actor ??= auth()->user();
            if (! $actor?->can('module-communication')) {
                return null;
            }
            $t = DB::table('com_templates')->where('code', $code)->first();
            if (! $t || ! in_array($t->category, Hub::categories($actor)) || (! $t->automate && ! $manual)) {
                return null;
            }
            $key ??= (string) Str::uuid();
            if (! DB::table('com_steps')->insertOrIgnore([
                'event_key' => $key,
                'target' => $target,
                'template' => $code,
                'actor' => $actor->id,
                'result' => 'Pending review',
                'created_at' => now(),
                'updated_at' => now(),
            ])) {
                return null;
            }
            $step = DB::table('com_steps')->where('event_key', $key);
            $i = Letter::template($code, $fields + ['target' => str_starts_with($target, 'request:') ? null : $target]);
            if (! Hub::senders($actor)->has($i['sender'])) {
                Hub::error('Check the configured sender.');
            }
            $auto = $t->automate && in_array($code, Library::ROUTINES, true) && $i['sender'] !== 'founder' && Hub::prefs()['live'] && empty($i['document_id']) && empty($i['request_id']);
            $i['automated'] = $auto;
            if ($auto) {
                try {
                    $id = Postbox::save($i + ['approval' => true], $actor, 'queue');
                } catch (ValidationException) {
                    $auto = false;
                }
            }
            if (! $auto) {
                $i['automated'] = false;
                $id = Postbox::save($i, $actor);
            }
            $step->update(['message_id' => $id, 'result' => $auto ? 'Queued' : 'Draft for approval']);
            Hub::event('Workflow '.$code, $id, $fields['request_id'] ?? null, $actor->id);

            return $id;
        } catch (\Throwable $e) {
            if ($manual) {
                throw $e;
            }
            try {
                if ($step) {
                    $step->update(['result' => 'Check routing and permissions']);
                } Hub::event('Mail workflow blocked', actor: $actor?->id, detail: $code);
            } catch (\Throwable) {
            }

            return null;
        }
    }
}
