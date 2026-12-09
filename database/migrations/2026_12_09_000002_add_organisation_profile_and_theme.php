<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organisation_settings', function (Blueprint $table): void {
            $table->text('address')->nullable();
            $table->string('website', 255)->nullable();
            $table->string('contact_email', 254)->nullable();
            $table->string('contact_phone', 40)->nullable();
            $table->string('font', 24)->nullable();
            $table->longText('logo')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('organisation_settings', fn (Blueprint $table) => $table->dropColumn([
            'address', 'website', 'contact_email', 'contact_phone', 'font', 'logo',
        ]));
    }
};
