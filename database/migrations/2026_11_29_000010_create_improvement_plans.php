<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('improvement_plans', function (Blueprint $table): void {
            $table->id();
            $table->string('reference', 26)->unique();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('department_id')->constrained()->restrictOnDelete();
            $table->foreignId('category_id')->constrained('service_categories')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('started_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('state', 16)->default('open');
            $table->text('title');
            $table->text('root_cause');
            $table->unsignedSmallInteger('window_days');
            $table->date('effective_date')->nullable();
            $table->timestampTz('created_at');
            $table->index(['branch_id', 'department_id', 'state']);
        });
        Schema::create('improvement_tickets', function (Blueprint $table): void {
            $table->foreignId('improvement_plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ticket_id')->constrained()->restrictOnDelete();
            $table->primary(['improvement_plan_id', 'ticket_id']);
        });
        Schema::create('improvement_actions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('improvement_plan_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 12);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->text('description');
            $table->text('completion_note')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('completed_at')->nullable();
        });
        Schema::create('improvement_reviews', function (Blueprint $table): void {
            $table->foreignId('improvement_plan_id')->primary()->constrained()->cascadeOnDelete();
            $table->foreignId('reviewed_by')->constrained('users')->restrictOnDelete();
            $table->json('measurement');
            $table->text('note');
            $table->timestampTz('reviewed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('improvement_reviews');
        Schema::dropIfExists('improvement_actions');
        Schema::dropIfExists('improvement_tickets');
        Schema::dropIfExists('improvement_plans');
    }
};
