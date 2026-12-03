<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cases', function (Blueprint $table): void {
            $table->id();
            $table->string('reference', 26)->unique();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('feedback_id')->nullable()->unique()->constrained('feedback')->nullOnDelete();
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->string('title', 140);
            $table->string('status', 20)->default('open');
            $table->string('priority', 12)->default('normal');
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['id', 'branch_id']);
            $table->index(['branch_id', 'status', 'id']);
        });
        Schema::create('tickets', function (Blueprint $table): void {
            $table->id();
            $table->string('reference', 26)->unique();
            $table->unsignedBigInteger('case_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('department_id');
            $table->foreignId('category_id')->nullable()->constrained('service_categories')->nullOnDelete();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('title', 140);
            $table->string('priority', 12)->default('normal');
            $table->string('status', 24)->default('open');
            $table->boolean('mandatory')->default(true);
            $table->text('investigation')->nullable();
            $table->text('resolution_summary')->nullable();
            $table->foreignId('submitted_for_verification_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampsTz();
            $table->foreign(['case_id', 'branch_id'])->references(['id', 'branch_id'])->on('cases')->restrictOnDelete();
            $table->foreign(['department_id', 'branch_id'])->references(['id', 'branch_id'])->on('departments')->restrictOnDelete();
            $table->unique(['id', 'case_id']);
            $table->index(['branch_id', 'department_id', 'status', 'id']);
            $table->index(['case_id', 'mandatory', 'status']);
            $table->index(['assignee_id', 'status']);
        });
        Schema::create('ticket_assignment_rules', function (Blueprint $table): void {
            $table->foreignId('department_id')->primary()->constrained()->restrictOnDelete();
            $table->string('strategy', 20)->default('workload');
            $table->foreignId('default_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('backup_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('last_assignee_id')->nullable()->constrained('users')->nullOnDelete();
        });
        Schema::create('ticket_dependencies', function (Blueprint $table): void {
            $table->unsignedBigInteger('case_id');
            $table->unsignedBigInteger('ticket_id');
            $table->unsignedBigInteger('depends_on_id');
            $table->primary(['ticket_id', 'depends_on_id']);
            $table->foreign(['ticket_id', 'case_id'])->references(['id', 'case_id'])->on('tickets')->restrictOnDelete();
            $table->foreign(['depends_on_id', 'case_id'])->references(['id', 'case_id'])->on('tickets')->restrictOnDelete();
        });
        Schema::create('case_activities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('case_id')->constrained('cases')->restrictOnDelete();
            $table->foreignId('ticket_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 40);
            $table->text('detail')->nullable();
            $table->timestampTz('occurred_at');
            $table->index(['case_id', 'ticket_id', 'id']);
        });
        Schema::create('ticket_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->restrictOnDelete();
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->string('reference', 26)->unique();
            $table->string('storage_path')->unique();
            $table->text('name');
            $table->unsignedInteger('bytes');
            $table->timestampTz('scanned_at');
        });
        Schema::create('case_recognition_recommendations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('case_id')->constrained('cases')->restrictOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('topic', 40);
            $table->timestampTz('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('case_recognition_recommendations');
        Schema::dropIfExists('ticket_attachments');
        Schema::dropIfExists('case_activities');
        Schema::dropIfExists('ticket_dependencies');
        Schema::dropIfExists('ticket_assignment_rules');
        Schema::dropIfExists('tickets');
        Schema::dropIfExists('cases');
    }
};
