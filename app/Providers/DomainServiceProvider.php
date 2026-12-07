<?php

declare(strict_types=1);

namespace App\Providers;

use Anthropic\Beta\Messages\BetaOutputConfig\Effort;
use Anthropic\Client as AnthropicClient;
use App\Demo\DemoMode;
use App\Domain\Ai\AiBatches;
use App\Domain\Ai\AiModel;
use App\Domain\Ai\Console\CollectBatchesCommand;
use App\Domain\Ai\Console\MonthlyNotesCommand;
use App\Domain\Ai\Console\SwitchAiCommand;
use App\Domain\Ai\Drivers\AnthropicModel;
use App\Domain\Ai\Drivers\FakeModel;
use App\Domain\Contributions\Console\GeneratePeriodsCommand;
use App\Domain\Contributions\Models\Contribution;
use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Contributions\Policies\ContributionPolicy;
use App\Domain\Contributions\Policies\ContributionSchedulePolicy;
use App\Domain\Documents\Models\Document;
use App\Domain\Documents\Policies\DocumentPolicy;
use App\Domain\Fines\Console\ApplyFinesCommand;
use App\Domain\Fines\Models\Fine;
use App\Domain\Fines\Policies\FinePolicy;
use App\Domain\Groups\Http\Middleware\ResolveCurrentGroup;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Policies\MembershipPolicy;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Identity\Console\SuperAdminCommand;
use App\Domain\Imports\Console\ImportLegacyChamaCommand;
use App\Domain\Ledger\Console\VerifyLedgerCommand;
use App\Domain\Loans\Console\ApplyLoanPenaltiesCommand;
use App\Domain\Loans\Models\Loan;
use App\Domain\Loans\Models\LoanProduct;
use App\Domain\Loans\Policies\LoanPolicy;
use App\Domain\Loans\Policies\LoanProductPolicy;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Policies\MeetingPolicy;
use App\Domain\Messaging\Sms\AfricasTalkingSmsSender;
use App\Domain\Messaging\Sms\ArraySmsSender;
use App\Domain\Messaging\Sms\LogSmsSender;
use App\Domain\Messaging\Sms\SmsSender;
use App\Domain\Notifications\Console\SendRemindersCommand;
use App\Domain\Notifications\Push\ArrayPushSender;
use App\Domain\Notifications\Push\FcmPushSender;
use App\Domain\Notifications\Push\LogPushSender;
use App\Domain\Notifications\Push\PushSender;
use App\Domain\Payments\Console\ReconcilePaymentsCommand;
use App\Domain\Payments\Console\RegisterC2bUrlsCommand;
use App\Domain\Payments\Gateway\DarajaGateway;
use App\Domain\Payments\Gateway\FakeGateway;
use App\Domain\Payments\Gateway\PaymentGateway;
use App\Domain\Payments\Models\MpesaStkRequest;
use App\Domain\Payments\Models\ReconciliationIssue;
use App\Domain\Payments\Policies\MpesaStkRequestPolicy;
use App\Domain\Payments\Policies\ReconciliationIssuePolicy;
use App\Domain\Reports\Console\PruneExportsCommand;
use App\Domain\Sync\Console\PruneSyncLogCommand;
use App\Domain\Sync\SyncLog;
use App\Models\PersonalAccessToken;
use App\Models\User;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory as HttpFactory;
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
        $this->app->singleton(PaymentGateway::class, fn (Application $app): PaymentGateway => $this->paymentGateway($app));
        $this->app->singleton(PushSender::class, fn (Application $app): PushSender => $this->pushSender($app));
        $this->app->singleton(AiModel::class, fn (Application $app): AiModel => $this->aiModel($app));
        // Both drivers send batches too, with the same client and settings.
        $this->app->singleton(function (Application $app): AiBatches {
            /** @var AiModel&AiBatches $model aiModel() makes only drivers that are both */
            $model = $app->make(AiModel::class);

            return $model;
        });
    }

    public function boot(Router $router): void
    {
        $router->aliasMiddleware('group', ResolveCurrentGroup::class);

        // {member} in a route is a membership, resolved inside the current group.
        Route::model('member', Membership::class);
        // {payment} is an M-Pesa prompt, likewise resolved inside the current group.
        Route::model('payment', MpesaStkRequest::class);

        Gate::policy(Membership::class, MembershipPolicy::class);
        Gate::policy(Document::class, DocumentPolicy::class);
        Gate::policy(Contribution::class, ContributionPolicy::class);
        Gate::policy(ContributionSchedule::class, ContributionSchedulePolicy::class);
        Gate::policy(MpesaStkRequest::class, MpesaStkRequestPolicy::class);
        Gate::policy(ReconciliationIssue::class, ReconciliationIssuePolicy::class);
        Gate::policy(LoanProduct::class, LoanProductPolicy::class);
        Gate::policy(Loan::class, LoanPolicy::class);
        Gate::policy(Meeting::class, MeetingPolicy::class);
        Gate::policy(Fine::class, FinePolicy::class);
        // What the officials did is for the officials to see (SPEC §24).
        Gate::define('view-audit-log', fn (User $user): bool => resolve(CurrentGroup::class)->membership()->user_id === $user->getKey()
            && resolve(CurrentGroup::class)->membership()->isOfficial());
        // The group's statements and loan portfolio are for its officials (SPEC §19).
        Gate::define('view-reports', fn (User $user): bool => resolve(CurrentGroup::class)->membership()->user_id === $user->getKey()
            && resolve(CurrentGroup::class)->membership()->isOfficial());
        // The approvals inbox lists the requests officials decide in twos (SPEC §1).
        Gate::define('view-approvals', fn (User $user): bool => resolve(CurrentGroup::class)->membership()->user_id === $user->getKey()
            && resolve(CurrentGroup::class)->membership()->isOfficial());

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

        // Each prompt rings a phone: 10 an hour per person is plenty for real use and stops anyone pestering.
        RateLimiter::for('stk', fn (Request $request): Limit => Limit::perHour(10)
            ->by((string) $request->user()?->getAuthIdentifier()));

        // Each question sends the group's records to Claude: 20 an hour per person, on top of the group's monthly cap.
        RateLimiter::for('ai-ask', fn (Request $request): Limit => Limit::perHour(20)
            ->by((string) $request->user()?->getAuthIdentifier()));

        // Safaricom's callbacks, per IP. Generous: a busy paybill sends many, and a refused callback is lost money.
        RateLimiter::for('mpesa-callbacks', fn (Request $request): Limit => Limit::perMinute(600)->by((string) $request->ip()));

        if ($this->app->runningInConsole()) {
            $this->commands([
                GeneratePeriodsCommand::class,
                ApplyFinesCommand::class,
                ApplyLoanPenaltiesCommand::class,
                RegisterC2bUrlsCommand::class,
                ReconcilePaymentsCommand::class,
                SendRemindersCommand::class,
                VerifyLedgerCommand::class,
                PruneSyncLogCommand::class,
                SuperAdminCommand::class,
                ImportLegacyChamaCommand::class,
                SwitchAiCommand::class,
                MonthlyNotesCommand::class,
                CollectBatchesCommand::class,
                PruneExportsCommand::class,
            ]);
        }
    }

    /**
     * Claude from AI_DRIVER (SPEC §20). The fake answers from the text and costs nothing; production refuses it unless
     * it is the public demo, as it refuses the fake M-Pesa.
     */
    private function aiModel(Application $app): AiModel&AiBatches
    {
        $driver = config()->string('ai.driver');

        if ($driver === 'fake') {
            if ($app->isProduction() && ! $app->make(DemoMode::class)->enabled()) {
                throw new RuntimeException('The fake AI driver is for development and the demo only. Set AI_DRIVER=anthropic.');
            }

            return new FakeModel;
        }

        if ($driver !== 'anthropic') {
            throw new InvalidArgumentException("Unknown AI driver [{$driver}].");
        }

        $key = config('ai.anthropic.key');

        if (! is_string($key) || $key === '') {
            throw new RuntimeException('AI_DRIVER=anthropic needs ANTHROPIC_API_KEY.');
        }

        $effort = Effort::tryFrom(config()->string('ai.effort'))
            ?? throw new InvalidArgumentException('Unknown AI effort ['.config()->string('ai.effort').'].');

        return new AnthropicModel(
            new AnthropicClient(apiKey: $key, requestOptions: [
                // Batches are created and read with this one.
                'transporter' => new GuzzleClient(['timeout' => config()->integer('ai.anthropic.timeout')]),
                // createStream() uses this client, not 'transporter'; without 'stream' the answer would arrive all at once.
                'streamingTransporter' => new GuzzleClient([
                    'stream' => true,
                    'timeout' => config()->integer('ai.anthropic.timeout'),
                    'read_timeout' => config()->integer('ai.anthropic.read_timeout'),
                ]),
            ]),
            config()->string('ai.model'),
            $effort,
            config()->boolean('ai.fallbacks'),
        );
    }

    /**
     * The M-Pesa driver from MPESA_DRIVER. Production refuses the fake one unless it is the public demo (DEMO_MODE),
     * and the real one refuses to start without a proper callback secret.
     */
    private function paymentGateway(Application $app): PaymentGateway
    {
        $driver = config()->string('services.mpesa.driver');

        if ($driver === 'fake') {
            if ($app->isProduction() && ! $app->make(DemoMode::class)->enabled()) {
                throw new RuntimeException('The fake M-Pesa driver is for development and the demo only. Set MPESA_DRIVER=daraja.');
            }

            $after = config('services.mpesa.fake_complete_after');

            return new FakeGateway(is_numeric($after) ? (int) $after : null);
        }

        if ($driver !== 'daraja') {
            throw new InvalidArgumentException("Unknown M-Pesa driver [{$driver}].");
        }

        if (strlen(config()->string('services.mpesa.callback_secret')) < 32) {
            throw new RuntimeException('MPESA_CALLBACK_SECRET must be at least 32 random characters (openssl rand -hex 32).');
        }

        return new DarajaGateway(
            $app->make(HttpFactory::class),
            $app->make(CacheRepository::class),
            config('services.mpesa.env') === 'production' ? DarajaGateway::PRODUCTION : DarajaGateway::SANDBOX,
        );
    }

    /**
     * The SMS driver from SMS_DRIVER. `log` and `array` would swallow real sign-in codes, so production refuses them.
     */
    private function pushSender(Application $app): PushSender
    {
        $driver = config()->string('services.push.driver');

        // The public demo has no real phones to reach, so it may log pushes; a real deployment must send them.
        if ($driver !== 'fcm' && $app->isProduction() && ! $app->make(DemoMode::class)->enabled()) {
            throw new RuntimeException("Push driver [{$driver}] is for development and the demo only. Set PUSH_DRIVER=fcm.");
        }

        return match ($driver) {
            'fcm' => $this->fcm($app),
            'array' => new ArrayPushSender,
            'log' => new LogPushSender,
            default => throw new InvalidArgumentException("Unknown push driver [{$driver}]."),
        };
    }

    /**
     * FCM from a Firebase service account's JSON key file (FCM_CREDENTIALS, a path outside the repository).
     */
    private function fcm(Application $app): FcmPushSender
    {
        $path = config()->string('services.push.credentials');
        $key = is_readable($path) ? json_decode((string) file_get_contents($path), true) : null;

        if (! is_array($key) || ! is_string($key['project_id'] ?? null) || ! is_string($key['client_email'] ?? null) || ! is_string($key['private_key'] ?? null)) {
            throw new RuntimeException('FCM_CREDENTIALS must name a Firebase service account JSON key file.');
        }

        return new FcmPushSender($app->make(HttpFactory::class), $app->make(CacheRepository::class), $key['project_id'], $key['client_email'], $key['private_key']);
    }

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
