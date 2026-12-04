<?php

declare(strict_types=1);

namespace App\Domain\Payments;

use App\Domain\Groups\Models\Group;
use App\Domain\Groups\Tenancy\GroupScope;
use App\Domain\Payments\Models\MpesaSetting;
use Illuminate\Contracts\Config\Repository as Config;

/**
 * Finds which group a C2B payment is for. Safaricom names only the paybill or till (BusinessShortCode), and each group
 * collects into its own, so this is one of the documented places that look past the tenant scope (BelongsToGroup). It
 * reads only group_id; everything after that runs inside the group with the scope back on.
 *
 * Outside production (the Daraja sandbox or the fake driver), a shortcode no group has set up goes to the test group
 * named by MPESA_C2B_GROUP, because sandbox groups share the platform's test shortcode.
 */
final readonly class C2bGroupLocator
{
    public function __construct(private Config $config) {}

    public function groupFor(string $shortcode): ?Group
    {
        $groupId = MpesaSetting::query()
            ->withoutGlobalScope(GroupScope::class)
            ->where(fn ($query) => $query->where('shortcode', $shortcode)->orWhere('till_number', $shortcode))
            ->value('group_id');

        if (is_string($groupId)) {
            return Group::query()->find($groupId);
        }

        $testGroup = $this->config->get('services.mpesa.c2b_group');
        $testing = $this->config->get('services.mpesa.env') === 'sandbox' || $this->config->get('services.mpesa.driver') === 'fake';

        return $testing && is_string($testGroup) && $testGroup !== ''
            ? Group::query()->where('slug', $testGroup)->first()
            : null;
    }
}
