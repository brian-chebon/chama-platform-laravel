<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * GET /.well-known/assetlinks.json: lets the Android app open this host's join links (app SPEC §3.11). Android reads it
 * once when the app is installed, and trusts the app with `https://<host>/join/…` only if the package and its signing
 * certificate's SHA-256 are here. Empty until ANDROID_APP_SHA256 is set, so no build is trusted by accident.
 */
final class AssetLinksController extends Controller
{
    public function __invoke(): JsonResponse
    {
        /** @var list<string> $fingerprints */
        $fingerprints = config('services.android.sha256', []);
        /** @var list<string> $packages */
        $packages = config('services.android.packages', []);

        $statements = $fingerprints === [] ? [] : array_map(fn (string $package): array => [
            'relation' => ['delegate_permission/common.handle_all_urls'],
            'target' => [
                'namespace' => 'android_app',
                'package_name' => $package,
                'sha256_cert_fingerprints' => $fingerprints,
            ],
        ], $packages);

        return response()->json($statements)->header('Cache-Control', 'public, max-age=3600');
    }
}
