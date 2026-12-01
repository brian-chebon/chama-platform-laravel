<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phone sign-in for the app (SPEC §11, §12).
     *
     * - otp_codes: one row per code sent. Only an HMAC of the code is stored.
     * - devices: one row per app sign-in, tied to its Sanctum token. Revoking the token removes the device, and the
     *   FCM token (for push) lives here, so a push never goes to a signed-out phone.
     * - users.phone_verified_at: set the first time the person signs in with a code sent to that phone.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('phone_verified_at')->nullable()->after('phone');
        });

        Schema::create('otp_codes', function (Blueprint $table): void {
            $table->id();
            $table->string('phone', 16);
            $table->char('code_hash', 64);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();

            $table->index(['phone', 'expires_at']);
        });

        Schema::create('devices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('personal_access_token_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('platform', 10)->nullable();
            $table->string('fcm_token', 512)->nullable()->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('devices');
        Schema::dropIfExists('otp_codes');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('phone_verified_at');
        });
    }
};
