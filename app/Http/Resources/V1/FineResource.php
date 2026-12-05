<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Domain\Approvals\Enums\ApprovalAction;
use App\Domain\Approvals\Enums\ApprovalStatus;
use App\Domain\Approvals\Models\Approval;
use App\Domain\Fines\Models\Fine;
use App\Domain\Fines\Models\FinePayment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * A fine (SPEC §6, §13): what for, how much, how much is paid, and why. Officials also see a waiver waiting for a
 * second official, when the controller loaded one into `pendingWaiver`.
 *
 * @mixin Fine
 */
final class FineResource extends JsonResource
{
    public ?Approval $pendingWaiver = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'member' => ['id' => $this->member_id, 'member_no' => $this->member->member_no, 'name' => $this->member->user->name],
            'reason' => $this->reason,
            'amount' => $this->amount_minor,
            'paid' => $this->paid_minor,
            'remaining' => $this->remaining(),
            'status' => $this->status->value,
            'charged_on' => $this->charged_on->toDateString(),
            'rule' => $this->rule === null ? null : ['id' => $this->rule->id, 'name' => $this->rule->name, 'type' => $this->rule->type->value],
            'meeting_id' => $this->meeting_id,
            'payments' => $this->whenLoaded('payments', fn (): array => $this->payments
                ->map(fn (FinePayment $p): array => ['amount' => $p->amount_minor, 'method' => $p->method->value, 'received_on' => $p->received_on->toDateString()])
                ->values()->all()),
            'waiver' => $this->pendingWaiver instanceof Approval ? [
                'maker_id' => $this->pendingWaiver->maker_id,
                'maker' => $this->pendingWaiver->maker->user->name,
                'reason' => $this->pendingWaiver->reason,
            ] : null,
        ];
    }

    /**
     * Adds each fine's waiver waiting for a second official (officials only), so the app or page can offer "approve".
     */
    public static function withWaivers(AnonymousResourceCollection $fines): AnonymousResourceCollection
    {
        if (! Gate::allows('viewAll', Fine::class)) {
            return $fines;
        }

        /** @var Collection<int, FineResource> $resources */
        $resources = $fines->collection;
        $waivers = Approval::query()
            ->with('maker.user')
            ->where('action', ApprovalAction::FineWaiver)
            ->where('status', ApprovalStatus::Pending)
            ->whereIn('subject_id', $resources->map(fn (FineResource $r): string => $r->resource->id)->all())
            ->get()
            ->keyBy('subject_id');

        foreach ($resources as $resource) {
            $resource->pendingWaiver = $waivers->get($resource->resource->id);
        }

        return $fines;
    }
}
