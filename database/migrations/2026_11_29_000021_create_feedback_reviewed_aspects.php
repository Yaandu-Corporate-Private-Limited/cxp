<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feedback_reviewed_aspects', function (Blueprint $table): void {
            $table->foreignId('analysis_id')->constrained('feedback_analyses')->cascadeOnDelete();
            $table->string('topic', 40);
            $table->string('sentiment', 12);
            $table->primary(['analysis_id', 'topic', 'sentiment']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feedback_reviewed_aspects');
    }
};
