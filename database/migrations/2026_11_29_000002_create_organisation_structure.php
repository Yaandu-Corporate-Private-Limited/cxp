<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->string('name', 120);
            $table->string('code', 32)->unique();
            $table->string('timezone', 64);
            $table->string('address', 500)->nullable();
            $table->json('hours')->nullable();
            $table->json('holidays')->nullable();
            $table->boolean('active')->default(true);
        });
        Schema::create('departments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->string('name', 120);
            $table->string('code', 32);
            $table->json('hours')->nullable();
            $table->boolean('active')->default(true);
            $table->unique(['branch_id', 'code']);
            $table->unique(['id', 'branch_id']);
            $table->foreign(['parent_id', 'branch_id'])->references(['id', 'branch_id'])->on('departments')->restrictOnDelete();
        });
        Schema::create('service_categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('department_id');
            $table->string('service', 120);
            $table->string('category', 120);
            $table->unique(['branch_id', 'service', 'category']);
            $table->foreign(['department_id', 'branch_id'])->references(['id', 'branch_id'])->on('departments')->restrictOnDelete();
        });

        Schema::table('organisation_settings', function (Blueprint $table): void {
            $table->string('display_name', 120)->nullable();
            $table->string('accent_colour', 7)->nullable();
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('active')->default(true);
            $table->string('preferred_locale', 8)->default('en');
            $table->boolean('email_notifications')->default(true);
        });
        Schema::create('staff_grants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('role', 48);
            $table->foreignId('branch_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('department_id')->nullable();
            $table->foreignId('delegated_from_id')->nullable()->constrained('staff_grants')->restrictOnDelete();
            $table->timestampTz('expires_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->foreign(['department_id', 'branch_id'])->references(['id', 'branch_id'])->on('departments')->restrictOnDelete();
            $table->index(['user_id', 'role', 'revoked_at']);
        });
        Schema::create('staff_invitations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->timestampTz('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_invitations');
        Schema::dropIfExists('staff_grants');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['active', 'preferred_locale', 'email_notifications']));
        Schema::table('organisation_settings', fn (Blueprint $table) => $table->dropColumn(['display_name', 'accent_colour']));
        Schema::dropIfExists('service_categories');
        Schema::dropIfExists('departments');
        Schema::dropIfExists('branches');
    }
};
