<?php

declare(strict_types=1);

use App\Domain\Audit\Http\Middleware\RecordOfficialActions;
use App\Domain\Groups\Http\Middleware\ResolveCurrentGroup;
use App\Http\Api\ProblemDetails;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ProtectDemoLogins;
use App\Http\Middleware\RequireTwoFactorForOfficials;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        // A browser's session ends when the password's hash changes: on a new password, and on "Sign out other
        // browsers" (SPEC §24).
        $middleware->authenticateSessions();

        // Set the current group before route-model binding, so {member}, {loan} and other tenant models in the same
        // route resolve inside that group (and another group's record is a 404).
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: ResolveCurrentGroup::class);

        $middleware->alias([
            'officials.2fa' => RequireTwoFactorForOfficials::class,
        ]);

        // On every response, the API's included (SPEC §24).
        $middleware->append(SecurityHeaders::class);

        $middleware->web(append: [
            SetLocale::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            ProtectDemoLogins::class,
            RecordOfficialActions::class,
        ]);
        $middleware->api(append: [RecordOfficialActions::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $request->is('api/*') || $request->expectsJson(),
        );

        // API errors are problem details (RFC 9457) with a machine-readable code (SPEC §13).
        $exceptions->render(
            fn (Throwable $e, Request $request): ?JsonResponse => $request->is('api/*') ? ProblemDetails::render($e, $request) : null,
        );
    })->create();
