<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The group's documents (SPEC §9): the constitution, by-laws and others, versioned, with their text extracted for the
// AI (§20). The file itself is on the documents disk; only its path is here.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('group_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('title', 120);
            // 1, 2, 3… per group and title: a new upload with the same title is the next version.
            $table->unsignedInteger('version');
            $table->string('path');
            $table->string('filename', 200);
            $table->string('extension', 10);
            $table->unsignedInteger('size_bytes');
            $table->string('text_status', 20);
            $table->longText('text')->nullable();
            $table->foreignUlid('uploaded_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestamps();

            $table->unique(['group_id', 'title', 'version']);
            $table->index(['group_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
    }
};
