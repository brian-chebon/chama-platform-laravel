<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Demo\DemoMode;
use Database\Seeders\DemoSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Rebuilds the public demo from scratch (SPEC §25, ADR 0007): a fresh schema, then the fictional groups and their
 * history. The scheduler runs it every night at 03:00 EAT.
 */
#[AsCommand(name: 'demo:reset')]
#[Description('Wipe the database and seed the fictional demo groups. Runs only with DEMO_MODE=true.')]
#[Signature('demo:reset {--force : Run in production without asking}')]
final class ResetDemoCommand extends Command
{
    use ConfirmableTrait;

    public function handle(DemoMode $demo): int
    {
        if (! $demo->enabled()) {
            $this->components->error('Demo mode is off. demo:reset wipes the whole database, so it runs only with DEMO_MODE=true.');

            return self::FAILURE;
        }

        if (! $this->confirmToProceed('This wipes the whole database.')) {
            return self::FAILURE;
        }

        $started = hrtime(true);

        $this->call('migrate:fresh', ['--force' => true]);
        $this->call('db:seed', ['--class' => DemoSeeder::class, '--force' => true]);

        $this->components->info(sprintf('Demo data ready in %.1f s.', (hrtime(true) - $started) / 1e9));

        return self::SUCCESS;
    }
}
