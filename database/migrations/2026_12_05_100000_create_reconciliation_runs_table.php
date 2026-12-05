<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reconciliation (SPEC §10, ADR 0011): each run is kept, so officials see when the books were last checked against
 * M-Pesa and what was found.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reconciliation_runs', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('group_id')->constrained()->cascadeOnDelete();
            // "schedule" for the nightly run, "manual" when an official asked for one.
            $table->string('trigger', 16);
            $table->foreignUlid('requested_by')->nullable()->constrained('memberships')->restrictOnDelete();
            // Prompts asked about again, how many of those Safaricom settled, and how many it couldn't be asked about.
            $table->unsignedInteger('requeried')->default(0);
            $table->unsignedInteger('settled')->default(0);
            $table->unsignedInteger('unreachable')->default(0);
            $table->unsignedInteger('issues_opened')->default(0);
            $table->unsignedInteger('issues_closed')->default(0);
            // 2900 in the ledger against the payments the records say are waiting there. Equal when all is well.
            $table->bigInteger('suspense_ledger_minor')->default(0);
            $table->bigInteger('suspense_records_minor')->default(0);
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['group_id', 'started_at']);
        });

        // A prompt whose money went to 2900 (the member left, or the schedule closed, while it was open) is allocated
        // like a paybill payment.
        Schema::table('mpesa_stk_requests', function (Blueprint $table): void {
            $table->timestamp('allocated_at')->nullable()->after('journal_entry_id');
        });
    }

    public function down(): void
    {
        Schema::table('mpesa_stk_requests', function (Blueprint $table): void {
            $table->dropColumn('allocated_at');
        });
        Schema::dropIfExists('reconciliation_runs');
    }
};
