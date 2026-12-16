<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('custom_staff_roles', function (Blueprint $table): void {
            $table->timestampTz('retired_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('custom_staff_roles', function (Blueprint $table): void {
            $table->dropColumn('retired_at');
        });
    }
};
