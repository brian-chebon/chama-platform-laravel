<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Meetings, attendance and minutes (SPEC §9), and the fines that attendance charges (SPEC §6).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meetings', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('group_id')->constrained()->restrictOnDelete();
            $table->string('title', 120);
            $table->timestamp('scheduled_at');
            $table->string('location', 120)->nullable();
            $table->text('agenda')->nullable();
            // scheduled, held (attendance closed and fines charged) or cancelled.
            $table->string('status', 16)->default('scheduled');
            $table->foreignUlid('created_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->foreignUlid('closed_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();

            $table->index(['group_id', 'scheduled_at']);
        });

        Schema::create('meeting_attendance', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('group_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('meeting_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('member_id')->constrained('memberships')->restrictOnDelete();
            // present, late, absent or apology.
            $table->string('status', 16);
            $table->timestamp('arrived_at')->nullable();
            $table->string('note')->nullable();
            $table->foreignUlid('marked_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestamps();

            // One mark per member: marking again replaces it (last writer wins, SPEC §14).
            $table->unique(['meeting_id', 'member_id']);
        });

        Schema::create('meeting_minutes', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('group_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('meeting_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->json('resolutions')->nullable();
            // draft, reviewed (by the secretary) or published (members can read it).
            $table->string('status', 16)->default('draft');
            $table->foreignUlid('drafted_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->foreignUlid('reviewed_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignUlid('published_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        // Absence and late-arrival fines are one per rule, member and meeting, as late-contribution fines are per period.
        Schema::table('fines', function (Blueprint $table): void {
            $table->foreignUlid('meeting_id')->nullable()->after('period_id')->constrained()->restrictOnDelete();
            $table->unique(['rule_id', 'member_id', 'meeting_id']);
        });
    }

    public function down(): void
    {
        Schema::table('fines', function (Blueprint $table): void {
            $table->dropUnique(['rule_id', 'member_id', 'meeting_id']);
            $table->dropConstrainedForeignId('meeting_id');
        });
        Schema::dropIfExists('meeting_minutes');
        Schema::dropIfExists('meeting_attendance');
        Schema::dropIfExists('meetings');
    }
};
