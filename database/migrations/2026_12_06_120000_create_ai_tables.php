<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Every Claude request, whatever it ended in, since every one is billed (SPEC §20). The monthly cap sums it.
        Schema::create('ai_usage', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('group_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('membership_id')->nullable()->constrained('memberships')->nullOnDelete();
            $table->string('feature', 32);
            // The model that answered: with server-side fallbacks it can differ from the one asked for.
            $table->string('model', 64);
            $table->unsignedInteger('input_tokens');
            $table->unsignedInteger('output_tokens');
            $table->unsignedInteger('cache_write_tokens')->default(0);
            $table->unsignedInteger('cache_read_tokens')->default(0);
            $table->string('stop_reason', 32)->nullable();
            $table->string('request_id', 64)->nullable();
            $table->timestamp('created_at');
            $table->index(['group_id', 'created_at']);
        });

        // One summary per meeting, replaced when an official asks again after editing the notes (SPEC §20b).
        Schema::create('minutes_summaries', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('group_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('meeting_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignUlid('requested_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->string('status', 16);
            // sha256 of the notes it was made from: a summary of older notes is shown as out of date.
            $table->char('source_hash', 64);
            $table->unsignedSmallInteger('prompt_version')->nullable();
            $table->string('model', 64)->nullable();
            $table->json('content')->nullable();
            $table->string('problem')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('minutes_summaries');
        Schema::dropIfExists('ai_usage');
    }
};
