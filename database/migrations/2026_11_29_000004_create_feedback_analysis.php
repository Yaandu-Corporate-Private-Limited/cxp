<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feedback_analyses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('feedback_id')->unique()->constrained('feedback')->cascadeOnDelete();
            $table->string('state', 16)->default('pending');
            $table->boolean('critical_hint')->default(false);
            $table->boolean('requires_review')->default(true);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->uuid('lease')->nullable();
            $table->timestampTz('claimed_at')->nullable();
            $table->string('provider', 24)->nullable();
            $table->string('provider_version', 100)->nullable();
            $table->string('schema_version', 8)->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->text('recommendation')->nullable();
            $table->text('review')->nullable();
            $table->unsignedSmallInteger('revision')->default(0);
            $table->timestampsTz();
            $table->index(['state', 'critical_hint', 'feedback_id']);
        });

        Schema::create('feedback_analysis_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('analysis_id')->constrained('feedback_analyses')->cascadeOnDelete();
            $table->foreignId('reviewer_id')->constrained('users')->restrictOnDelete();
            $table->unsignedSmallInteger('revision');
            $table->text('review');
            $table->string('decision', 16);
            $table->timestampTz('created_at');
            $table->unique(['analysis_id', 'revision']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feedback_analysis_reviews');
        Schema::dropIfExists('feedback_analyses');
    }
};
