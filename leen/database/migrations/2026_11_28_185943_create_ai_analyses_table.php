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
        Schema::create('ai_analyses', function (Blueprint $table) {
          $table->id();
            $table->string('img_path')->unique();
            $table->string('detected_item')->nullable();
            $table->decimal('confidence', 5, 2)->nullable();
            $table->enum('detected_condition', ['working', 'damaged', 'broken', 'unknown'])->default('unknown');
            $table->unsignedInteger('suggested_points')->default(0);
            $table->enum('recommendation', ['approve', 'reject', 'review'])->default('review');
            $table->text('summary')->nullable();
            $table->json('raw_response')->nullable();
            $table->string('model')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ai_analyses');
    }
};
