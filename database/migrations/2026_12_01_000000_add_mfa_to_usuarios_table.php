<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usuarios', function (Blueprint $table): void {
            $table->text('mfa_secret')->nullable();
            $table->timestamp('mfa_confirmed_at')->nullable();
            $table->timestamp('mfa_enrollment_expires_at')->nullable();
            $table->unsignedBigInteger('mfa_last_step')->nullable();
            $table->string('mfa_challenge_hash', 64)->nullable()->unique();
            $table->timestamp('mfa_challenge_expires_at')->nullable();
            $table->unsignedTinyInteger('mfa_failures')->default(0);
            $table->timestamp('mfa_retry_until')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('usuarios', function (Blueprint $table): void {
            $table->dropUnique(['mfa_challenge_hash']);
            $table->dropColumn([
                'mfa_secret',
                'mfa_confirmed_at',
                'mfa_enrollment_expires_at',
                'mfa_last_step',
                'mfa_challenge_hash',
                'mfa_challenge_expires_at',
                'mfa_failures',
                'mfa_retry_until',
            ]);
        });
    }
};
