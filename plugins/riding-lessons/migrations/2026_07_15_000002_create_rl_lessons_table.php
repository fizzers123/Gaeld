<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rl_lessons', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->uuid('organization_id');
            $table->unsignedBigInteger('contact_id')->nullable();
            $table->unsignedBigInteger('lesson_type_id')->nullable();
            $table->string('title')->nullable();
            $table->timestamp('starts_at')->index();
            $table->timestamp('ends_at');
            $table->string('location')->nullable();
            $table->decimal('price', 12, 2);
            $table->string('currency', 3)->default('CHF');
            $table->string('status')->default('planned')->index();
            $table->uuid('invoice_id')->nullable();
            $table->string('google_event_id')->nullable()->index();
            $table->string('google_etag')->nullable();
            $table->timestamp('google_synced_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('organization_id')->references('id')->on('organizations')->cascadeOnDelete();
            $table->foreign('contact_id')->references('id')->on('contacts')->nullOnDelete();
            $table->foreign('lesson_type_id')->references('id')->on('rl_lesson_types')->nullOnDelete();
            $table->foreign('invoice_id')->references('id')->on('invoices')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rl_lessons');
    }
};
