<?php

namespace App\Support;

use App\Models\Credential;
use App\Models\CredentialVersion;
use App\Models\Recipient;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class Registry
{
    public static function roles(User $u, int $type): void
    {
        abort_unless($u->allows('prepare') && ($u->role->name !== 'HR Manager' || DB::table('credential_types')->where('id', $type)->value('internship')), 403);
    }

    public static function rules(bool $final = false): array
    {
        $r = $final ? 'required' : 'nullable';

        return [
            'recipient_id' => 'nullable|integer|exists:recipients,id',
            'type_id' => 'required|integer|exists:credential_types,id',
            'name' => 'required|string|max:150',
            'email' => "$r|email:rfc|max:200",
            'title' => 'required|string|max:180',
            'number' => 'nullable|string|regex:/^[A-Z0-9]{2,8}-[A-Z0-9]{2,10}-[0-9]{4}-[0-9]{4,9}$/D',
            'template_id' => 'required|integer|exists:certificate_templates,id',
            'signature_id' => "$r|integer|exists:authorized_signatures,id",
            'reference' => 'nullable|string|max:90',
            'college' => 'nullable|string|max:190',
            'department' => 'nullable|string|max:140',
            'designation' => 'nullable|string|max:170',
            'unit' => 'nullable|string|max:140',
            'position' => 'nullable|string|max:160',
            'start' => 'nullable|date_format:Y-m-d',
            'end' => 'nullable|date_format:Y-m-d|after_or_equal:start',
            'mode' => 'nullable|in:Remote,On-site,Hybrid',
            'contract' => 'nullable|string|max:80',
            'supervisor' => 'nullable|string|max:120',
            'status' => 'nullable|in:Unconfirmed,Completed,In progress,Offered,Recognized',
            'description' => "$r|string|max:900",
            'achievement' => 'nullable|string|max:500',
            'message' => 'nullable|string|max:500',
            'signature_title' => 'nullable|string|max:120',
            'issue_date' => "$r|date_format:Y-m-d".($final ? '|before_or_equal:today' : ''),
            'expires' => 'nullable|date_format:Y-m-d|after_or_equal:issue_date',
            'projects' => 'nullable|array|max:20',
            'projects.*' => 'array:name,description,role,responsibilities,tools,skills,start,end,status,url,visibility',
            'projects.*.name' => 'required|string|max:150|distinct:ignore_case',
            'projects.*.description' => 'nullable|string|max:1200',
            'projects.*.role' => 'nullable|string|max:150',
            'projects.*.responsibilities' => 'nullable|string|max:1700',
            'projects.*.tools' => 'nullable|string|max:550',
            'projects.*.skills' => 'nullable|string|max:600',
            'projects.*.start' => 'nullable|date_format:Y-m-d',
            'projects.*.end' => 'nullable|date_format:Y-m-d|after_or_equal:projects.*.start',
            'projects.*.url' => 'nullable|url:https,http|max:500',
            'projects.*.status' => 'nullable|in:Unconfirmed,Completed,In progress',
            'projects.*.visibility' => 'required|in:Private,Public',
        ];
    }

    public static function validate(array $input, bool $final = false): array
    {
        $d = Validator::make($input, self::rules($final))->validate();
        $type = DB::table('credential_types')->find($d['type_id']);
        if (HrPrivacy::privateRecord($d, $type)) {
            Portal::error('Keep this document private. Use HR workspace for offers and agreements.');
        }
        if ($final && $type->internship && (empty($d['start']) || empty($d['end']) || empty($d['designation']) || ($d['status'] ?? '') !== 'Completed' || $d['end'] > $d['issue_date'])) {
            Portal::error('Confirm the internship, designation and completed dates before issuing.');
        }
        if ($final && ($d['status'] ?? 'Unconfirmed') === 'Unconfirmed') {
            Portal::error('Choose the actual completion status.');
        }
        if ($final && ($d['expires'] ?? null) && $d['expires'] < today()->toDateString()) {
            Portal::error('Expiry is in the past.');
        }
        if ($d['number'] ?? null) {
            $s = Portal::settings();
            $parts = explode('-', $d['number']);
            if ($parts[1] !== $type->code || ($final && $parts[2] !== substr($d['issue_date'], 0, 4))) {
                Portal::error('The credential ID must match the category code and issue year.');
            }
        }
        foreach ($d['projects'] ?? [] as $p) {
            foreach (self::split($p['skills'] ?? '') as $skill) {
                if (mb_strlen($skill) > 140) {
                    Portal::error('Keep each skill under 140 characters.');
                }
            }
            if ($final && $p['visibility'] === 'Public' && ($p['status'] ?? 'Unconfirmed') === 'Unconfirmed') {
                Portal::error('Confirm the status of every public project.');
            }
        }

        return $d;
    }

    public static function split(string $v): array
    {
        return array_values(array_unique(array_filter(array_map('trim', preg_split('/[,\r\n]+/u', $v)))));
    }

    public static function decorate(array $d, bool $final = false): array
    {
        $s = Portal::settings();
        $sig = DB::table('authorized_signatures')->find($d['signature_id'] ?? 0);
        if ($final && (! $sig || ! $sig->active || ! $sig->image || ! in_array((int) $d['type_id'], json_decode($sig->categories, true), true))) {
            Portal::error('Select an active signatory with an authorized image for this category.');
        }
        $d['organization'] = $s['organization'];
        $d['website'] = $s['website'];
        // Preserve the verification card style when a template is redesigned later.
        $d['wave_card'] = DB::table('certificate_templates')->where('id', $d['template_id'] ?? 0)->value('background') === Designs::WAVE_ART;
        $d['logo'] = $s['logo'];
        $d['signer'] = $sig?->name;
        $d['signature_title'] = $d['signature_title'] ?? $sig?->designation;
        $d['signature_image'] = $sig?->image;

        return $d;
    }

    private static function named($table, $name)
    {
        $q = DB::table($table);
        $q->insertOrIgnore(['name' => $name, 'created_at' => now(), 'updated_at' => now()]);

        return $q->where('name', $name)->value('id');
    }

    public static function save(array $input, User $u, ?int $id = null, ?string $photo = null): Credential
    {
        $d = self::validate($input);
        self::roles($u, $d['type_id']);

        return DB::transaction(function () use ($id, $input, $u, $photo, $d) {
            $c = $id ? Credential::lockForUpdate()->findOrFail($id) : new Credential();
            if ($id) {
                abort_if(HrPrivacy::privateRecord($c->draft) && ! $u->can('hr'), 403);
                self::roles($u, $c->type_id);
                if ((int) ($input['revision'] ?? 0) !== $c->revision) {
                    Portal::error('This draft has changed. Reload it before saving.');
                }
            }
            if ($c->version && ($d['type_id'] != $c->type_id || ($d['number'] ?? null) !== $c->number)) {
                Portal::error('Corrections keep the same type and credential ID.');
            }
            if (($d['number'] ?? null) && Credential::whereNumber($d['number'])->where('id', '!=', $id ?? 0)->exists()) {
                Portal::error('Credential ID already reserved.');
            }
            $email = isset($d['email']) ? strtolower($d['email']) : null;
            $r = isset($d['recipient_id']) ? Recipient::lockForUpdate()->findOrFail($d['recipient_id']) : null;
            $match = $email ? Recipient::whereEmail($email)->first() : null;
            if ($match && $r && $match->id !== $r->id) {
                Portal::error('That email belongs to another recipient. Choose their recipient profile.');
            }
            if ($match && ! $r && $match->name !== $d['name']) {
                Portal::error('That email already belongs to another name.');
            }
            $r ??= $match ?? new Recipient();
            if ($id && $c->version && $c->recipient_id !== $r->id) {
                Portal::error('Corrections must keep the original recipient.');
            }
            $r->fill(array_intersect_key($d, array_flip(['name', 'college', 'designation', 'reference', 'department'])));
            $r->email = $email;
            if ($photo) {
                $r->photo = $photo;
            }$r->save();
            $d['recipient_id'] = $r->id;
            $d['email'] = $email;
            $c->recipient_id = $r->id;
            $c->type_id = $d['type_id'];
            $c->department_id = empty($d['unit']) ? null : self::named('departments', $d['unit']);
            $c->signature_id = $d['signature_id'] ?? null;
            $c->template_id = $d['template_id'];
            $c->draft = $d;
            $c->pending = true;
            $c->number = $d['number'] ?? null;
            $c->revision = $id ? $c->revision + 1 : 1;
            $c->version ??= 0;
            $c->created_by ??= $u->id;
            $c->save();
            $projects = $skills = [];
            foreach ($d['projects'] ?? [] as $p) {
                $pid = self::named('projects', $p['name']);
                $projects[$pid] = ['details' => json_encode($p, JSON_THROW_ON_ERROR), 'visible' => $p['visibility'] === 'Public'];
                foreach (self::split($p['skills'] ?? '') as $skill) {
                    $skills[] = self::named('skills', $skill);
                }
            }
            $c->projects()->sync($projects);
            $c->skills()->sync(array_unique($skills));
            Portal::audit('Draft saved', 'Record '.$c->id, null, $u->id);

            return $c;
        });
    }

    private static function allocate(array $d): string
    {
        $s = Portal::settings();
        $prefix = $s['prefix'].'-'.DB::table('credential_types')->find($d['type_id'])->code.'-'.substr($d['issue_date'], 0, 4).'-';
        DB::table('number_sequences')->insertOrIgnore(['prefix' => $prefix, 'last' => 0]);
        $q = DB::table('number_sequences')->where('prefix', $prefix);
        // Serialize allocations per category and year, including simultaneous batch work.
        $q->lockForUpdate()->first();
        $digits = max(4, min(9, (int) $s['digits']));
        for ($attempt = 0; $attempt < 64; $attempt++) {
            $id = $prefix.random_int(10 ** ($digits - 1), 10 ** $digits - 1);
            if (! Credential::whereNumber($id)->lockForUpdate()->exists()) {
                return $id;
            }
        }
        Portal::error('Unable to reserve a free random number. Increase the number of ID digits.');
    }

    public static function stamp(array $d): string
    {
        $s = Portal::settings();
        $a = DB::table('authorized_signatures')->find($d['signature_id'] ?? 0);

        return hash('sha256', json_encode([
            Portal::layout($d['template_id']),
            $a,
            $s['organization'],
            $s['website'],
            $s['logo'],
            $s['prefix'],
            $s['digits'],
            $s['show_projects'],
            $s['downloads'],
            config('app.url'),
        ], JSON_THROW_ON_ERROR));
    }

    public static function issue(int $id, int $revision, User $user, ?string $stamp = null): CredentialVersion
    {
        abort_unless($user->allows('issue'), 403);
        $paths = [];
        try {
            return DB::transaction(function () use ($id, $revision, $user, $stamp, &$paths) {
                $c = Credential::lockForUpdate()->findOrFail($id);
                if (! $c->pending || $revision !== $c->revision) {
                    Portal::error('The draft changed or was already issued. Review the latest version.');
                }
                $d = self::validate($c->draft, true);
                DB::table('authorized_signatures')->where('id', $d['signature_id'])->lockForUpdate()->first();
                DB::table('certificate_templates')->where('id', $d['template_id'])->lockForUpdate()->first();
                if ($stamp !== null && ! hash_equals(self::stamp($d), $stamp)) {
                    Portal::error('The design, signatory or publication settings changed. Review the credential again.');
                }
                $d = self::decorate($d, true);
                $layout = Portal::layout($c->template_id);
                $c->number ??= self::allocate($d);
                $d['number'] = $c->number;
                $token = bin2hex(random_bytes(32));
                $url = rtrim(config('app.url'), '/').'/c/'.$token;
                $renderer = new Renderer();
                $files = [];
                foreach (['pdf', 'png'] as $format) {
                    $content = $renderer->render($d, $layout, $format, $url);
                    if ($format === 'pdf') {
                        $hash = hash('sha256', $content);
                    }
                    $path = 'issued/'.bin2hex(random_bytes(28)).'.'.$format;
                    if (! Storage::disk('local')->put($path, $content)) {
                        Portal::error('Unable to store certificate. No changes published.');
                    }
                    $paths[] = $files[$format] = $path;
                }
                if ($c->version) {
                    $old = $c->current()->firstOrFail();
                    $old->state = 'superseded';
                    $old->save();
                    self::reason($old, 'superseded', 'Replaced by version '.($c->version + 1), $user);
                }
                $c->version++;
                $c->revision++;
                $c->pending = false;
                $c->draft = array_replace($c->draft, ['number' => $c->number]);
                $c->save();
                $v = $c->versions()->create($files + [
                    'version' => $c->version,
                    'snapshot' => $d,
                    'state' => 'valid',
                    'token' => $token,
                    'sha256' => $hash,
                    'issue_date' => $d['issue_date'],
                    'expires' => $d['expires'] ?? null,
                    'issuer_id' => $user->id,
                ]);
                Portal::audit($c->version > 1 ? 'Reissued' : 'Issued', $c->number, $v->id, $user->id);

                return $v;
            });
        } catch (\Throwable $e) {
            foreach ($paths as $p) {
                Storage::disk('local')->delete($p);
            }throw $e;
        }
    }

    public static function reason($v, $state, $reason, $user): void
    {
        DB::table('revocation_logs')->insert([
            'version_id' => $v->id,
            'actor_id' => $user->id,
            'event' => $state,
            'detail' => $reason,
            'created_at' => now(),
        ]);
        Portal::audit(ucfirst($state), 'Record '.$v->credential_id, $v->id, $user->id);
    }

    public static function change(int $id, int $version, string $state, string $reason, User $user): CredentialVersion
    {
        abort_unless($user->allows('revoke') && in_array($state, ['revoked', 'expired'], true), 403);

        return DB::transaction(function () use ($id, $version, $state, $reason, $user) {
            $c = Credential::lockForUpdate()->findOrFail($id);
            $v = $c->current()->firstOrFail();
            abort_if(HrPrivacy::privateRecord($v->snapshot) && ! $user->can('hr'), 403);
            if ($v->version !== $version || $v->state === 'revoked' || $v->validity() === $state) {
                Portal::error('Review the current status first.');
            }
            $v->state = $state;
            $v->save();
            self::reason($v, $state, $reason, $user);

            return $v;
        });
    }

    public static function download(CredentialVersion $v, string $format = 'pdf')
    {
        abort_unless(in_array($format, ['pdf', 'png']), 404);
        $path = Storage::disk('local')->path($v->$format);
        abort_unless(is_file($path) && ($format !== 'pdf' || hash_equals($v->sha256, hash_file('sha256', $path))), 409, 'File integrity check failed.');

        return response()->download($path, Renderer::filename($v->snapshot, $format), ['Content-Type' => $format === 'pdf' ? 'application/pdf' : 'image/png']);
    }
}
