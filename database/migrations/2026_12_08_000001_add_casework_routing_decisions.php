<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['cases', 'tickets'] as $table) {
            Schema::table($table, function (Blueprint $definition): void {
                $definition->string('routing_decision', 16)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['cases', 'tickets'] as $table) {
            Schema::table($table, fn (Blueprint $definition) => $definition->dropColumn('routing_decision'));
        }
    }
};
