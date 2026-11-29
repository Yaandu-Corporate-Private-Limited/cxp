<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workflow_versions', function (Blueprint $table): void {
            $table->id();
            $table->string('scope_key', 64);
            $table->foreignId('department_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('priority', 12)->nullable();
            $table->unsignedInteger('version');
            $table->string('name', 120);
            $table->json('definition');
            $table->foreignId('published_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('published_at');
            $table->unique(['scope_key', 'version']);
        });
        Schema::create('ticket_workflows', function (Blueprint $table): void {
            $table->foreignId('ticket_id')->primary()->constrained()->restrictOnDelete();
            $table->foreignId('workflow_version_id')->constrained()->restrictOnDelete();
            $table->json('calendar');
            $table->unsignedInteger('cycle')->default(1);
        });
        Schema::create('ticket_sla_timers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('cycle');
            $table->string('milestone', 32);
            $table->string('state', 16);
            $table->timestampTz('due_at')->nullable();
            $table->timestampTz('remind_at')->nullable();
            $table->timestampTz('reminded_at')->nullable();
            $table->timestampTz('next_escalation_at')->nullable();
            $table->unsignedTinyInteger('escalation_level')->default(0);
            $table->unsignedInteger('remaining_seconds')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->unique(['ticket_id', 'cycle', 'milestone']);
            $table->index(['state', 'next_escalation_at']);
            $table->index(['state', 'remind_at']);
        });
        Schema::create('ticket_sla_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('timer_id')->constrained('ticket_sla_timers')->restrictOnDelete();
            $table->string('kind', 20);
            $table->unsignedTinyInteger('level')->default(0);
            $table->timestampTz('created_at');
            $table->foreignId('acknowledged_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('acknowledged_at')->nullable();
            $table->unique(['timer_id', 'kind', 'level']);
        });
        Schema::create('ticket_sla_exceptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('timer_id')->constrained('ticket_sla_timers')->restrictOnDelete();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('action', 12);
            $table->string('state', 12)->default('pending');
            $table->text('reason');
            $table->text('decision_reason')->nullable();
            $table->timestampTz('created_at');
            $table->timestampTz('decided_at')->nullable();
        });
        Schema::create('ticket_verification_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->restrictOnDelete();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('state', 12)->default('pending');
            $table->timestampTz('created_at');
            $table->timestampTz('decided_at')->nullable();
        });
        Schema::create('workflow_notices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('ticket_id')->constrained()->restrictOnDelete();
            $table->string('event_key', 80);
            $table->string('template', 32);
            $table->string('message', 140);
            $table->timestampTz('created_at');
            $table->timestampTz('read_at')->nullable();
            $table->timestampTz('email_claimed_at')->nullable();
            $table->timestampTz('email_delivered_at')->nullable();
            $table->timestampTz('broadcast_claimed_at')->nullable();
            $table->unique(['user_id', 'event_key']);
            $table->index(['user_id', 'read_at']);
        });

        $edges = [
            'open:acknowledged' => 'work', 'open:in_progress' => 'work', 'acknowledged:in_progress' => 'work',
            'in_progress:action_in_progress' => 'work', 'in_progress:pending_verification' => 'work',
            'action_in_progress:pending_verification' => 'work', 'pending_verification:in_progress' => 'verify',
            'pending_verification:resolved' => 'verify', 'resolved:in_progress' => 'verify',
        ];
        $budgets = [120, 240, 480, 480, 960, 1440, 480];
        $milestones = ['acknowledgement', 'first_response', 'investigation', 'containment', 'corrective_action', 'internal_resolution', 'customer_follow_up'];
        foreach (['*' => 1, 'low' => 2, 'high' => 0.5, 'urgent' => 0.25] as $priority => $factor) {
            DB::table('workflow_versions')->insert([
                'scope_key' => '*:'.$priority, 'priority' => $priority === '*' ? null : $priority,
                'version' => 1, 'name' => 'Baseline '.($priority === '*' ? 'workflow' : $priority),
                'definition' => json_encode([
                    'transitions' => array_map(fn (string $permission) => ['permission' => $permission, 'reason_required' => false], $edges),
                    'sla_minutes' => array_combine($milestones, array_map(fn (int $minutes) => (int) ($minutes * $factor), $budgets)),
                    'reminder_minutes' => 30, 'escalation_minutes' => 60,
                ], JSON_THROW_ON_ERROR),
                'published_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('workflow_notices');
        Schema::dropIfExists('ticket_verification_requests');
        Schema::dropIfExists('ticket_sla_exceptions');
        Schema::dropIfExists('ticket_sla_events');
        Schema::dropIfExists('ticket_sla_timers');
        Schema::dropIfExists('ticket_workflows');
        Schema::dropIfExists('workflow_versions');
    }
};
