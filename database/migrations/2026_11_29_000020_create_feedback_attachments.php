<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feedback_attachments', function (Blueprint $table): void {
            $table->foreignId('feedback_id')->primary()->constrained('feedback')->cascadeOnDelete();
            $table->text('name');
            $table->unsignedInteger('bytes');
            $table->text('contents');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feedback_attachments');
    }
};
