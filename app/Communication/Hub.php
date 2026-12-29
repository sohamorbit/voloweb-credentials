<?php

namespace App\Communication;

use App\Models\User;
use App\Support\ModuleCatalog;
use App\Support\Portal;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class Hub
{
    public const BASE = 'admin/communication';

    public static function enabled(): bool
    {
        return app(ModuleCatalog::class)->active('communication');
    }

    public static function admin(?User $u = null): bool
    {
        return ($u ?? auth()->user())->can('manage-modules');
    }

    public static function categories(?User $u = null): array
    {
        $u ??= auth()->user();
        if (self::admin($u)) {
            return array_keys(Library::CATEGORIES);
        }
        if ($u->role?->name === 'HR Manager' && $u->can('hr')) {
            return ['Recruitment', 'Internships', 'Employment'];
        }

        return $u->allows('issue') ? ['Credentials'] : [];
    }

    public static function senders(?User $u = null)
    {
        $u ??= auth()->user();
        $keys = self::admin($u) ? array_keys(Library::SENDERS) : ($u->can('hr') ? ['careers', 'internships'] : ['credentials']);

        return DB::table('com_senders')->whereIn('code', $keys)->orderBy('name')->get()->keyBy('code');
    }

    public static function messages()
    {
        $q = DB::table('com_messages')->whereIn('category', self::categories());
        if (! self::admin()) {
            $q->where('actor', auth()->id());
        }

        return $q;
    }

    public static function templates()
    {
        return DB::table('com_templates')->whereIn('category', self::categories())->whereIn('sender', self::senders()->keys())->orderBy('category')->orderBy('name')->get()->keyBy('code');
    }

    public static function prefs(): array
    {
        $s = Portal::settings();
        $values = json_decode(DB::table('settings')->where('key', 'communication.preferences')->value('value') ?? '{}', true);

        return $values + [
            'company_name' => $s['organization'],
            'company_address' => $s['address'],
            'website_url' => $s['website'],
            'support' => $s['support'],
            'phone' => '',
            'udyam' => '',
            'founder_name' => '',
            'designation' => 'Founder',
            'signatory' => '',
            'footer' => '',
            'accent' => $s['accent'],
            'logo' => $s['logo'],
            'signature_image' => null,
            'live' => false,
            'hourly' => 30,
            'daily' => 120,
            'copies' => false,
            'files' => true,
            'pdf' => false,
            'notify' => true,
            'approval' => true,
            'stop_bounced' => true,
            'routing' => Library::CATEGORIES,
        ];
    }

    public static function save(array $data): void
    {
        $save = json_decode(DB::table('settings')->where('key', 'communication.preferences')->value('value') ?? '{}', true);
        DB::table('settings')->updateOrInsert(['key' => 'communication.preferences'], ['value' => json_encode(array_replace($save, $data), JSON_THROW_ON_ERROR)]);
    }

    public static function error(string $msg): never
    {
        throw ValidationException::withMessages(['communication' => $msg]);
    }

    public static function check($ok, string $msg): void
    {
        if (! $ok) {
            self::error($msg);
        }
    }

    public static function event(string $event, ?int $id = null, ?int $request = null, ?int $actor = null, ?string $detail = null): void
    {
        $actor ??= auth()->id();
        DB::table('com_events')->insert([
            'actor' => $actor,
            'event' => $event,
            'message_id' => $id,
            'request_id' => $request,
            'detail' => $detail,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Portal::audit($event, trim(($id ? "Mail #$id " : '').($request ? "Verification #$request " : '').$detail), null, $actor);
    }

    public static function addr(string $value): string
    {
        $value = trim($value);
        self::check(strlen($value) <= 190 && filter_var($value, FILTER_VALIDATE_EMAIL) && ! preg_match('/[\r\n]/', $value), 'Check each email address. Use plain addresses separated by commas.');

        return strtolower($value);
    }

    public static function copies(?string $value): array
    {
        return trim((string) $value) === '' ? [] : array_map(self::addr(...), preg_split('/[,;]/', $value));
    }

    public static function limit(int $actor, int $count = 1): void
    {
        $p = self::prefs();
        foreach ([['all', 3600, $p['hourly']], ['day', 86400, $p['daily']], ['staff'.$actor, 60, 12]] as [$key,$period,$max]) {
            $key = 'communication-'.$key;
            self::check(RateLimiter::attempts($key) + $count <= $max, 'Sending limit reached. Review the queue and try again later.');
            RateLimiter::increment($key, $period, $count);
        }
    }

    public static function upload(array $files): array
    {
        $out = [];
        self::check(count($files) <= 4, 'Attach a maximum of four files.');
        foreach ($files as $file) {
            self::check($file->isValid() && $file->getSize() > 0 && $file->getSize() <= 4194304, 'Choose a file up to 4 MB.');
            $mime = $file->getMimeType();
            $ext = strtolower($file->getClientOriginalExtension());
            self::check(in_array($ext, [
                'application/pdf' => ['pdf'],
                'image/png' => ['png'],
                'image/jpeg' => ['jpeg', 'jpg'],
                'text/plain' => ['txt'],
            ][$mime] ?? [], true), 'Attach a valid PDF, JPEG, PNG or plain text file.');
            $bytes = $file->get();
            if ($ext === 'pdf') {
                self::check(str_starts_with($bytes, '%PDF-') && str_contains(substr($bytes, -2048), '%%EOF') && ! preg_match('~/JavaScript\b|/OpenAction\b|/Launch\b|/EmbeddedFile\b~i', $bytes), 'Choose a complete PDF without embedded actions.');
            }
            if (str_starts_with($mime, 'image/')) {
                $info = @getimagesizefromstring($bytes);
                self::check($info && $info[0] * $info[1] <= 9000000, 'Choose a valid image up to 9 megapixels.');
            }
            $name = substr(preg_replace('/[^A-Za-z0-9 _-]/', '_', pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)), 0, 85).'.'.$ext;
            $out[] = self::file($bytes, $name, $mime);
        }

        return $out;
    }

    public static function file(string $bytes, string $name, string $mime = 'application/pdf'): array
    {
        return [
            'name' => $name,
            'mime' => $mime,
            'hash' => hash('sha256', $bytes),
            'size' => strlen($bytes),
            'bytes' => base64_encode($bytes),
        ];
    }

    public static function persist(array $files): array
    {
        $items = [];
        foreach ($files as $file) {
            if (isset($file['bytes'])) {
                $file['path'] = 'communications/'.bin2hex(random_bytes(24)).'.enc';
                self::check(Storage::disk('local')->put($file['path'], Crypt::encryptString($file['bytes'])), 'Private file storage is unavailable.');
                unset($file['bytes']);
            }
            $items[] = $file;
        }

        return $items;
    }

    public static function bytes(array $file): string
    {
        $bytes = base64_decode($file['bytes'] ?? Crypt::decryptString(Storage::disk('local')->get($file['path'])), true);
        self::check($bytes !== false && hash_equals($file['hash'], hash('sha256', $bytes)), 'File integrity check failed.');

        return $bytes;
    }
}
