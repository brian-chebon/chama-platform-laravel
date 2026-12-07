<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Defaulting and writing off a loan (SPEC §7): when it was marked defaulted, when it was written off, and what was
 * taken from the guarantors' savings and lost. Every group gets the new expense account 5200 Loan losses, which new
 * groups get from the chart (SPEC §4).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loans', function (Blueprint $table): void {
            $table->date('defaulted_on')->nullable()->after('repaid_at');
            $table->date('written_off_on')->nullable()->after('defaulted_on');
            $table->unsignedBigInteger('recovered_minor')->nullable()->after('written_off_on');
            $table->unsignedBigInteger('written_off_minor')->nullable()->after('recovered_minor');
        });

        $now = now();

        foreach (DB::table('groups')->pluck('id') as $groupId) {
            DB::table('accounts')->insertOrIgnore([
                'id' => (string) Str::ulid(),
                'group_id' => $groupId,
                'code' => '5200',
                'name' => 'Loan losses (written off)',
                'type' => 'expense',
                'has_member_subledger' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('accounts')->where('code', '5200')->whereNotExists(
            fn ($q) => $q->select(DB::raw(1))->from('journal_lines')->whereColumn('journal_lines.account_id', 'accounts.id'),
        )->delete();

        Schema::table('loans', function (Blueprint $table): void {
            $table->dropColumn(['defaulted_on', 'written_off_on', 'recovered_minor', 'written_off_minor']);
        });
    }
};
