<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recognitions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recommendation_id')->unique()->constrained('case_recognition_recommendations')->restrictOnDelete();
            $table->foreignId('recipient_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->string('state', 16);
            $table->text('rationale');
            $table->timestampTz('created_at');
            $table->index(['recipient_id', 'state']);
        });
        Schema::create('recognition_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recognition_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 16);
            $table->text('note')->nullable();
            $table->timestampTz('created_at');
            $table->index(['recognition_id', 'id']);
        });
        Schema::table('workflow_notices', fn (Blueprint $table) => $table->unsignedBigInteger('ticket_id')->nullable()->change());
    }

    public function down(): void
    {
        DB::table('workflow_notices')->whereNull('ticket_id')->where('template', 'recognition_approved')->delete();
        Schema::table('workflow_notices', fn (Blueprint $table) => $table->unsignedBigInteger('ticket_id')->nullable(false)->change());
        Schema::dropIfExists('recognition_events');
        Schema::dropIfExists('recognitions');
    }
};
