<?php

declare(strict_types=1);

namespace App\Domain\Audit\Http\Middleware;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\Models\AuditLog;
use App\Domain\Groups\Models\Membership;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Writes the audit log (SPEC §24): every request that would change something in a group, made by one of its officials,
 * with how it went. It stores the route and the ids in it, never the form, so no amounts, phone numbers or reasons
 * leave the records they belong to. Members' own requests are not audited.
 */
final readonly class RecordOfficialActions
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $membership = $request->attributes->get('membership');
        $name = $request->route()?->getName();

        if ($request->isMethodSafe() || ! $membership instanceof Membership || ! $membership->isOfficial() || $name === null) {
            return $response;
        }

        [$action, $channel] = AuditAction::fromRouteName($name);

        if (in_array($action, AuditAction::READS, true)) {
            return $response;
        }

        $status = $response->getStatusCode();
        $refused = $status >= 400 || ($request->hasSession() && $request->session()->has('errors'));

        try {
            AuditLog::query()->create([
                'group_id' => $membership->group_id,
                'membership_id' => $membership->getKey(),
                'user_id' => $membership->user_id,
                'action' => Str::limit($action, 64, ''),
                'channel' => $channel,
                'subject' => $this->subject($request) ?: null,
                'outcome' => match (true) {
                    $status >= 500 => 'failed',
                    $refused => 'refused',
                    default => 'done',
                },
                'status' => $status,
                'ip' => $request->ip(),
                'user_agent' => Str::limit((string) $request->userAgent(), 255, ''),
            ]);
        } catch (Throwable $e) {
            // The action itself has happened; losing its audit line must not turn it into an error.
            report($e);
        }

        return $response;
    }

    /**
     * @return array<string, string>
     */
    private function subject(Request $request): array
    {
        $subject = [];

        foreach ($request->route()?->parameters() ?? [] as $key => $value) {
            $id = match (true) {
                $value instanceof Model => $value->getKey(),
                is_scalar($value) => $value,
                default => null,
            };

            if (is_scalar($id)) {
                $subject[$key] = (string) $id;
            }
        }

        return $subject;
    }
}
