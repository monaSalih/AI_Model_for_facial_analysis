<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('interview_reports', function (Blueprint $table) {
            $table->id();
            // $table->foreignId('interview_id')->unique()->constrained('interviews')->cascadeOnDelete();
            $table->foreignId('recording_id')
                  ->constrained('interview_recordings')
                  ->cascadeOnDelete();
            $table->decimal('overall_score', 5, 2)->nullable();
            $table->decimal('content_score', 5, 2)->nullable();
            $table->decimal('voice_score', 5, 2)->nullable();
            $table->decimal('facial_score', 5, 2)->nullable();
            $table->text('summary')->nullable();
            $table->json('strengths')->nullable();
            $table->json('improvement_areas')->nullable();
            $table->json('practice_actions')->nullable();
            $table->json('ai_meta')->nullable();
            $table->timestamps();

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('interview_reports');
    }
};
