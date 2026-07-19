<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rl_push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->uuid('organization_id');
            $table->unsignedBigInteger('user_id');
            $table->text('endpoint');
            // Endpoints exceed index size limits — dedupe on a hash instead.
            $table->string('endpoint_hash', 64)->unique();
            $table->string('public_key');
            $table->string('auth_token');
            $table->string('content_encoding', 20)->default('aes128gcm');
            $table->timestamps();

            $table->foreign('organization_id')->references('id')->on('organizations')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->index('organization_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rl_push_subscriptions');
    }
};
