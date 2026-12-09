<?php

use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\HandleTamanioTexto;
use App\Http\Middleware\ProtegerDemo;
use App\Http\Middleware\RegistrarActividad;
use App\Http\Middleware\SoloAdmin;
use App\Http\Middleware\SoloAprobados;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state', 'tamanio_texto']);

        $middleware->web(append: [
            HandleAppearance::class,
            // Antes que Inertia: comparte el tamaño que usan la vista y los props.
            HandleTamanioTexto::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            // Solo con APP_DEMO: la cuenta compartida no se cambia.
            ProtegerDemo::class,
            // Las estadísticas de uso del admin. Escribe recién en `terminate`.
            RegistrarActividad::class,
        ]);

        $middleware->alias(['admin' => SoloAdmin::class, 'aprobado' => SoloAprobados::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
