<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_template_versions', function (Blueprint $table): void {
            $table->string('template', 40);
            $table->unsignedInteger('revision');
            $table->string('message', 140)->nullable();
            $table->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('updated_at');
            $table->primary(['template', 'revision']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_template_versions');
    }
};
