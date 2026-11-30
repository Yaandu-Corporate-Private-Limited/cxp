<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saved_reports', function (Blueprint $table): void {
            $table->id();
            $table->string('reference', 26)->unique();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 100);
            $table->json('definition');
            $table->unsignedInteger('revision')->default(1);
            $table->timestampsTz();
            $table->index(['owner_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_reports');
    }
};
