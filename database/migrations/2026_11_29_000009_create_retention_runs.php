<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('retention_runs', function (Blueprint $table): void {
            $table->id();
            $table->string('scope', 24);
            $table->unsignedInteger('deleted')->default(0);
            $table->unsignedInteger('deferred')->default(0);
            $table->timestampTz('cutoff');
            $table->timestampTz('completed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('retention_runs');
    }
};
