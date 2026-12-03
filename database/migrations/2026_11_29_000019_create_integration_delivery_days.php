<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integration_delivery_days', function (Blueprint $table): void {
            $table->foreignId('integration_connection_id')->constrained()->cascadeOnDelete();
            $table->date('day')->index();
            $table->unsignedBigInteger('received')->default(0);
            $table->unsignedBigInteger('replayed')->default(0);
            $table->unsignedBigInteger('rejected')->default(0);
            $table->unsignedBigInteger('conflicts')->default(0);
            $table->primary(['integration_connection_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_delivery_days');
    }
};
