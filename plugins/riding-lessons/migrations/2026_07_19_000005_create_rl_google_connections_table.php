<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rl_google_connections', function (Blueprint $table) {
            $table->id();
            $table->uuid('organization_id')->unique();
            $table->unsignedBigInteger('user_id');
            // Encrypted casts need room: ciphertext is much longer than the token.
            $table->text('access_token');
            $table->text('refresh_token');
            $table->timestamp('token_expires_at');
            $table->string('google_email')->nullable();
            $table->string('calendar_id')->nullable();
            $table->string('sync_token')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();

            $table->foreign('organization_id')->references('id')->on('organizations')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rl_google_connections');
    }
};
