<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fine rules, fines (SPEC §6) and the two-official approvals that waive them (SPEC §1, §3, ADR 0009).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fine_rules', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('group_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('type', 24);
            // A fixed amount, or (late contributions only) a share of what the period expected, in basis points.
            $table->unsignedBigInteger('amount_minor')->nullable();
            $table->unsignedInteger('rate_bp')->nullable();
            $table->foreignUlid('schedule_id')->nullable()->constrained('contribution_schedules')->cascadeOnDelete();
            $table->unsignedSmallInteger('grace_days')->default(0);
            // Deadlines before this day are never fined, so a new rule doesn't reach back over old periods.
            $table->date('starts_on');
            // The last deadline the scheduler has checked, so each run only looks at the days since.
            $table->date('applied_through')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index(['group_id', 'type', 'active']);
        });

        Schema::create('fines', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('group_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('member_id')->constrained('memberships')->restrictOnDelete();
            $table->foreignUlid('rule_id')->nullable()->constrained('fine_rules')->restrictOnDelete();
            $table->foreignUlid('period_id')->nullable()->constrained('contribution_periods')->restrictOnDelete();
            $table->string('reason');
            $table->unsignedBigInteger('amount_minor');
            $table->string('status', 16)->default('outstanding');
            $table->date('charged_on');
            $table->foreignUlid('journal_entry_id')->nullable()->constrained()->restrictOnDelete();
            // Null when the scheduler charged it.
            $table->foreignUlid('charged_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->foreignUlid('waiver_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $table->timestamp('waived_at')->nullable();
            $table->timestamps();

            // The scheduler's idempotency (SPEC §6): one fine per rule, member and period. Fines charged by hand have
            // no rule or period, and NULLs never collide, so they are not limited.
            $table->unique(['rule_id', 'member_id', 'period_id']);
            $table->index(['group_id', 'member_id', 'status']);
            $table->index(['group_id', 'charged_on']);
        });

        Schema::create('approvals', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('group_id')->constrained()->cascadeOnDelete();
            $table->string('action', 32);
            $table->ulidMorphs('subject');
            $table->foreignUlid('maker_id')->constrained('memberships');
            $table->string('reason');
            $table->string('status', 16)->default('pending');
            $table->foreignUlid('checker_id')->nullable()->constrained('memberships');
            $table->string('decision_note')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['group_id', 'status']);
        });

        if (in_array(DB::getDriverName(), ['mysql', 'pgsql'], true)) {
            DB::statement('ALTER TABLE fines ADD CONSTRAINT fines_amount_positive CHECK (amount_minor > 0)');
            DB::statement('ALTER TABLE fine_rules ADD CONSTRAINT fine_rules_amount_or_rate CHECK ((amount_minor IS NULL) <> (rate_bp IS NULL))');
            DB::statement('ALTER TABLE fine_rules ADD CONSTRAINT fine_rules_amount_positive CHECK (amount_minor IS NULL OR amount_minor > 0)');
            DB::statement('ALTER TABLE fine_rules ADD CONSTRAINT fine_rules_rate_positive CHECK (rate_bp IS NULL OR rate_bp > 0)');
            // Maker ≠ checker (CLAUDE.md rule 5), held by the database as well as the code.
            DB::statement('ALTER TABLE approvals ADD CONSTRAINT approvals_checker_not_maker CHECK (checker_id IS NULL OR checker_id <> maker_id)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('approvals');
        Schema::dropIfExists('fines');
        Schema::dropIfExists('fine_rules');
    }
};
