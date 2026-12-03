<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Contributions\Console\GeneratePeriodsCommand;
use App\Domain\Contributions\Models\Contribution;
use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Contributions\Policies\ContributionPolicy;
use App\Domain\Contributions\Policies\ContributionSchedulePolicy;
use App\Domain\Groups\Http\Middleware\ResolveCurrentGroup;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Policies\MembershipPolicy;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Identity\Console\SuperAdminCommand;
use App\Domain\Ledger\Console\VerifyLedgerCommand;
use App\Domain\Messaging\Sms\AfricasTalkingSmsSender;
use App\Domain\Messaging\Sms\ArraySmsSender;
use App\Domain\Messaging\Sms\LogSmsSender;
use App\Domain\Messaging\Sms\SmsSender;
use App\Domain\Sync\Console\PruneSyncLogCommand;
use App\Domain\Sync\SyncLog;
use App\Models\PersonalAccessToken;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Laravel\Sanctum\Sanctum;
use RuntimeException;

/**
 * Wires the domain layer (app/Domain) into the framework.
 */
class DomainServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Scoped: reset between requests and queued jobs, so one group never leaks into the next.
        $this->app->scoped(CurrentGroup::class);

        $this->app->singleton(SmsSender::class, fn (Application $app): SmsSender => $this->smsSender($app));
    }

    public function boot(Router $router): void
    {
        $router->aliasMiddleware('group', ResolveCurrentGroup::class);

        // {member} in a route is a membership, resolved inside the current group.
        Route::model('member', Membership::class);

        Gate::policy(Membership::class, MembershipPolicy::class);
        Gate::policy(Contribution::class, ContributionPolicy::class);
        Gate::policy(ContributionSchedule::class, ContributionSchedulePolicy::class);

        // A member's name and phone live on the user, so a change there is a change to every one of their memberships.
        User::updated(function (User $user): void {
            if ($user->wasChanged(['name', 'phone'])) {
                $user->memberships()->get()->each(fn (Membership $membership) => resolve(SyncLog::class)->record($membership));
            }
        });

        // Tokens carry their device (SPEC §12).
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        // SPEC §13: 60 requests a minute per token (per signed-in person), or per IP before sign-in.
        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute(60)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));

        // Sign-in endpoints, before there is a user: per IP. The per-phone limits live in OtpBroker.
        RateLimiter::for('otp', fn (Request $request): Limit => Limit::perMinute(10)->by((string) $request->ip()));

        // Every invite sends a text, which costs money and could be used to pester someone: 30 an hour per official.
        RateLimiter::for('invites', fn (Request $request): Limit => Limit::perHour(30)
            ->by((string) $request->user()?->getAuthIdentifier()));

        if ($this->app->runningInConsole()) {
            $this->commands([
                GeneratePeriodsCommand::class,
                VerifyLedgerCommand::class,
                PruneSyncLogCommand::class,
                SuperAdminCommand::class,
            ]);
        }
    }

    /**
     * The SMS driver from SMS_DRIVER. `log` and `array` would swallow real sign-in codes, so production refuses them.
     */
    private function smsSender(Application $app): SmsSender
    {
        $driver = config()->string('services.sms.driver');

        if ($driver !== 'africastalking' && $app->isProduction()) {
            throw new RuntimeException("SMS driver [{$driver}] is for development only. Set SMS_DRIVER=africastalking.");
        }

        $from = config('services.africastalking.from');

        return match ($driver) {
            'africastalking' => new AfricasTalkingSmsSender(
                config()->string('services.africastalking.username'),
                config()->string('services.africastalking.api_key'),
                is_string($from) ? $from : null,
            ),
            'array' => new ArraySmsSender,
            'log' => new LogSmsSender,
            default => throw new InvalidArgumentException("Unknown SMS driver [{$driver}]."),
        };
    }
}
