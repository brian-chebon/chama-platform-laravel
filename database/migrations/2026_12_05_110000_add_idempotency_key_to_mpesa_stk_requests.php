<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The app sends an Idempotency-Key with each "pay by M-Pesa" (app SPEC §3.3). A retry with the same key, after a
 * dropped connection, gets the first prompt back instead of ringing the phone again (SPEC §10, §13).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mpesa_stk_requests', function (Blueprint $table): void {
            $table->string('idempotency_key', 64)->nullable()->after('requested_by');
            // Per member: keys are made on the person's phone, so two people's keys never need to agree.
            $table->unique(['member_id', 'idempotency_key']);
        });
    }

    public function down(): void
    {
        Schema::table('mpesa_stk_requests', function (Blueprint $table): void {
            $table->dropUnique(['member_id', 'idempotency_key']);
            $table->dropColumn('idempotency_key');
        });
    }
};
