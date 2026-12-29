<?php

namespace App\Http\Middleware;

use App\Support\Portal;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;

class PortalRequest
{
    public function handle(Request $request, Closure $next)
    {
        $production = app()->isProduction();
        if ($production) {
            abort_unless($request->isSecure() && $request->getHost() === parse_url(config('app.url'), PHP_URL_HOST) && str_starts_with(config('app.url'), 'https://') && ! config('app.debug'), 403);
            URL::forceRootUrl(config('app.url'));
            URL::forceScheme('https');
        }
        $settings = Portal::settings();
        date_default_timezone_set($settings['timezone']);
        config(['app.timezone' => $settings['timezone']]);
        View::share('org', $settings['organization']);
        View::share('site', array_diff_key($settings, array_flip(['smtp_host', 'smtp_user', 'smtp_pass'])));
        if ($request->user() && (! $request->user()->active || $request->session()->get('epoch') !== $request->user()->epoch)) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect('/login');
        }
        $response = $next($request);
        foreach ([
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => $request->is('admin*') ? 'same-origin' : 'no-referrer',
            'Permissions-Policy' => 'camera=(self), microphone=(), geolocation=()',
            'Content-Security-Policy' => "default-src 'self'; object-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; media-src 'self' blob:; connect-src 'self'",
        ] as $header => $value) {
            $response->headers->set($header, $value);
        }
        if ($production) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }
        if (($request->is('verify') && $request->isMethod('post')) || $request->is('sign', 'sign/*', 'c/*', 'admin*', 'login*', '*password*', 'verify/*', 'challenge')) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');
            $response->headers->set('Cache-Control', 'private, no-store');
        }

        return $response;
    }
}
