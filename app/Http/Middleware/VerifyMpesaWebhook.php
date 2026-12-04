<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Guards the URLs Safaricom posts to (SPEC §10). The {secret} path segment is the credential, compared in constant
 * time, and it must be at least 32 characters; an optional IP allowlist (MPESA_CALLBACK_IPS) adds a second check. A
 * wrong secret or IP gets a plain 404, as if nothing were here.
 */
final class VerifyMpesaWebhook
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $expected = config()->string('services.mpesa.callback_secret');
        $secret = $request->route('secret');
        /** @var list<string> $allowed */
        $allowed = config()->array('services.mpesa.callback_ips');

        if (strlen($expected) < 32 || ! is_string($secret) || ! hash_equals($expected, $secret)) {
            throw new NotFoundHttpException;
        }

        if ($allowed !== [] && ! in_array($request->ip(), $allowed, true)) {
            throw new NotFoundHttpException;
        }

        return $next($request);
    }
}
