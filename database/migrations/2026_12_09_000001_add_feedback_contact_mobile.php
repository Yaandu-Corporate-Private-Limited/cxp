<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('feedback', function (Blueprint $table): void {
            $table->text('contact_mobile')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('feedback', fn (Blueprint $table) => $table->dropColumn('contact_mobile'));
    }
};
