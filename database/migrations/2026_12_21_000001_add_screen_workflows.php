<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('improvement_plans', function (Blueprint $table): void {
            $table->text('why_answers')->nullable();
        });
        Schema::create('validation_evidence', function (Blueprint $table): void {
            $table->foreignId('validation_id')->primary()->constrained('customer_validations')->cascadeOnDelete();
            $table->foreignId('feedback_id')->constrained('feedback')->cascadeOnDelete();
            $table->text('contents');
            $table->string('extension', 8);
            $table->timestampTz('created_at');
        });
        Schema::create('operation_reviews', function (Blueprint $table): void {
            $table->id();
            $table->enum('kind', ['classifier', 'retention', 'deletion']);
            $table->enum('state', ['pending', 'approved', 'rejected']);
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('feedback_id')->nullable()->constrained('feedback')->nullOnDelete();
            $table->unsignedSmallInteger('value')->nullable();
            $table->text('reason');
            $table->timestampTz('created_at');
            $table->timestampTz('decided_at')->nullable();
            $table->index(['kind', 'state', 'id']);
        });
        if (DB::getDriverName() === 'sqlite') {
            foreach (['INSERT', 'UPDATE'] as $operation) {
                $trigger = 'independent_decision_'.strtolower($operation);
                DB::unprepared("CREATE TRIGGER {$trigger} BEFORE {$operation} ON operation_reviews
                    WHEN NEW.kind <> 'classifier' AND NEW.requested_by = NEW.decided_by
                    BEGIN SELECT RAISE(ABORT, 'An independent decision is required'); END");
            }

            return;
        }

        DB::statement('ALTER TABLE operation_reviews ADD CONSTRAINT independent_decision CHECK (kind = \'classifier\' OR requested_by <> decided_by)');
    }

    public function down(): void
    {
        Schema::dropIfExists('operation_reviews');
        Schema::dropIfExists('validation_evidence');
        Schema::table('improvement_plans', fn (Blueprint $table) => $table->dropColumn('why_answers'));
    }
};
