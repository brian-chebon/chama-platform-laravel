<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Statements exported as Excel or PDF in the background (SPEC §19). The files live on the private disk for a week.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_exports', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('group_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('membership_id')->nullable()->constrained('memberships')->nullOnDelete();
            $table->string('report', 32);
            $table->string('format', 8);
            $table->date('as_of')->nullable();
            $table->date('from')->nullable();
            $table->date('to')->nullable();
            $table->string('status', 16);
            $table->string('path')->nullable();
            $table->string('filename')->nullable();
            $table->unsignedInteger('size_bytes')->nullable();
            $table->string('problem')->nullable();
            $table->timestamps();

            $table->index(['group_id', 'membership_id', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_exports');
    }
};
