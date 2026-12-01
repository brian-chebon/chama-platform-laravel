<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Groups\Enums\MembershipStatus;
use App\Domain\Identity\Enums\DevicePlatform;
use App\Models\Device;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\NewAccessToken;

/**
 * Issues the Sanctum token for one app sign-in and records the device (SPEC §12).
 *
 * Abilities are the union of the person's roles across their active memberships, fixed when the token is issued. They
 * are a ceiling, not the check: policies always look at the person's current role in the group being used, so a
 * demoted treasurer's old token can't act as treasurer. A promotion shows up at the next sign-in.
 */
final readonly class IssueDeviceToken
{
    public const int LIFETIME_DAYS = 30;

    public function handle(User $user, string $deviceName, ?DevicePlatform $platform): NewAccessToken
    {
        return DB::transaction(function () use ($user, $deviceName, $platform): NewAccessToken {
            $token = $user->createToken($deviceName, $this->abilitiesFor($user), now()->addDays(self::LIFETIME_DAYS));

            Device::query()->create([
                'user_id' => $user->id,
                'personal_access_token_id' => $token->accessToken->getKey(),
                'platform' => $platform,
            ]);

            return $token;
        });
    }

    /**
     * @return list<string>
     */
    public function abilitiesFor(User $user): array
    {
        $abilities = ['read'];

        foreach ($user->memberships()->where('status', MembershipStatus::Active)->get() as $membership) {
            array_push($abilities, ...$membership->role->abilities());
        }

        $abilities = array_unique($abilities);
        sort($abilities);

        return $abilities;
    }
}
