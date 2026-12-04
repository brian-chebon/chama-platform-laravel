<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Merry-go-round (SPEC §8): a cycle runs on a contribution schedule that pays into the pot (2100). Each round one
| member, in slot order, takes the round's pot. Swapping places needs both members and an official; a payout needs two
| officials (ADR 0009).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mgr_cycles', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('group_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('schedule_id')->constrained('contribution_schedules')->restrictOnDelete();
            $table->string('name');
            $table->string('order_method', 16);
            $table->string('status', 16)->default('active');
            $table->foreignUlid('started_by')->constrained('memberships')->restrictOnDelete();
            $table->timestamps();

            $table->index(['group_id', 'status']);
        });

        Schema::create('mgr_slots', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('group_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('cycle_id')->constrained('mgr_cycles')->restrictOnDelete();
            $table->foreignUlid('member_id')->constrained('memberships')->restrictOnDelete();
            $table->unsignedSmallInteger('position');
            $table->date('payout_on');
            // The round's pot: the schedule's amount from every member in the cycle.
            $table->unsignedBigInteger('amount_minor');
            $table->string('status', 16)->default('pending');
            $table->timestamp('swapped_at')->nullable();
            $table->date('paid_out_on')->nullable();
            $table->foreignUlid('payout_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $table->string('skip_reason')->nullable();
            $table->timestamps();

            $table->unique(['cycle_id', 'position']);
            $table->unique(['cycle_id', 'member_id']);
            $table->index(['group_id', 'payout_on']);
        });

        Schema::create('mgr_swaps', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('group_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('from_slot_id')->constrained('mgr_slots')->restrictOnDelete();
            $table->foreignUlid('to_slot_id')->constrained('mgr_slots')->restrictOnDelete();
            $table->string('status', 16)->default('pending');
            $table->timestamp('accepted_at')->nullable();
            $table->foreignUlid('confirmed_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['group_id', 'status']);
        });

        if (in_array(DB::getDriverName(), ['mysql', 'pgsql'], true)) {
            DB::statement('ALTER TABLE mgr_slots ADD CONSTRAINT mgr_slots_amount_positive CHECK (amount_minor > 0)');
            DB::statement('ALTER TABLE mgr_swaps ADD CONSTRAINT mgr_swaps_two_slots CHECK (from_slot_id <> to_slot_id)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mgr_swaps');
        Schema::dropIfExists('mgr_slots');
        Schema::dropIfExists('mgr_cycles');
    }
};
