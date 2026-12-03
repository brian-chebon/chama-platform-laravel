<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * M-Pesa collection (SPEC §3, §10).
     *
     * - mpesa_settings: one group's own paybill or till. The secrets use encrypted casts, so the columns are text.
     * - mpesa_stk_requests: one prompt sent to a member's phone, from request to paid or failed. CheckoutRequestID and
     *   the M-Pesa receipt are unique across all groups, so a repeated callback can never count money twice.
     * - mpesa_callbacks: the raw bodies Safaricom sends, kept (encrypted) before any work is done. They belong to no
     *   group until the work finds the request they are about.
     */
    public function up(): void
    {
        Schema::create('mpesa_settings', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('group_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('kind', 16);
            $table->string('shortcode', 16);
            $table->string('till_number', 16)->nullable();
            $table->text('passkey');
            $table->text('consumer_key');
            $table->text('consumer_secret');
            $table->timestamps();
        });

        Schema::create('mpesa_stk_requests', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('group_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('member_id')->constrained('memberships')->restrictOnDelete();
            $table->foreignUlid('schedule_id')->constrained('contribution_schedules')->restrictOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->string('phone_masked', 32);
            $table->string('account_reference', 12);
            $table->string('status', 16);
            $table->string('merchant_request_id', 64)->nullable();
            $table->string('checkout_request_id', 64)->nullable()->unique();
            $table->string('result_code', 16)->nullable();
            $table->string('result_desc')->nullable();
            $table->string('mpesa_receipt', 32)->nullable()->unique();
            $table->unsignedBigInteger('paid_amount_minor')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->foreignUlid('contribution_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignUlid('journal_entry_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('queries')->default(0);
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();

            $table->index(['group_id', 'status', 'created_at']);
            $table->index(['group_id', 'member_id', 'created_at']);
        });

        if (in_array(DB::getDriverName(), ['mysql', 'pgsql'], true)) {
            DB::statement('ALTER TABLE mpesa_stk_requests ADD CONSTRAINT mpesa_stk_requests_amount_positive CHECK (amount_minor > 0)');
        }

        Schema::create('mpesa_callbacks', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('kind', 32);
            $table->string('checkout_request_id', 64)->nullable()->index();
            $table->text('payload');
            $table->string('ip_address', 45)->nullable();
            $table->string('outcome', 32)->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mpesa_callbacks');
        Schema::dropIfExists('mpesa_stk_requests');
        Schema::dropIfExists('mpesa_settings');
    }
};
