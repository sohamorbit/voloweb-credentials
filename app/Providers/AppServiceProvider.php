<?php

namespace App\Providers;

use App\Communication\Hub;
use App\Communication\MailNavigation;
use App\Models\User;
use Illuminate\Support\Facades\View;
use App\Support\ModuleCatalog;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ModuleCatalog::class);
    }

    public function boot(ModuleCatalog $catalog): void
    {
        View::composer('communication.layout', function ($view) {
            $owner = Hub::admin();
            $view->with([
                'root' => url(Hub::BASE),
                'owner' => $owner,
                'mailTabs' => MailNavigation::tabs(request(), $owner),
            ]);
        });

        Gate::define('manage-modules', fn (User $user) => $user->active && $user->role?->name === 'Super Admin' && $user->allows('manage'));
        foreach ($catalog->all() as $key => $module) {
            Gate::define('module-'.$key, fn (User $user) => $user->active && $module->allowed($user) && $catalog->active($key));
        }
        Gate::define('hr', fn (User $user) => $user->can('module-hr'));
        foreach ([
            'view',
            'prepare',
            'issue',
            'design',
            'manage',
            'audit',
            'export',
            'batch',
            'sign',
            'revoke',
            'people',
            'inbox',
        ] as $key) {
            Gate::define($key, fn (User $user) => $user->allows($key));
        }
        RateLimiter::for('access', fn ($r) => [
            Limit::perMinute(15)->by('ip'.$r->ip()),
            Limit::perMinute(5)->by('login'.$r->ip().strtolower((string) $r->string('email'))),
        ]);
        RateLimiter::for('lookup', fn ($r) => [Limit::perMinute(6)->by('m'.$r->ip()), Limit::perHour(40)->by('h'.$r->ip())]);
    }
}
