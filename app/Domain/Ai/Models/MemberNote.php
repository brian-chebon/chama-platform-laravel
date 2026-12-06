<?php

declare(strict_types=1);

namespace App\Domain\Ai\Models;

use App\Domain\Ai\Enums\SummaryStatus;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\BelongsToGroup;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A member's plain-language note on their month (SPEC §20c): written by the AI from the figures in [facts], which come
 * from the group's books. Same lifecycle as the other AI features: queued, then ready, refused or failed.
 *
 * @property string $id
 * @property string $group_id
 * @property string $membership_id
 * @property string $month
 * @property string $locale
 * @property SummaryStatus $status
 * @property list<string> $facts
 * @property string|null $note
 * @property string|null $ai_batch_id
 * @property int|null $prompt_version
 * @property string|null $model
 * @property string|null $problem
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Membership $member
 */
#[Fillable(['membership_id', 'month', 'locale', 'status', 'facts', 'note', 'ai_batch_id', 'prompt_version', 'model', 'problem'])]
#[Table(name: 'member_notes')]
class MemberNote extends Model
{
    use BelongsToGroup;
    use HasUlids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SummaryStatus::class,
            'facts' => 'array',
            'prompt_version' => 'integer',
        ];
    }

    /**
     * A YYYY-MM month as words in [locale]: "March 2026", "Machi 2026".
     */
    public static function monthName(string $month, string $locale): string
    {
        $start = CarbonImmutable::createFromFormat('!Y-m', $month);
        $localized = $start?->locale($locale);

        return $localized instanceof CarbonImmutable ? $localized->translatedFormat('F Y') : $month;
    }

    /**
     * @return BelongsTo<Membership, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'membership_id');
    }
}
