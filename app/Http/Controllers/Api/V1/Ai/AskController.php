<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Ai;

use App\Domain\Ai\Actions\AskTheRecords;
use App\Domain\Ai\Models\AiQuestion;
use App\Domain\Groups\Tenancy\CurrentGroup;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\AiQuestionResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Knuckles\Scribe\Attributes\BodyParam;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\Response;
use Knuckles\Scribe\Attributes\ResponseFromFile;
use Knuckles\Scribe\Attributes\UrlParam;

#[Group('AI')]
final class AskController extends Controller
{
    #[Endpoint('Ask the group\'s records', <<<'TXT'
        Any member, when the group has AI turned on (SPEC §20a). The question is answered in the background from the
        group's documents and the last 12 months of published minutes, quoting them in `citations`. Poll
        `GET ai-requests/{id}`, or listen for `AiAnswerReady` on your own channel. Only you can read your questions.
        TXT)]
    #[UrlParam('group', 'string', 'The group ULID.', example: '01je6q4m2z0000000000000001')]
    #[BodyParam('question', 'string', 'Up to 500 characters, in English or Kiswahili.', example: 'How much can I borrow?')]
    #[ResponseFromFile('docs/api/responses/ask.store.json', 202)]
    #[Response(['message' => 'There is nothing to answer from yet: upload the constitution, or publish some minutes.'], 422)]
    public function store(Request $request, CurrentGroup $currentGroup, AskTheRecords $ask): JsonResponse
    {
        $validated = $request->validate(['question' => ['required', 'string', 'min:3', 'max:'.AiQuestion::MAX_LENGTH]]);

        return new AiQuestionResource($ask->handle($currentGroup->membership(), trim((string) $validated['question'])))
            ->response()
            ->setStatusCode(202);
    }
}
