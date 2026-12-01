<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Contributions\Console\GeneratePeriodsCommand;
use App\Domain\Groups\Http\Middleware\ResolveCurrentGroup;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Policies\MembershipPolicy;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Ledger\Console\VerifyLedgerCommand;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Wires the domain layer (app/Domain) into the framework.
 */
class DomainServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Scoped: reset between requests and queued jobs, so one group never leaks into the next.
        $this->app->scoped(CurrentGroup::class);
    }

    public function boot(Router $router): void
    {
        $router->aliasMiddleware('group', ResolveCurrentGroup::class);

        // {member} in a route is a membership, resolved inside the current group.
        Route::model('member', Membership::class);

        Gate::policy(Membership::class, MembershipPolicy::class);

        // SPEC §13: 60 requests a minute per token (per signed-in person), or per IP before sign-in.
        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute(60)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));

        if ($this->app->runningInConsole()) {
            $this->commands([
                GeneratePeriodsCommand::class,
                VerifyLedgerCommand::class,
            ]);
        }
    }
}
