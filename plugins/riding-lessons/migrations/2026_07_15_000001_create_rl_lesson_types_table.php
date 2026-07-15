<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rl_lesson_types', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->uuid('organization_id');
            $table->string('name');
            $table->unsignedSmallInteger('duration_minutes')->default(60);
            $table->decimal('price', 12, 2);
            $table->string('currency', 3)->default('CHF');
            $table->unsignedBigInteger('vat_rate_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->foreign('organization_id')->references('id')->on('organizations')->cascadeOnDelete();
            $table->foreign('vat_rate_id')->references('id')->on('vat_rates')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rl_lesson_types');
    }
};
