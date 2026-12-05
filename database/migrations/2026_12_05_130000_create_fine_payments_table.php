<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Paying fines (SPEC §6): the treasurer records cash or M-Pesa against a fine, in parts if need be.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fines', function (Blueprint $table): void {
            // What has been paid so far; the fine is paid when this reaches amount_minor.
            $table->unsignedBigInteger('paid_minor')->default(0)->after('amount_minor');
        });

        Schema::create('fine_payments', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('group_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('fine_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->string('method', 16);
            $table->date('received_on');
            $table->foreignUlid('journal_entry_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('recorded_by')->nullable()->constrained('memberships')->nullOnDelete();
            // The web form's key, so a double submit records the payment once.
            $table->string('idempotency_key', 64)->nullable()->unique();
            $table->timestamps();

            $table->index(['group_id', 'received_on']);
        });

        if (in_array(DB::getDriverName(), ['mysql', 'pgsql'], true)) {
            DB::statement('ALTER TABLE fines ADD CONSTRAINT fines_paid_within_amount CHECK (paid_minor <= amount_minor)');
            DB::statement('ALTER TABLE fine_payments ADD CONSTRAINT fine_payments_amount_positive CHECK (amount_minor > 0)');
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'pgsql'], true)) {
            DB::statement(DB::getDriverName() === 'mysql'
                ? 'ALTER TABLE fines DROP CHECK fines_paid_within_amount'
                : 'ALTER TABLE fines DROP CONSTRAINT fines_paid_within_amount');
        }

        Schema::dropIfExists('fine_payments');
        Schema::table('fines', function (Blueprint $table): void {
            $table->dropColumn('paid_minor');
        });
    }
};
