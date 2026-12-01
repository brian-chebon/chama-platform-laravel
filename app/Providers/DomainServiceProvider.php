<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Contributions\Console\GeneratePeriodsCommand;
use App\Domain\Groups\Http\Middleware\ResolveCurrentGroup;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Ledger\Console\VerifyLedgerCommand;
use Illuminate\Routing\Router;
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

        if ($this->app->runningInConsole()) {
            $this->commands([
                GeneratePeriodsCommand::class,
                VerifyLedgerCommand::class,
            ]);
        }
    }
}
