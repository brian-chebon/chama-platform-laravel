<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * C2B: members paying the group's paybill or till directly, without a prompt (SPEC §10, ADR 0010).
 */
return new class extends Migration
{
    public function up(): void
    {
        // A confirmation names the paybill or till it was paid into, and that is how it finds its group. Two groups
        // can't collect into the same one.
        Schema::table('mpesa_settings', function (Blueprint $table): void {
            $table->unique('shortcode');
        });

        Schema::create('mpesa_c2b_receipts', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('group_id')->constrained()->restrictOnDelete();
            // M-Pesa's transaction ID. Unique across all groups, so a repeated confirmation is counted once.
            $table->string('trans_id', 32)->unique();
            $table->string('trans_type', 32);
            $table->string('shortcode', 16);
            // The account number the payer typed (paybills only).
            $table->string('bill_ref', 64)->nullable();
            $table->unsignedBigInteger('amount_minor');
            $table->timestamp('paid_at');
            // Daraja v2 masks the number (2547 ***** 126); only the first name is kept, to help officials allocate.
            $table->string('msisdn_masked', 32)->nullable();
            $table->string('payer_first_name', 64)->nullable();
            $table->string('status', 16);
            $table->string('unmatched_reason', 32)->nullable();
            $table->foreignUlid('member_id')->nullable()->constrained('memberships')->restrictOnDelete();
            $table->foreignUlid('schedule_id')->nullable()->constrained('contribution_schedules')->restrictOnDelete();
            $table->foreignUlid('contribution_id')->nullable()->constrained()->restrictOnDelete();
            // The receipt's own posting: the contribution's entry when matched, Dr 1000 / Cr 2900 when not.
            $table->foreignUlid('journal_entry_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamp('allocated_at')->nullable();
            $table->timestamps();

            $table->index(['group_id', 'status']);
            $table->index(['group_id', 'paid_at']);
        });

        Schema::create('reconciliation_issues', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('group_id')->constrained()->cascadeOnDelete();
            $table->string('type', 32);
            $table->ulidMorphs('subject');
            $table->string('status', 16)->default('open');
            $table->string('resolution')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            // One issue of each kind per subject, so raising it twice is harmless.
            $table->unique(['type', 'subject_type', 'subject_id']);
            $table->index(['group_id', 'status']);
        });

        // What the maker proposed (for an allocation: which member and schedule), so the checker approves exactly that.
        Schema::table('approvals', function (Blueprint $table): void {
            $table->json('details')->nullable()->after('reason');
        });

        if (in_array(DB::getDriverName(), ['mysql', 'pgsql'], true)) {
            DB::statement('ALTER TABLE mpesa_c2b_receipts ADD CONSTRAINT mpesa_c2b_receipts_amount_positive CHECK (amount_minor > 0)');
        }
    }

    public function down(): void
    {
        Schema::table('approvals', function (Blueprint $table): void {
            $table->dropColumn('details');
        });
        Schema::dropIfExists('reconciliation_issues');
        Schema::dropIfExists('mpesa_c2b_receipts');
        Schema::table('mpesa_settings', function (Blueprint $table): void {
            $table->dropUnique(['shortcode']);
        });
    }
};
