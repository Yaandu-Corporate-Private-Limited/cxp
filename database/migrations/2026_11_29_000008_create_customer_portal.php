<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('feedback', fn (Blueprint $table) => $table->string('tracking_digest', 64)->nullable());
        Schema::create('customer_challenges', function (Blueprint $table): void {
            $table->foreignId('case_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('digest', 64);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestampTz('expires_at');
            $table->timestampTz('created_at');
        });
        Schema::create('customer_sessions', function (Blueprint $table): void {
            $table->string('digest', 64)->primary();
            $table->foreignId('case_id')->constrained()->cascadeOnDelete();
            $table->timestampTz('expires_at')->index();
        });
        Schema::create('customer_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('case_id')->constrained()->cascadeOnDelete();
            $table->uuid('request_key');
            $table->text('body');
            $table->timestampTz('created_at');
            $table->unique(['case_id', 'request_key']);
        });
        Schema::create('customer_validations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('case_id')->constrained()->cascadeOnDelete();
            $table->foreignId('case_response_id')->unique()->constrained()->restrictOnDelete();
            $table->string('state', 20)->default('pending');
            $table->unsignedTinyInteger('follow_ups')->default(0);
            $table->unsignedInteger('follow_up_hours');
            $table->unsignedTinyInteger('follow_up_limit');
            $table->unsignedInteger('survey_version');
            $table->unsignedTinyInteger('rating')->nullable();
            $table->text('reason')->nullable();
            $table->foreignId('previous_owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reassigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('next_action_at')->nullable();
            $table->timestampTz('decided_at')->nullable();
            $table->index(['state', 'next_action_at']);
        });
        Schema::create('customer_follow_ups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_validation_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('sequence');
            $table->timestampTz('created_at');
            $table->unique(['customer_validation_id', 'sequence']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_follow_ups');
        Schema::dropIfExists('customer_validations');
        Schema::dropIfExists('customer_messages');
        Schema::dropIfExists('customer_sessions');
        Schema::dropIfExists('customer_challenges');
        Schema::table('feedback', fn (Blueprint $table) => $table->dropColumn('tracking_digest'));
    }
};
