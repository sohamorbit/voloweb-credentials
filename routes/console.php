<?php

use App\Communication\Postbox;
use App\Http\Controllers\Bulk;
use App\Models\User;
use App\Support\Portal;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;

Artisan::command('credentials:admin', function () {
    if (User::exists()) {
        $this->error('Use Team access to add subsequent accounts.');

        return 1;
    }
    $data = [
        'email' => strtolower((string) $this->ask('Administrator email')),
        'name' => $this->ask('Full name'),
        'password' => $this->secret('Password, 12 to 72 characters'),
        'password_confirmation' => $this->secret('Confirm password'),
    ];
    $v = Validator::make($data, [
        'email' => 'required|email|max:200',
        'name' => 'required|string|max:120',
        'password' => 'required|string|min:12|max:72|confirmed',
    ]);
    if ($v->fails()) {
        $this->error($v->errors()->first());

        return 1;
    }
    $user = new User($v->validated());
    $user->role_id = DB::table('roles')->whereName('Super Admin')->firstOrFail()->id;
    $user->save();
    Portal::audit('First administrator created', null, null, $user->id);
    $this->info('Administrator created. Configure two-factor authentication after sign-in.');
});
Artisan::command('credentials:work', function () {
    // Direct cPanel jobs and Laravel's scheduler can coexist during migration.
    Cache::lock('credentials-worker', 600)->get(function () {
        Bulk::work();
        Postbox::work();
    });
});
Schedule::command('credentials:work')->everyMinute()->withoutOverlapping(10);

Artisan::command('credentials:check', function () {
    $checks = [
        'PHP 8.3+' => PHP_VERSION_ID >= 80300,
        'HTTPS base URL' => str_starts_with(config('app.url'), 'https://'),
        'Production with debugging off' => app()->isProduction() && ! config('app.debug'),
        'Application key set' => filled(config('app.key')),
        'Secure session settings' => config('session.secure') && config('session.http_only') && config('session.encrypt'),
        'PDF and PNG rendering functions' => function_exists('imagettftext') && function_exists('imagepng') && class_exists(Dompdf\Dompdf::class),
        'Database driver' => extension_loaded('pdo_mysql'),
        'Compiled frontend' => is_file(public_path('build/manifest.json')),
        'Private storage' => is_writable(storage_path('app/private')) && ! file_exists(public_path('storage')),
        'Cache directories' => is_writable(base_path('bootstrap/cache')) && is_writable(storage_path('framework')),
    ];
    try {
        $checks['Database initialized'] = DB::table('roles')->count() >= 5 && DB::table('certificate_templates')->count() >= 5;
        $checks['Active administrator'] = User::where('active', true)->whereHas('role', fn ($q) => $q->where('name', 'Super Admin'))->exists();
        $checks['SMTP configured (no send)'] = Portal::configureSmtp(Portal::settings());
        $checks['Active signature'] = DB::table('authorized_signatures')->where('active', true)->whereNotNull('image')->exists();
    } catch (Throwable $e) {
        $checks['Database and settings available'] = false;
    }
    foreach ($checks as $label => $ok) {
        $this->line(($ok ? 'PASS  ' : 'CHECK ').$label);
    }

    return in_array(false, $checks, true) ? 1 : 0;
})->purpose('Read-only installation checks. No emails or credentials are issued.');

Artisan::command('communication:work', function () {
    Postbox::work();
})->purpose('Process due messages once and exit.');
