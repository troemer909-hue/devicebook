<?php

use App\Http\Middleware\DeclareAccess;
use App\Http\Middleware\EnsureModuleEnabled;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetRequestLocale;
use App\Http\Middleware\SetTenantContext;
use App\Tenancy\MissingTenantContext;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        $middleware->append(SecurityHeaders::class);
        // Der Mandantenkontext muss vor der Routenmodell-Bindung stehen, sonst scheitert jede {parameter}-Route.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: SetTenantContext::class);
        $middleware->api(append: [SetRequestLocale::class]);
        $middleware->alias(['access' => DeclareAccess::class,
            'module' => EnsureModuleEnabled::class,
            'tenant.context' => SetTenantContext::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Zugriff auf Mandantendaten ohne Mandantenkontext (z. B. Plattformverwaltung): verweigern statt Serverfehler.
        // Wird weiterhin protokolliert, damit fehlende Kontexte in eigenem Code auffallen.
        $exceptions->render(fn (MissingTenantContext $e, Request $request) => $request->is('api/*') || $request->expectsJson()
            ? response()->json(['message' => __('auth.no_tenant')], 403)
            : null);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
