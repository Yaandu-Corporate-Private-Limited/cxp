<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feedback_channels', function (Blueprint $table): void {
            $table->id();
            $table->string('public_key', 26)->unique();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('department_id')->nullable();
            $table->string('name', 100);
            $table->string('kind', 16);
            $table->string('website_origin', 255)->nullable();
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('retention_days');
            $table->timestampsTz();
            $table->foreign(['department_id', 'branch_id'])->references(['id', 'branch_id'])->on('departments')->restrictOnDelete();
        });
        Schema::create('feedback', function (Blueprint $table): void {
            $table->id();
            $table->string('reference', 26)->unique();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('department_id')->nullable();
            $table->foreignId('service_category_id')->nullable()->constrained('service_categories')->restrictOnDelete();
            $table->foreignId('channel_id')->nullable()->constrained('feedback_channels')->restrictOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('source', 20);
            $table->string('status', 20)->default('new');
            $table->string('sentiment', 20)->default('unclassified');
            $table->string('priority', 12)->default('normal');
            $table->unsignedTinyInteger('rating')->nullable();
            $table->string('language', 8);
            $table->text('message');
            $table->text('contact_email')->nullable();
            $table->string('consent_version', 24)->nullable();
            $table->string('duplicate_fingerprint', 64);
            $table->string('idempotency_scope', 80);
            $table->string('idempotency_hash', 64);
            $table->string('request_hash', 64);
            $table->timestampTz('expires_at')->index();
            $table->timestampsTz();
            $table->unique(['idempotency_scope', 'idempotency_hash'], 'feedback_intake_key_unique');
            $table->index(['branch_id', 'department_id', 'status', 'id']);
            $table->index(['branch_id', 'duplicate_fingerprint']);
            $table->index(['channel_id', 'created_at']);
            $table->foreign(['department_id', 'branch_id'])->references(['id', 'branch_id'])->on('departments')->restrictOnDelete();
        });
        Schema::create('feedback_search_terms', function (Blueprint $table): void {
            $table->foreignId('feedback_id')->constrained('feedback')->cascadeOnDelete();
            $table->string('term_hash', 64);
            $table->primary(['feedback_id', 'term_hash']);
            $table->index(['term_hash', 'feedback_id']);
        });
        Schema::create('feedback_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('feedback_id')->constrained('feedback')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('action', 32);
            $table->text('note')->nullable();
            $table->timestampTz('occurred_at');
            $table->index(['feedback_id', 'occurred_at']);
        });
        Schema::create('feedback_evidence', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('feedback_id')->constrained('feedback')->restrictOnDelete();
            $table->string('private_object_key')->unique();
            $table->string('scan_status', 20)->default('pending');
            $table->timestampTz('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feedback_evidence');
        Schema::dropIfExists('feedback_events');
        Schema::dropIfExists('feedback_search_terms');
        Schema::dropIfExists('feedback');
        Schema::dropIfExists('feedback_channels');
    }
};
