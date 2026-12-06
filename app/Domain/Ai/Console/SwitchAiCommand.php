<?php

declare(strict_types=1);

namespace App\Domain\Ai\Console;

use App\Domain\Ai\AiBudget;
use App\Domain\Groups\Models\Group;
use App\Features\Ai;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Laravel\Pennant\Feature;

/**
 * Turns the AI features on or off for one group (the Pennant flag `ai`, SPEC §20), and shows this month's tokens
 * against the cap. Only from the server's shell until plans set it (SPEC §18).
 */
#[Description('Turn AI on or off for a group, or show its use this month')]
#[Signature('ai:switch {group : The group\'s slug} {state? : on or off; leave out to see the current state}')]
final class SwitchAiCommand extends Command
{
    public function handle(AiBudget $budget): int
    {
        $group = Group::query()->where('slug', (string) $this->argument('group'))->first();

        if (! $group instanceof Group) {
            $this->error('No group has that slug.');

            return self::FAILURE;
        }

        $state = $this->argument('state');

        if ($state !== null && ! in_array($state, ['on', 'off'], true)) {
            $this->error('The state is on or off.');

            return self::FAILURE;
        }

        if ($state === 'on') {
            Feature::for($group)->activate(Ai::class);
        } elseif ($state === 'off') {
            Feature::for($group)->deactivate(Ai::class);
        }

        $this->info(sprintf(
            '%s: AI is %s. This month: %s of %s tokens.',
            $group->name,
            $budget->enabled($group) ? 'on' : 'off',
            number_format($budget->usedThisMonth($group)),
            number_format($budget->cap()),
        ));

        return self::SUCCESS;
    }
}
