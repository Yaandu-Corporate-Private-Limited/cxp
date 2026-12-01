<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['tickets', 'case_recognition_recommendations'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->foreignId('source_review_id')->nullable()->constrained('feedback_analysis_reviews')->nullOnDelete();
                $table->unsignedTinyInteger('source_aspect_index')->nullable();
                $table->index('source_review_id');
            });
        }
    }

    public function down(): void
    {
        foreach (['tickets', 'case_recognition_recommendations'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->dropConstrainedForeignId('source_review_id');
                $table->dropColumn('source_aspect_index');
            });
        }
    }
};
