<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Demo\DemoMode;
use Database\Seeders\DemoSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Database\Console\Migrations\FreshCommand;
use Illuminate\Support\Facades\Storage;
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

        // AppServiceProvider prohibits migrate:fresh in production, and the demo server runs in production. Demo mode
        // is the one case where wiping is the point, so lift the ban for this call only.
        FreshCommand::prohibit(false);

        try {
            $wiped = $this->call('migrate:fresh', ['--force' => true]);
        } finally {
            FreshCommand::prohibit($this->laravel->isProduction());
        }

        if ($wiped !== self::SUCCESS) {
            $this->components->error('migrate:fresh failed, so the demo data was not seeded.');

            return self::FAILURE;
        }

        // The wiped groups' documents (SPEC §9); the seeder uploads the sandbox's again.
        Storage::disk(config()->string('documents.disk'))->deleteDirectory('groups');

        if ($this->call('db:seed', ['--class' => DemoSeeder::class, '--force' => true]) !== self::SUCCESS) {
            return self::FAILURE;
        }

        $this->components->info(sprintf('Demo data ready in %.1f s.', (hrtime(true) - $started) / 1e9));

        return self::SUCCESS;
    }
}
