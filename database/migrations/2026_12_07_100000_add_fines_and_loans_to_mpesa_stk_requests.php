<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * An M-Pesa prompt can pay a fine or a loan as well as a contribution (SPEC §10). Exactly one of schedule_id,
     * fine_id and loan_id is set, checked by the database as well as by RequestStkPush.
     */
    public function up(): void
    {
        Schema::table('mpesa_stk_requests', function (Blueprint $table): void {
            $table->ulid('schedule_id')->nullable()->change();
            $table->foreignUlid('fine_id')->nullable()->after('schedule_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('loan_id')->nullable()->after('fine_id')->constrained()->restrictOnDelete();
        });

        if (in_array(DB::getDriverName(), ['mysql', 'pgsql'], true)) {
            DB::statement('ALTER TABLE mpesa_stk_requests ADD CONSTRAINT mpesa_stk_requests_one_target CHECK ('
                .'(CASE WHEN schedule_id IS NULL THEN 0 ELSE 1 END) + (CASE WHEN fine_id IS NULL THEN 0 ELSE 1 END)'
                .' + (CASE WHEN loan_id IS NULL THEN 0 ELSE 1 END) = 1)');
        }
    }

    public function down(): void
    {
        match (DB::getDriverName()) {
            'mysql' => DB::statement('ALTER TABLE mpesa_stk_requests DROP CHECK mpesa_stk_requests_one_target'),
            'pgsql' => DB::statement('ALTER TABLE mpesa_stk_requests DROP CONSTRAINT mpesa_stk_requests_one_target'),
            default => null,
        };

        Schema::table('mpesa_stk_requests', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('loan_id');
            $table->dropConstrainedForeignId('fine_id');
        });
    }
};
