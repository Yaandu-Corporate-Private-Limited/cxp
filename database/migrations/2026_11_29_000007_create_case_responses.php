<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('case_responses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('case_id')->constrained()->restrictOnDelete();
            $table->string('audience', 12);
            $table->unsignedInteger('version');
            $table->text('body');
            $table->string('state', 16);
            $table->foreignId('authored_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at');
            $table->timestampTz('published_at')->nullable();
            $table->unique(['case_id', 'audience', 'version']);
        });
        Schema::create('case_response_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('response_id')->constrained('case_responses')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 16);
            $table->text('reason')->nullable();
            $table->timestampTz('created_at');
            $table->index(['response_id', 'id']);
        });
        Schema::create('verification_evidence', function (Blueprint $table): void {
            $table->foreignId('verification_request_id')->constrained('ticket_verification_requests')->restrictOnDelete();
            $table->foreignId('attachment_id')->constrained('ticket_attachments')->restrictOnDelete();
            $table->primary(['verification_request_id', 'attachment_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('verification_evidence');
        Schema::dropIfExists('case_response_events');
        Schema::dropIfExists('case_responses');
    }
};
