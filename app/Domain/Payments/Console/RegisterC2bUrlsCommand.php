<?php

declare(strict_types=1);

namespace App\Domain\Payments\Console;

use App\Domain\Groups\Models\Group;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Payments\Actions\RegisterC2bUrls;
use App\Domain\Payments\Exceptions\PaymentRefused;
use App\Domain\Payments\Gateway\GatewayRefused;
use App\Domain\Payments\Gateway\GatewayUnavailable;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Tells Safaricom where to send a group's paybill and till payments (SPEC §10). Run it once per group after its M-Pesa
 * settings are saved; in the sandbox, again before each simulation.
 */
#[Signature('mpesa:register-c2b {group : The group\'s slug}')]
final class RegisterC2bUrlsCommand extends Command
{
    public function handle(CurrentGroup $currentGroup, RegisterC2bUrls $register): int
    {
        $group = Group::query()->where('slug', (string) $this->argument('group'))->first();

        if (! $group instanceof Group) {
            $this->error('No group with that slug.');

            return self::FAILURE;
        }

        try {
            $registered = $currentGroup->run($group, fn (): array => $register->handle());
        } catch (PaymentRefused|GatewayRefused|GatewayUnavailable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        // The URLs carry the callback secret, so they are not printed.
        $this->info("Registered the C2B URLs for {$group->name} (shortcode {$registered['shortcode']}).");

        if (config('services.mpesa.env') === 'production') {
            $this->line('In production this is one-time: to change the URLs, delete them on the Daraja portal first.');
        }

        return self::SUCCESS;
    }
}
