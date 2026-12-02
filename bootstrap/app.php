<?php

use App\Http\Middleware\CaptureMetaAttribution;
use App\Http\Middleware\EnsureCatalogPreviewAccess;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'catalog.preview' => EnsureCatalogPreviewAccess::class,
        ]);
        $middleware->encryptCookies(except: ['_fbp', '_fbc', 'cookie_marketing_consent']);
        $middleware->web(append: [
            CaptureMetaAttribution::class,
            HandleInertiaRequests::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
