<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Ai;

use App\Domain\Ai\Models\AiQuestion;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\AiQuestionResource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\Response;
use Knuckles\Scribe\Attributes\ResponseFromFile;
use Knuckles\Scribe\Attributes\UrlParam;

/**
 * The questions a member asked the records, and their answers (SPEC §20a). Each person sees only their own; anyone
 * else's is a 404.
 */
#[Group('AI')]
final class AiRequestController extends Controller
{
    public const int RECENT = 20;

    public function __construct(private readonly CurrentGroup $currentGroup) {}

    #[Endpoint('My questions to the records', 'Your last 20 questions in this group, newest first, with their answers.')]
    #[UrlParam('group', 'string', 'The group ULID.', example: '01je6q4m2z0000000000000001')]
    #[ResponseFromFile('docs/api/responses/ai-requests.index.json')]
    public function index(): AnonymousResourceCollection
    {
        return AiQuestionResource::collection($this->mine()->latest()->latest('id')->limit(self::RECENT)->get());
    }

    #[Endpoint('One question and its answer', '`status` is `queued`, then `ready` (with `answer` and `citations`), `refused` or `failed` (with the reason in `problem`).')]
    #[UrlParam('group', 'string', 'The group ULID.', example: '01je6q4m2z0000000000000001')]
    #[UrlParam('question', 'string', 'The question ULID.', example: '01je6q4m2z0000000000000160')]
    #[ResponseFromFile('docs/api/responses/ai-requests.show.json')]
    #[Response(status: 404, description: 'Not one of your questions')]
    public function show(string $question): AiQuestionResource
    {
        return new AiQuestionResource($this->mine()->whereKey($question)->firstOrFail());
    }

    /**
     * @return Builder<AiQuestion>
     */
    private function mine(): Builder
    {
        return AiQuestion::query()->where('membership_id', $this->currentGroup->membership()->getKey());
    }
}
