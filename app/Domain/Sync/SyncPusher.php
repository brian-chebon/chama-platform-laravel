<?php

declare(strict_types=1);

namespace App\Domain\Sync;

use App\Domain\Groups\Models\Membership;
use App\Domain\Sync\Exceptions\RejectedMutation;
use App\Domain\Sync\Handlers\MutationHandler;
use App\Domain\Sync\Handlers\RecordCashContribution;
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
 */
final readonly class SyncPusher
{
    /**
     * Types the platform accepts offline. A type listed here with no handler is accepted by the contract but not built
     * yet, so it is rejected as `unsupported_type` rather than `unknown_type`.
     *
     * @var array<string, class-string<MutationHandler>|null>
     */
    public const array TYPES = [
        'contribution.cash_recorded' => RecordCashContribution::class,
        'attendance.marked' => null,
        'minutes.draft_saved' => null,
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
            return $this->replay($mutation['id'], $logged);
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

            return $this->replay($mutation['id'], $logged);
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

            return $this->replay($mutation['id'], $logged);
        }

        return new MutationResult($mutation['id'], MutationStatus::Rejected, $e->reason, $e->getMessage());
    }

    private function handler(string $type): MutationHandler
    {
        if (! array_key_exists($type, self::TYPES)) {
            throw new RejectedMutation('unknown_type', "The server doesn't know the mutation type \"{$type}\".");
        }

        $handler = self::TYPES[$type] ?? throw new RejectedMutation('unsupported_type', "\"{$type}\" can't be synced yet.");

        return resolve($handler);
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

    private function replay(string $id, SyncMutation $logged): MutationResult
    {
        return $logged->status === MutationStatus::Rejected
            ? new MutationResult($id, MutationStatus::Rejected, $logged->code, $logged->message)
            : new MutationResult($id, MutationStatus::Duplicate);
    }
}
