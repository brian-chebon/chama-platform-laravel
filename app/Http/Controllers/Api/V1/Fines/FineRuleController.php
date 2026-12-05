<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Fines;

use App\Domain\Contributions\Models\ContributionSchedule;
use App\Domain\Fines\Actions\CreateFineRule;
use App\Domain\Fines\Actions\UpdateFineRule;
use App\Domain\Fines\Enums\FineRuleType;
use App\Domain\Fines\Models\Fine;
use App\Domain\Fines\Models\FineRule;
use App\Domain\Shared\Money;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\FineRuleResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Knuckles\Scribe\Attributes\BodyParam;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\ResponseFromFile;

/**
 * The group's fine rules (SPEC §6): every member reads them; the chairperson or the treasurer sets them.
 */
#[Group('Fines')]
final class FineRuleController extends Controller
{
    #[Endpoint('List fine rules')]
    #[ResponseFromFile('docs/api/responses/fine-rules.index.json')]
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Fine::class);

        return FineRuleResource::collection(FineRule::query()->with('schedule')->orderBy('name')->get());
    }

    #[Endpoint('Add a fine rule', 'The chairperson or the treasurer. A rule is a fixed `amount_minor`, or for late contributions a `rate_bp` of what the period expected; late contributions name their schedule. It fines only deadlines from `starts_on` (default today).')]
    #[BodyParam('name', 'string', 'Shown with each fine.', example: 'Late savings')]
    #[BodyParam('type', 'string', '`late_contribution`, `absence`, `late_arrival` or `custom`.', example: 'late_contribution')]
    #[BodyParam('amount_minor', 'integer', 'A fixed amount, in cents.', required: false, example: 10000)]
    #[BodyParam('rate_bp', 'integer', 'Late contributions only: basis points of the amount due.', required: false, example: 'No-example')]
    #[BodyParam('schedule_id', 'string', 'Late contributions only.', required: false, example: '01je6q4m2z0000000000000018')]
    #[BodyParam('grace_days', 'integer', 'Days after the due date before the fine (0 to 60).', required: false, example: 3)]
    public function store(Request $request, CreateFineRule $create): JsonResponse
    {
        Gate::authorize('manageRules', Fine::class);
        $data = $this->validated($request, creating: true);
        $schedule = isset($data['schedule_id'])
            ? (ContributionSchedule::query()->find((string) $data['schedule_id']) ?? throw ValidationException::withMessages(['schedule_id' => __("Choose one of this group's schedules.")]))
            : null;

        $rule = $create->handle(
            (string) $data['name'],
            FineRuleType::from((string) $data['type']),
            isset($data['amount_minor']) ? Money::ofMinor((int) $data['amount_minor']) : null,
            isset($data['rate_bp']) ? (int) $data['rate_bp'] : null,
            $schedule,
            (int) ($data['grace_days'] ?? 0),
        );

        return new FineRuleResource($rule->load('schedule'))->response()->setStatusCode(201);
    }

    #[Endpoint('Change a fine rule', 'The chairperson or the treasurer: rename, change the amount, rate or grace days, or switch it off and on. Its type and schedule stay.')]
    #[BodyParam('active', 'boolean', 'Off stops new fines; on again doesn\'t fine the days it was off.', example: false)]
    public function update(Request $request, FineRule $rule, UpdateFineRule $update): FineRuleResource
    {
        Gate::authorize('manageRules', Fine::class);
        $data = $this->validated($request, creating: false);

        $rule = $update->handle(
            $rule,
            (string) ($data['name'] ?? $rule->name),
            array_key_exists('amount_minor', $data) ? ($data['amount_minor'] === null ? null : Money::ofMinor((int) $data['amount_minor'])) : $rule->amount_minor,
            array_key_exists('rate_bp', $data) ? ($data['rate_bp'] === null ? null : (int) $data['rate_bp']) : $rule->rate_bp,
            (int) ($data['grace_days'] ?? $rule->grace_days),
            (bool) ($data['active'] ?? $rule->active),
        );

        return new FineRuleResource($rule->load('schedule'));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, bool $creating): array
    {
        $required = $creating ? 'required' : 'sometimes';

        return $request->validate([
            'name' => [$required, 'string', 'max:80'],
            'type' => [$creating ? 'required' : 'prohibited', Rule::enum(FineRuleType::class)],
            'amount_minor' => ['nullable', 'integer', 'min:1', 'max:100000000'],
            'rate_bp' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'schedule_id' => [$creating ? 'nullable' : 'prohibited', 'string', 'size:26'],
            'grace_days' => ['sometimes', 'integer', 'min:0', 'max:60'],
            'active' => ['sometimes', 'boolean'],
        ]);
    }
}
