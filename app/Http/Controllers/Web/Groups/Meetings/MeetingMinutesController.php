<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Groups\Meetings;

use App\Domain\Meetings\Actions\SaveMinutes;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Models\MeetingMinutes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class MeetingMinutesController extends MeetingStepController
{
    public function update(Request $request, Meeting $meeting, SaveMinutes $save): RedirectResponse
    {
        Gate::authorize('update', $meeting);
        $data = $request->validate([
            'body' => ['required', 'string', 'max:65000'],
            'resolutions' => ['nullable', 'string', 'max:20000'],
        ]);
        // One resolution per line on the web form.
        $resolutions = preg_split('/\R/', (string) ($data['resolutions'] ?? '')) ?: [];

        return $this->step($meeting, fn (): MeetingMinutes => $save->handle($meeting, $this->currentGroup->membership(), $data['body'], $resolutions), __('The minutes are saved as a draft.'));
    }
}
