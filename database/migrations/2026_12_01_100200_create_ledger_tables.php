<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The double-entry ledger (SPEC §3, §4). Amounts are bigint cents; nothing here is ever updated or deleted except the
 * balances projection, which can be rebuilt from the lines.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('group_id')->constrained()->cascadeOnDelete();
            $table->string('code', 8);
            $table->string('name');
            $table->string('type', 16);
            $table->boolean('has_member_subledger')->default(false);
            $table->timestamps();

            $table->unique(['group_id', 'code']);
        });

        Schema::create('journal_entries', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('group_id')->constrained()->restrictOnDelete();
            $table->timestamp('posted_at');
            $table->date('effective_date');
            $table->string('type', 32);
            $table->string('description');
            $table->string('source_type')->nullable();
            $table->string('source_id', 26)->nullable();
            $table->ulid('reversal_of_id')->nullable()->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('idempotency_key', 191)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->unique(['group_id', 'idempotency_key']);
            $table->index(['group_id', 'effective_date']);
            $table->index(['group_id', 'type', 'effective_date']);
            $table->index(['source_type', 'source_id']);
        });

        // A separate step: PostgreSQL needs the primary key in place before a self-referencing foreign key.
        Schema::table('journal_entries', function (Blueprint $table): void {
            $table->foreign('reversal_of_id')->references('id')->on('journal_entries')->restrictOnDelete();
        });

        Schema::create('journal_lines', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('group_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('journal_entry_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('account_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('member_id')->nullable()->constrained('memberships')->restrictOnDelete();
            $table->unsignedBigInteger('debit_minor')->default(0);
            $table->unsignedBigInteger('credit_minor')->default(0);
            $table->string('memo')->nullable();

            $table->index(['group_id', 'account_id', 'member_id']);
            $table->index(['group_id', 'member_id']);
        });

        // The same rule LedgerService enforces, kept by the database too (MySQL 8.0.16+ and PostgreSQL).
        if (in_array(DB::getDriverName(), ['mysql', 'pgsql'], true)) {
            DB::statement('ALTER TABLE journal_lines ADD CONSTRAINT journal_lines_one_side CHECK (
                (debit_minor > 0 AND credit_minor = 0) OR (credit_minor > 0 AND debit_minor = 0)
            )');
        }

        Schema::create('balances', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('group_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('account_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('member_id')->nullable()->constrained('memberships')->cascadeOnDelete();
            // The member ID, or '' for the account-level row: a NOT NULL key keeps the unique index strict.
            $table->string('member_key', 26)->default('');
            $table->bigInteger('balance_minor')->default(0);
            $table->timestamp('updated_at')->nullable();

            $table->unique(['group_id', 'account_id', 'member_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('balances');
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journal_entries');
        Schema::dropIfExists('accounts');
    }
};
