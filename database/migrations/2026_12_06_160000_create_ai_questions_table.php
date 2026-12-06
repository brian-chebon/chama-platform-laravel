<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Questions members ask of the group's records, and the answers with their quotes (SPEC §20a). Only the person who
// asked reads them.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_questions', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('group_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('membership_id')->nullable()->constrained('memberships')->nullOnDelete();
            $table->text('question');
            $table->string('status', 16);
            $table->text('answer')->nullable();
            // Each quote with the record it came from, copied in, so the answer still reads after a new version.
            $table->json('citations')->nullable();
            // How many records were sent, and how many didn't fit (ADR 0015: retrieval comes when this is often > 0).
            $table->unsignedSmallInteger('sources')->default(0);
            $table->unsignedSmallInteger('sources_left_out')->default(0);
            $table->unsignedSmallInteger('prompt_version')->nullable();
            $table->string('model', 64)->nullable();
            $table->string('problem')->nullable();
            $table->timestamps();

            $table->index(['group_id', 'membership_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_questions');
    }
};
