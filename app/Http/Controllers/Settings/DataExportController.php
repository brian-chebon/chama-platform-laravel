<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Domain\Identity\PersonalDataExport;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Downloads everything the platform holds about the signed-in person, as JSON (SPEC §24, the right of access).
 */
final class DataExportController extends Controller
{
    public function __invoke(Request $request, PersonalDataExport $export): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $data = $export->for($user);

        return response()->streamDownload(function () use ($data): void {
            echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }, 'my-chama-data-'.now()->toDateString().'.json', ['Content-Type' => 'application/json']);
    }
}
