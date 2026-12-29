<?php

use App\Http\Middleware\PortalRequest;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: null,
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [PortalRequest::class], replace: [\Illuminate\Session\Middleware\StartSession::class => \App\Http\Middleware\PortalSession::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['activation_code', 'invitation', 'drawing', 'typed_name', 'signature_image', 'smtp_pass', 'new_password', 'new_password_confirmation', 'otp', 'password', 'password_confirmation', 'current_password']);
    })->create();
