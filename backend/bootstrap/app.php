<?php

use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Cookies de session et protection CSRF pour les requêtes issues de la SPA
        $middleware->statefulApi();
        $middleware->throttleApi();
        $middleware->alias(['active' => EnsureUserIsActive::class]);

        // Pas de page de connexion côté serveur (la connexion se fait dans la SPA) :
        // un visiteur non authentifié reçoit un 401, jamais une redirection ni une erreur 500
        $middleware->redirectGuestsTo(fn () => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Toujours du JSON sur l'API : jamais de redirection vers une page de login
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request, Throwable $e) => $request->is('api/*') || $request->expectsJson()
        );
    })->create();
