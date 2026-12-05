<?php

declare(strict_types=1);

namespace App\Domain\Sync;

use App\Domain\Groups\Models\Membership;
use App\Domain\Sync\Exceptions\RejectedMutation;
use App\Domain\Sync\Handlers\MarkAttendanceOffline;
use App\Domain\Sync\Handlers\MutationHandler;
use App\Domain\Sync\Handlers\RecordCashContribution;
use App\Domain\Sync\Handlers\SaveMinutesDraftOffline;
use App\Domain\Sync\Models\SyncMutation;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Applies a batch of offline mutations from the app (SPEC §14).
 *
 * - Mutations are applied oldest `recorded_at` first; results come back in the order they were sent.
 * - Each mutation commits on its own, together with its row in the idempotency log. If the batch fails part-way, the
 *   app sends it again and the ones already done answer `duplicate`.
 * - A repeated key gets its first result back: `duplicate` if it was applied, the same rejection if it was rejected.
 *   To try again after a rejection, the app sends a new mutation with a new key.
 * - A repeated key with a different type or payload is a client bug that would otherwise lose a change silently, so it
 *   is rejected as `idempotency_conflict` and nothing is applied.
 */
final readonly class SyncPusher
{
    /**
     * Types the platform accepts offline, each with its handler. (`unsupported_type` stays a reserved code, for a type
     * the contract names before its handler is built.)
     *
     * @var array<string, class-string<MutationHandler>>
     */
    public const array TYPES = [
        'contribution.cash_recorded' => RecordCashContribution::class,
        'attendance.marked' => MarkAttendanceOffline::class,
        'minutes.draft_saved' => SaveMinutesDraftOffline::class,
    ];

    /**
     * @param  list<array{id: string, idempotency_key: string, type: string, payload: array<array-key, mixed>, recorded_at: string}>  $mutations
     * @return list<MutationResult>
     */
    public function push(Membership $actor, array $mutations): array
    {
        $order = array_keys($mutations);
        usort($order, fn (int $a, int $b): int => [CarbonImmutable::parse($mutations[$a]['recorded_at']), $a]
            <=> [CarbonImmutable::parse($mutations[$b]['recorded_at']), $b]);

        $results = [];

        foreach ($order as $index) {
            $results[$index] = $this->apply($actor, $mutations[$index]);
        }

        ksort($results);

        return array_values($results);
    }

    /**
     * @param  array{id: string, idempotency_key: string, type: string, payload: array<array-key, mixed>, recorded_at: string}  $mutation
     */
    private function apply(Membership $actor, array $mutation): MutationResult
    {
        $logged = $this->logged($mutation['idempotency_key']);

        if ($logged instanceof SyncMutation) {
            return $this->replay($mutation, $logged);
        }

        try {
            DB::transaction(function () use ($actor, $mutation): void {
                $this->log($actor, $mutation, MutationStatus::Applied);
                $this->handler($mutation['type'])->apply($actor, $mutation['payload'], $mutation['idempotency_key']);
            });

            return new MutationResult($mutation['id'], MutationStatus::Applied);
        } catch (RejectedMutation $e) {
            return $this->reject($actor, $mutation, $e);
        } catch (UniqueConstraintViolationException $e) {
            // Another push with the same key got there first.
            $logged = $this->logged($mutation['idempotency_key']) ?? throw $e;

            return $this->replay($mutation, $logged);
        }
    }

    /**
     * @param  array{id: string, idempotency_key: string, type: string, payload: array<array-key, mixed>, recorded_at: string}  $mutation
     */
    private function reject(Membership $actor, array $mutation, RejectedMutation $e): MutationResult
    {
        try {
            $this->log($actor, $mutation, MutationStatus::Rejected, $e->reason, $e->getMessage());
        } catch (UniqueConstraintViolationException $race) {
            $logged = $this->logged($mutation['idempotency_key']) ?? throw $race;

            return $this->replay($mutation, $logged);
        }

        return new MutationResult($mutation['id'], MutationStatus::Rejected, $e->reason, $e->getMessage());
    }

    private function handler(string $type): MutationHandler
    {
        if (! array_key_exists($type, self::TYPES)) {
            throw new RejectedMutation('unknown_type', "The server doesn't know the mutation type \"{$type}\".");
        }

        return resolve(self::TYPES[$type]);
    }

    /**
     * @param  array{id: string, idempotency_key: string, type: string, payload: array<array-key, mixed>, recorded_at: string}  $mutation
     */
    private function log(Membership $actor, array $mutation, MutationStatus $status, ?string $code = null, ?string $message = null): void
    {
        SyncMutation::query()->create([
            'membership_id' => $actor->getKey(),
            'mutation_id' => $mutation['id'],
            'idempotency_key' => $mutation['idempotency_key'],
            'type' => mb_substr($mutation['type'], 0, 60),
            'payload_hash' => $this->hash($mutation),
            'status' => $status,
            'code' => $code,
            'message' => $message === null ? null : mb_substr($message, 0, 255),
            'recorded_at' => CarbonImmutable::parse($mutation['recorded_at']),
        ]);
    }

    private function logged(string $idempotencyKey): ?SyncMutation
    {
        return SyncMutation::query()->where('idempotency_key', $idempotencyKey)->first();
    }

    /**
     * @param  array{id: string, idempotency_key: string, type: string, payload: array<array-key, mixed>, recorded_at: string}  $mutation
     */
    private function replay(array $mutation, SyncMutation $logged): MutationResult
    {
        if ($logged->payload_hash !== null && ! hash_equals($logged->payload_hash, $this->hash($mutation))) {
            return new MutationResult(
                $mutation['id'],
                MutationStatus::Rejected,
                'idempotency_conflict',
                'This key was already used for a different change. Send this one as a new mutation.',
            );
        }

        return $logged->status === MutationStatus::Rejected
            ? new MutationResult($mutation['id'], MutationStatus::Rejected, $logged->code, $logged->message)
            : new MutationResult($mutation['id'], MutationStatus::Duplicate);
    }

    /**
     * SHA-256 of the type and the payload with its object keys sorted, so the same change hashes the same whichever way
     * the app ordered the keys.
     *
     * @param  array{type: string, payload: array<array-key, mixed>}  $mutation
     */
    private function hash(array $mutation): string
    {
        return hash('sha256', $mutation['type']."\n".json_encode(
            self::canonical($mutation['payload']),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR,
        ));
    }

    private static function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        return array_map(self::canonical(...), $value);
    }
}
