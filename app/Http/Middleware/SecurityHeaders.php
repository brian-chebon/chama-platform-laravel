<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Realtime\RealtimeSettings;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security headers on every response, and a Content Security Policy on pages (SPEC §24).
 *
 * Scripts run only from this origin or with the request's nonce, which Vite's tags and the layout's one inline script
 * carry. Styles allow inline ones too: the React components set style attributes, and an XSS that can only restyle a
 * page is far less than one that runs script. Fonts are self-hosted by the Vite build. Horizon's dashboard is left
 * without a CSP: it compiles Vue templates in the browser (which needs `unsafe-eval`) and is for the operator only.
 */
final class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        Vite::useCspNonce();

        $response = $next($request);
        $headers = $response->headers;

        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        // The microphone stays allowed for this origin, for voice-note minutes (SPEC §9).
        $headers->set('Permissions-Policy', 'camera=(), geolocation=(), payment=(), usb=(), microphone=(self)');

        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        $html = str_starts_with((string) $headers->get('Content-Type'), 'text/html');
        $horizon = $request->is(trim((string) config('horizon.path', 'horizon'), '/').'*');

        if ($html && ! $horizon && ! $headers->has('Content-Security-Policy')) {
            $headers->set('Content-Security-Policy', $this->policy(Vite::cspNonce() ?? '', $request->isSecure()));
        }

        return $response;
    }

    private function policy(string $nonce, bool $secure): string
    {
        // While `npm run dev` runs, the page loads scripts, styles and hot updates from the Vite server.
        $hot = Vite::isRunningHot() ? rtrim((string) file_get_contents(Vite::hotFile())) : null;
        $hotSocket = $hot === null ? null : (string) preg_replace('#^http#', 'ws', $hot);

        $directives = [
            'default-src' => ["'self'"],
            'script-src' => ["'self'", "'nonce-{$nonce}'", $hot],
            'style-src' => ["'self'", "'unsafe-inline'", $hot],
            'img-src' => ["'self'", 'data:', 'blob:'],
            'font-src' => ["'self'", 'data:', $hot],
            // Live updates: the Reverb socket, which in development is on its own port.
            'connect-src' => ["'self'", $hot, $hotSocket, resolve(RealtimeSettings::class)->socketOrigin()],
            'media-src' => ["'self'", 'blob:'],
            'object-src' => ["'none'"],
            'base-uri' => ["'self'"],
            'form-action' => ["'self'"],
            'frame-ancestors' => ["'none'"],
        ];

        $policy = [];

        foreach ($directives as $name => $sources) {
            $policy[] = $name.' '.implode(' ', array_filter($sources));
        }

        if ($secure) {
            $policy[] = 'upgrade-insecure-requests';
        }

        return implode('; ', $policy);
    }
}
