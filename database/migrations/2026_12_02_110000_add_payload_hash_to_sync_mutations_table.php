<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A hash of the mutation's type and payload, so a key that comes back with a different change is refused instead of
     * being answered `duplicate` and silently dropped (SPEC §14). Rows from before this column have no hash and replay
     * as before.
     */
    public function up(): void
    {
        Schema::table('sync_mutations', function (Blueprint $table): void {
            $table->char('payload_hash', 64)->nullable()->after('type');
        });
    }

    public function down(): void
    {
        Schema::table('sync_mutations', function (Blueprint $table): void {
            $table->dropColumn('payload_hash');
        });
    }
};
