<?php

declare(strict_types=1);

namespace App\Http\Api;

use App\Domain\Payments\Exceptions\IdempotencyKeyReused;
use App\Domain\Payments\Gateway\GatewayUnavailable;
use App\Domain\Shared\DomainRuleViolation;
use App\Domain\Sync\Exceptions\SyncCursorExpired;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Renders API errors as RFC 9457 (formerly 7807) problem details: `application/problem+json` (SPEC §13).
 *
 * Every problem has a machine-readable `code` alongside the standard members, so the app can react without parsing
 * text. Server errors never expose details outside debug mode.
 */
final class ProblemDetails
{
    public const string CONTENT_TYPE = 'application/problem+json';

    public static function render(Throwable $e, Request $request): JsonResponse
    {
        [$status, $code, $title, $detail, $extra] = self::describe($e);

        $headers = $e instanceof HttpExceptionInterface ? $e->getHeaders() : [];

        return new JsonResponse(
            array_filter([
                'type' => 'about:blank',
                'title' => $title,
                'status' => $status,
                'detail' => $detail,
                'instance' => '/'.ltrim($request->path(), '/'),
                'code' => $code,
                ...$extra,
            ], fn (mixed $value): bool => $value !== null),
            $status,
            [...$headers, 'Content-Type' => self::CONTENT_TYPE],
        );
    }

    /**
     * @return array{int, string, string, string|null, array<string, mixed>}
     */
    private static function describe(Throwable $e): array
    {
        return match (true) {
            $e instanceof ValidationException => [
                422, 'validation_failed', 'The request has invalid fields.', $e->getMessage(), ['errors' => $e->errors()],
            ],
            $e instanceof AuthenticationException => [401, 'unauthenticated', 'Sign in to continue.', null, []],
            $e instanceof AuthorizationException => [403, 'forbidden', 'You are not allowed to do this.', null, []],
            $e instanceof ModelNotFoundException => [404, 'not_found', 'Not found.', null, []],
            $e instanceof SyncCursorExpired => [410, 'sync_reset_required', 'This copy is too old to update.', $e->getMessage(), []],
            $e instanceof GatewayUnavailable => [503, 'payment_gateway_unavailable', 'M-Pesa can\'t be reached right now. Try again shortly.', null, []],
            $e instanceof IdempotencyKeyReused => [422, 'idempotency_conflict', 'This key was used for a different request.', $e->getMessage(), []],
            $e instanceof DomainRuleViolation => [
                422, 'domain_rule', 'The request breaks a rule of the group or the ledger.', $e->getMessage(), [],
            ],
            $e instanceof HttpExceptionInterface => self::describeHttp($e),
            default => [
                500, 'server_error', 'Something went wrong on our side.', config('app.debug') ? $e->getMessage() : null, [],
            ],
        };
    }

    /**
     * @return array{int, string, string, string|null, array<string, mixed>}
     */
    private static function describeHttp(HttpExceptionInterface $e): array
    {
        $status = $e->getStatusCode();

        return match ($status) {
            401 => [401, 'unauthenticated', 'Sign in to continue.', null, []],
            403 => [403, 'forbidden', 'You are not allowed to do this.', null, []],
            404 => [404, 'not_found', 'Not found.', null, []],
            405 => [405, 'method_not_allowed', 'This method is not allowed here.', null, []],
            429 => [429, 'rate_limited', 'Too many requests. Try again shortly.', null, []],
            default => [$status, 'http_error', 'The request could not be completed.', null, []],
        };
    }
}
