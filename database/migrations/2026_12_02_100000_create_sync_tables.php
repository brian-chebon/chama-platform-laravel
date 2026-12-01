<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Offline sync for the app (SPEC §14).
     *
     * - groups.sync_seq: the group's change counter. Incrementing it locks the group row until the transaction commits,
     *   so a group's changes commit in sequence order and a pull cursor never skips one.
     * - groups.sync_floor: the highest sequence number pruned away; a cursor below it must pull again from the start.
     * - sync_changes: one row per create, update or delete of a synced model. Pull reads it after a cursor. Tombstones
     *   are the rows with `deleted`.
     * - sync_mutations: the idempotency log for pushed mutations, one row per key per group, with its result.
     */
    public function up(): void
    {
        Schema::table('groups', function (Blueprint $table): void {
            $table->unsignedBigInteger('sync_seq')->default(0);
            $table->unsignedBigInteger('sync_floor')->default(0);
        });

        Schema::create('sync_changes', function (Blueprint $table): void {
            $table->id();
            $table->foreignUlid('group_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('seq');
            $table->string('model', 40);
            $table->string('model_id', 26);
            $table->boolean('deleted')->default(false);
            $table->timestamp('created_at')->nullable();

            $table->unique(['group_id', 'seq']);
            $table->index(['group_id', 'model', 'model_id']);
        });

        Schema::create('sync_mutations', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('group_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('membership_id')->nullable()->constrained()->nullOnDelete();
            $table->string('mutation_id', 26);
            $table->string('idempotency_key', 100);
            $table->string('type', 60);
            $table->string('status', 12);
            $table->string('code', 60)->nullable();
            $table->string('message')->nullable();
            $table->timestamp('recorded_at')->nullable();
            $table->timestamps();

            $table->unique(['group_id', 'idempotency_key']);
        });

        $this->backfill();
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_mutations');
        Schema::dropIfExists('sync_changes');

        Schema::table('groups', function (Blueprint $table): void {
            $table->dropColumn(['sync_seq', 'sync_floor']);
        });
    }

    /**
     * Logs what already exists, so a first pull on an existing group gets everything.
     */
    private function backfill(): void
    {
        $sources = ['member' => 'memberships', 'contribution_schedule' => 'contribution_schedules', 'contribution' => 'contributions'];
        $now = now();

        foreach (DB::table('groups')->pluck('id') as $groupId) {
            $seq = 0;

            foreach ($sources as $model => $table) {
                foreach (DB::table($table)->where('group_id', $groupId)->orderBy('id')->pluck('id') as $id) {
                    DB::table('sync_changes')->insert([
                        'group_id' => $groupId,
                        'seq' => ++$seq,
                        'model' => $model,
                        'model_id' => $id,
                        'deleted' => false,
                        'created_at' => $now,
                    ]);
                }
            }

            DB::table('groups')->where('id', $groupId)->update(['sync_seq' => $seq]);
        }
    }
};
