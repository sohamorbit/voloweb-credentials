<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class Portal
{
    public static function defaults(): array
    {
        return [
            'organization' => 'Organization',
            'website' => config('app.url'),
            'support' => '',
            'portal_title' => 'Verify your credentials',
            'portal_intro' => '',
            'portal_label' => 'Official verification portal',
            'portal_action' => 'Verify credential',
            'portal_layout' => 'illustrated',
            'theme_mode' => 'system',
            'portal_about' => '',
            'portal_privacy' => '',
            'portal_footer' => '',
            'show_assurances' => true,
            'hero_image' => null,
            'dark_logo' => null,
            'address' => '',
            'registration' => '',
            'accent' => '#6d34e7',
            'timezone' => 'Asia/Kolkata',
            'prefix' => 'ID',
            'digits' => 8,
            'downloads' => false,
            'surname' => true,
            'show_projects' => true,
            'appearance' => 'standard',
            'template_id' => 1,
            'signature_id' => null,
            'logo' => null,
            'favicon' => null,
            'smtp_host' => '',
            'smtp_port' => 587,
            'smtp_user' => '',
            'smtp_pass' => '',
            'sender' => '',
            'smtp_security' => 'tls',
        ];
    }

    public static function settings(): array
    {
        $stored = DB::table('settings')->where('key', 'portal')->value('value');

        return array_replace(self::defaults(), json_decode($stored ?? '{}', true));
    }

    public static function configureSmtp(array $settings): bool
    {
        if (! $settings['smtp_host'] || ! $settings['smtp_user'] || ! $settings['smtp_pass'] || ! $settings['sender']) {
            return false;
        }
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp' => [
                'transport' => 'smtp',
                'host' => $settings['smtp_host'],
                'port' => (int) $settings['smtp_port'],
                'username' => $settings['smtp_user'],
                'password' => Crypt::decryptString($settings['smtp_pass']),
                'scheme' => $settings['smtp_security'] === 'ssl' ? 'smtps' : 'smtp',
                'require_tls' => true,
                'timeout' => 15,
            ],
            'mail.from' => ['address' => $settings['sender'], 'name' => $settings['organization']],
        ]);
        Mail::purge('smtp');

        return true;
    }

    public static function image(UploadedFile $file): string
    {
        $i = @getimagesize($file->getRealPath());
        if (! $i || ! in_array($i[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG]) || $i[0] * $i[1] > 9000000 || $file->getSize() > 4000000) {
            self::error('Choose a JPEG or PNG up to 4 MB and 9 megapixels.');
        }
        $im = @imagecreatefromstring($file->get());
        if (! $im) {
            self::error('Unreadable image.');
        }
        imagesavealpha($im, true);
        ob_start();
        imagepng($im);
        $bytes = ob_get_clean();
        $path = 'uploads/'.bin2hex(random_bytes(24)).'.png';
        if (! Storage::disk('local')->put($path, $bytes)) {
            self::error('Image could not be stored.');
        }

        return $path;
    }

    public static function asset(?string $path): string
    {
        if ($path === 'builtin:hr-landscape') {
            return resource_path('certificates/wave-letter.png');
        }
        if ($path === 'builtin:hr-portrait') {
            return resource_path('certificates/wave-a4.png');
        }
        if ($path === Designs::WAVE_ART) {
            return resource_path('certificates/wave.png');
        }
        if ($path === Designs::FOUNDER_ART) {
            return resource_path('certificates/founder-v2.png');
        }
        if ($path === Designs::LEGACY_ART) {
            return resource_path('certificates/founder.png');
        }
        if (! $path) {
            return public_path('credentials.png');
        }
        if (! preg_match('~^uploads/[a-f0-9]{48}\.png$~D', $path)) {
            self::error('Invalid image reference.');
        }

        return Storage::disk('local')->path($path);
    }

    public static function audit(string $event, ?string $detail = null, ?int $version = null, ?int $actor = null): void
    {
        DB::table('audit_logs')->insert([
            'actor_id' => $actor ?? auth()->id(),
            'event' => $event,
            'version_id' => $version,
            'detail' => $detail,
            'created_at' => now(),
        ]);
    }

    public static function error(string $message): never
    {
        throw ValidationException::withMessages(['form' => $message]);
    }

    public static function formatDuration(?string $start, ?string $end): string
    {
        if (! $start || ! $end) {
            return '';
        }
        $startDate = CarbonImmutable::parse($start);
        $endDate = CarbonImmutable::parse($end);

        if ($endDate->lt($startDate)) {
            return '';
        }
        // Count whole calendar anniversaries. Full named months can also end on the last day.
        $until = ($startDate->day === 1 && $endDate->isLastOfMonth()) ? $endDate->addDay() : $endDate;
        $months = ($until->year - $startDate->year) * 12 + $until->month - $startDate->month;
        if ($startDate->addMonthsNoOverflow($months)->gt($until)) {
            $months--;
        }
        $days = (int) $startDate->addMonthsNoOverflow($months)->diffInDays($until);
        $parts = [];
        if ($months) {
            $parts[] = $months.($months === 1 ? ' month' : ' months');
        }
        if ($days || ! $months) {
            $parts[] = max(1, $days).($days > 1 ? ' days' : ' day');
        }

        return $startDate->format('j F Y').' – '.$endDate->format('j F Y').' · '.implode(' ', $parts);
    }

    public static function layout(int $id): array
    {
        $t = DB::table('certificate_templates')->find($id);
        abort_unless($t, 404);

        return [
            ...(array) $t,
            'elements' => DB::table('template_elements')->where('template_id', $id)->orderBy('position')->get()->map(fn ($e) => json_decode($e->properties, true))->all(),
        ];
    }

    public static function elements(int $id, array $elements): void
    {
        DB::table('template_elements')->where('template_id', $id)->delete();
        foreach ($elements as $i => $element) {
            DB::table('template_elements')->insert(['template_id' => $id, 'position' => $i, 'properties' => json_encode($element, JSON_THROW_ON_ERROR)]);
        }
    }
}
