<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('is_administrator')->default(false);
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestampTz('two_factor_confirmed_at')->nullable();
        });

        Schema::create('organisation_settings', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->string('name', 120);
            $table->string('industry', 80);
            $table->string('timezone', 64);
            $table->string('locale', 8);
            $table->timestampsTz();
        });

        DB::table('organisation_settings')->insert([
            'id' => 1, 'name' => 'Yaandu CX', 'industry' => 'General',
            'timezone' => 'UTC', 'locale' => 'en',
        ]);

        Schema::create('audit_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 80);
            $table->string('resource_id', 64);
            $table->json('changed_fields');
            $table->timestampTz('occurred_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_events');
        Schema::dropIfExists('organisation_settings');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn([
            'is_administrator', 'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at',
        ]));
    }
};
