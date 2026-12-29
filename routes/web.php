<?php

use App\Http\Controllers\Account;
use App\Http\Controllers\Bulk;
use App\Http\Controllers\Designer;
use App\Http\Controllers\Issue;
use App\Http\Controllers\MailReceipt;
use App\Http\Controllers\Modules;
use App\Http\Controllers\Office;
use App\Http\Controllers\Verify;
use App\Http\Controllers\Signing;
use App\Support\ModuleCatalog;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

Route::pattern('id', '[0-9]+');
foreach (['/', 'verify', 'about', 'contact', 'privacy', 'report'] as $page) {
    Route::get($page, [Verify::class, 'page']);
}
Route::get('sign/pad.js', fn () => response()->file(resource_path('js/offer.js'), ['Content-Type' => 'application/javascript']));
Route::match(['get', 'post'], 'sign', [Signing::class, 'entry'])->middleware('throttle:30,1,offer-entry');
Route::get('sign/review', [Signing::class, 'review'])->middleware('throttle:45,1,offer-review');
Route::get('sign/pdf', [Signing::class, 'pdf'])->middleware('throttle:20,1,offer-pdf');
Route::post('sign/code', [Signing::class, 'code'])->middleware('throttle:10,15,offer-code');
Route::post('sign/verify', [Signing::class, 'verify'])->middleware('throttle:15,10,offer-verify');
Route::post('sign/{action}', [Signing::class, 'decide'])->whereIn('action', ['accept', 'decline'])->middleware('throttle:10,5,offer-decide');
Route::get('brand/{name}', [Verify::class, 'brand'])->whereIn('name', ['logo', 'favicon', 'dark_logo', 'hero_image']);
Route::get('robots.txt', function () {
    $prefix = request()->getBasePath();
    $rules = "User-agent: *\n";
    foreach (['sign', 'admin', 'login', 'forgot-password', 'reset-password', 'install.php'] as $path) {
        $rules .= 'Disallow: '.$prefix.'/'.$path."\n";
    }

    return response($rules.'Sitemap: '.url('/sitemap.xml')."\n", 200, ['Content-Type' => 'text/plain']);
});
Route::get('sitemap.xml', [Verify::class, 'sitemap']);
foreach (['report', 'contact'] as $url) {
    Route::post($url, [Verify::class, 'submit'])->middleware('throttle:4,10');
}
Route::post('verify', [Verify::class, 'find'])->middleware('throttle:lookup');
Route::get('c/{token}/download', [Verify::class, 'download'])->middleware('throttle:15,1');
Route::get('c/{token}', [Verify::class, 'detail'])->middleware('throttle:60,1');
Route::view('login', 'auth', ['mode' => 'login'])->name('login');
Route::view('forgot-password', 'auth', ['mode' => 'forgot']);
Route::get('reset-password/{token}', fn ($token) => view('auth', ['mode' => 'reset', 'token' => $token]))->name('password.reset');
Route::middleware('throttle:access')->group(function () {
    Route::post('login', [Account::class, 'login']);
    Route::post('forgot-password', [Account::class, 'forgot']);
    Route::post('reset-password', [Account::class, 'reset']);
});
Route::middleware('auth')->prefix('admin')->group(function () {
    Route::get('workspace-ui.js', static fn () => response()->file(
        resource_path('js/workspace-ui.js'),
        ['Content-Type' => 'application/javascript; charset=utf-8']
    ));

    Route::middleware('can:manage-modules')->group(function () {
        Route::get('modules', [Modules::class, 'index']);
        Route::post('modules/{module}/add', [Modules::class, 'add'])->middleware('throttle:12,1');
        Route::post('modules/{module}/disable', [Modules::class, 'disable'])->middleware('throttle:12,1');
        Route::post('hr/activate', [Modules::class, 'add'])->defaults('module', 'hr')->middleware('throttle:12,1');
    });
    foreach (app(ModuleCatalog::class)->all() as $key => $module) {
        Route::prefix($key)->middleware('can:module-'.$key)->group(fn () => $module->routes());
    }
    Route::post('logout', [Account::class, 'logout']);
    Route::get('account', [Account::class, 'security']);
    Route::post('account', [Account::class, 'update'])->middleware('throttle:access');
    Route::get('/', [Office::class, 'home']);
    Route::get('analytics', [Office::class, 'home'])->middleware('can:view');
    Route::match(['get', 'post'], 'manage/{table}/{id?}', [Office::class, 'directory']);
    Route::match(['get', 'post'], 'settings', [Office::class, 'settings'])->middleware('can:manage');
    Route::post('resolve/{id}', [Office::class, 'close'])->middleware('can:inbox');
    Route::get('photo/{id}', [Office::class, 'photo'])->middleware('can:people');
    Route::get('credentials', [Office::class, 'records'])->middleware('can:view');
    Route::get('credentials/new', [Issue::class, 'view'])->middleware('can:prepare');
    Route::get('credentials/{id}', [Issue::class, 'view'])->middleware('can:view');
    Route::post('draft/{id?}', [Issue::class, 'save'])->middleware('can:prepare');
    Route::post('preview', [Issue::class, 'render'])->middleware(['can:prepare', 'throttle:80,1']);
    Route::get('proof/{id}/{format}', [Issue::class, 'render'])->whereIn('format', ['pdf', 'png', 'public', 'demo'])->middleware('can:prepare');
    Route::post('approve/{id}', [Issue::class, 'approve'])->middleware('can:issue');
    Route::post('change/{id}', [Issue::class, 'change'])->middleware('can:revoke');
    Route::post('mail/{id}', [Issue::class, 'mail'])->middleware(['can:prepare', 'throttle:6,1']);
    Route::get('download/{id}/{format}', [Issue::class, 'download'])->middleware('can:export');
    Route::prefix('templates')->middleware('can:design')->group(function () {
        Route::get('/', [Designer::class, 'index']);
        Route::get('{id}', [Designer::class, 'edit']);
        Route::get('{id}/background', [Designer::class, 'bg']);
        Route::get('{id}/{format}', [Designer::class, 'proof'])->whereIn('format', ['thumbnail', 'png', 'pdf']);
        Route::post('{id}', [Designer::class, 'save']);
        Route::post('{id}/copy', [Designer::class, 'copy']);
    });
    Route::prefix('bulk')->middleware('can:batch')->group(function () {
        Route::get('example', [Bulk::class, 'sample']);
        Route::get('{id?}', [Bulk::class, 'index']);
        Route::post('/', [Bulk::class, 'upload']);
        Route::post('{id}', [Bulk::class, 'approve'])->middleware('can:issue');
        Route::get('{id}/export', [Bulk::class, 'export'])->middleware('can:export');
    });
});

// Signed delivery receipts do not use browser sessions for authentication.
Route::post('mail-events', MailReceipt::class)
    ->withoutMiddleware([ValidateCsrfToken::class])
    ->middleware('throttle:60,1');
