<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_sso_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('issuer', 255);
            $table->string('subject', 255);
            $table->timestampTz('created_at');
            $table->unique(['issuer', 'subject']);
            $table->unique(['issuer', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_sso_links');
    }
};
