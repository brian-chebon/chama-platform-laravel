<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The monthly note per member (SPEC §20c, ADR 0016): the notes themselves, and the Message Batches they were sent in.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Across groups: one batch carries every group's notes for the month.
        Schema::create('ai_batches', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('feature', 32);
            // The provider's id (msgbatch_… for Anthropic), to poll it by.
            $table->string('provider_id', 128)->unique();
            $table->string('status', 16);
            $table->unsignedInteger('requests');
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        Schema::create('member_notes', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('group_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('membership_id')->constrained('memberships')->cascadeOnDelete();
            // The group's calendar month the note is about, as YYYY-MM.
            $table->char('month', 7);
            $table->string('locale', 8);
            $table->string('status', 16);
            // The figures from the books the note was written from, shown under it.
            $table->json('facts');
            $table->text('note')->nullable();
            $table->foreignUlid('ai_batch_id')->nullable()->constrained('ai_batches')->nullOnDelete();
            $table->unsignedSmallInteger('prompt_version')->nullable();
            $table->string('model', 64)->nullable();
            $table->string('problem')->nullable();
            $table->timestamps();

            $table->unique(['membership_id', 'month']);
            $table->index(['group_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_notes');
        Schema::dropIfExists('ai_batches');
    }
};
