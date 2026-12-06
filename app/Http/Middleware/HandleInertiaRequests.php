<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Demo\DemoMode;
use App\Domain\Ai\AiBudget;
use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Domain\Identity\TwoFactorRequirement;
use App\Domain\Realtime\RealtimeSettings;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            // The public demo shows a banner on every page (SPEC §25).
            'demo' => resolve(DemoMode::class)->enabled(),
            // English or Kiswahili (SPEC §16): the strings for the page's language. English is the source, so it needs
            // none.
            'locale' => App::getLocale(),
            'translations' => fn (): array => $this->translations(App::getLocale()),
            // The group switcher: every group the person is active in, and the one this page belongs to.
            'groups' => fn (): array => $this->groups($request),
            'currentGroup' => $this->currentGroup(...),
            // An official without 2FA is sent to the security page, which explains why (SPEC §12).
            // The sidebar's inbox count (SPEC §11).
            'unreadNotifications' => fn (): int => $request->user() instanceof User ? $request->user()->unreadNotifications()->count() : 0,
            // Where the page connects for live updates (SPEC §15), read at run time so one image fits every host.
            'realtime' => fn (): ?array => $request->user() instanceof User ? resolve(RealtimeSettings::class)->forClients() : null,
            'twoFactorRequired' => fn (): bool => resolve(TwoFactorRequirement::class)
                ->isUnmetBy($request->user() instanceof User ? $request->user() : null),
        ];
    }

    /**
     * @return list<array{id: string, name: string, role: string}>
     */
    private function groups(Request $request): array
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return [];
        }

        return array_values($user->memberships()->with('group')->where('status', MembershipStatus::Active)->oldest()->get()
            ->map(fn (Membership $membership): array => [
                'id' => $membership->group_id,
                'name' => $membership->group->name,
                'role' => $membership->role->value,
            ])->all());
    }

    /**
     * @return array{id: string, name: string, role: string, is_official: bool, ai: bool}|null
     */
    private function currentGroup(): ?array
    {
        $current = resolve(CurrentGroup::class);

        if (! $current->has() || ! $current->hasMembership()) {
            return null;
        }

        $group = $current->get();
        $membership = $current->membership();

        return [
            'id' => $group->id,
            'name' => $group->name,
            'role' => $membership->role->value,
            'is_official' => $membership->isOfficial(),
            // Shows Ask in the sidebar (SPEC §20a).
            'ai' => resolve(AiBudget::class)->enabled($group),
        ];
    }

    /**
     * The JSON translation file for a locale (lang/sw.json), keyed by the English text.
     *
     * @return array<string, string>
     */
    private function translations(string $locale): array
    {
        $path = lang_path("{$locale}.json");

        if ($locale === 'en' || ! is_file($path)) {
            return [];
        }

        /** @var array<string, string> $strings */
        $strings = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

        return $strings;
    }
}
