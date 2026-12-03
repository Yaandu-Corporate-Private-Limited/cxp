<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->string('metric', 40);
            $table->string('frequency', 8);
            $table->string('channel', 8);
            $table->string('state', 12)->default('pending');
            $table->string('email_digest', 64)->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at');
            $table->timestampTz('approved_at')->nullable();
            $table->timestampTz('next_at')->nullable();
            $table->index(['state', 'next_at']);
        });
        Schema::create('scheduled_report_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('report_schedule_id')->constrained()->cascadeOnDelete();
            $table->timestampTz('scheduled_at');
            $table->date('period_from');
            $table->date('period_to');
            $table->unsignedBigInteger('record_count');
            $table->string('email_state', 12)->default('none');
            $table->timestampTz('created_at')->index();
            $table->unique(['report_schedule_id', 'scheduled_at']);
            $table->index(['email_state', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduled_report_runs');
        Schema::dropIfExists('report_schedules');
    }
};
