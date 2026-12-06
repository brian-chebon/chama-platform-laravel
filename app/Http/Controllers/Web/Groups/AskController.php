<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups;

use App\Domain\Ai\Actions\AskTheRecords;
use App\Domain\Ai\AiBudget;
use App\Domain\Ai\Models\AiQuestion;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Http\Controllers\Api\V1\Ai\AiRequestController;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\AiQuestionResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Ask (SPEC §20a): any member asks the group's records a question and reads the answer with the passages it quotes.
 * Each person sees only their own questions.
 */
final class AskController extends Controller
{
    public function __construct(private readonly CurrentGroup $currentGroup) {}

    public function index(AiBudget $budget): Response
    {
        $group = $this->currentGroup->get();

        return Inertia::render('groups/ask', [
            'enabled' => $budget->enabled($group),
            'remaining' => $budget->remaining($group),
            'maxLength' => AiQuestion::MAX_LENGTH,
            'questions' => fn (): array => AiQuestionResource::collection(AiQuestion::query()
                ->where('membership_id', $this->currentGroup->membership()->getKey())
                ->latest()->latest('id')->limit(AiRequestController::RECENT)->get())->resolve(),
        ]);
    }

    public function store(Request $request, AskTheRecords $ask): RedirectResponse
    {
        $validated = $request->validate(['question' => ['required', 'string', 'min:3', 'max:'.AiQuestion::MAX_LENGTH]]);

        $ask->handle($this->currentGroup->membership(), trim((string) $validated['question']));

        return to_route('groups.ask.index', $this->currentGroup->get());
    }
}
