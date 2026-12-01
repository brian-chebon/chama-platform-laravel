<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Contribution schedules, their periods, and the contributions themselves (SPEC §6).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contribution_schedules', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('group_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedBigInteger('amount_minor');
            $table->string('frequency', 16);
            $table->unsignedTinyInteger('due_day')->nullable();
            $table->string('account_code', 8)->default('2000');
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index(['group_id', 'active']);
        });

        Schema::create('contribution_schedule_overrides', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('group_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('schedule_id')->constrained('contribution_schedules')->cascadeOnDelete();
            $table->foreignUlid('member_id')->constrained('memberships')->cascadeOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->timestamps();

            $table->unique(['schedule_id', 'member_id']);
            $table->index(['group_id', 'schedule_id']);
        });

        Schema::create('contribution_periods', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('group_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('schedule_id')->constrained('contribution_schedules')->cascadeOnDelete();
            $table->date('starts_on');
            $table->date('due_on');
            $table->string('label', 32);
            $table->timestamps();

            $table->unique(['schedule_id', 'due_on']);
            $table->index(['group_id', 'due_on']);
        });

        Schema::create('contributions', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('group_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('schedule_id')->constrained('contribution_schedules')->restrictOnDelete();
            $table->foreignUlid('member_id')->constrained('memberships')->restrictOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->string('method', 16);
            $table->date('received_on');
            $table->foreignUlid('journal_entry_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignUlid('recorded_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->string('idempotency_key', 191)->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->foreignUlid('voided_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->string('void_reason')->nullable();
            $table->timestamps();

            $table->unique(['group_id', 'idempotency_key']);
            $table->index(['group_id', 'schedule_id', 'member_id']);
            $table->index(['group_id', 'received_on']);
        });

        if (in_array(DB::getDriverName(), ['mysql', 'pgsql'], true)) {
            DB::statement('ALTER TABLE contributions ADD CONSTRAINT contributions_amount_positive CHECK (amount_minor > 0)');
            DB::statement('ALTER TABLE contribution_schedules ADD CONSTRAINT contribution_schedules_amount_positive CHECK (amount_minor > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('contributions');
        Schema::dropIfExists('contribution_periods');
        Schema::dropIfExists('contribution_schedule_overrides');
        Schema::dropIfExists('contribution_schedules');
    }
};
