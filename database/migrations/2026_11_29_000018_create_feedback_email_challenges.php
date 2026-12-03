<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feedback_email_challenges', function (Blueprint $table): void {
            $table->string('reference', 48)->primary();
            $table->string('email_digest', 64);
            $table->string('code_digest', 64);
            $table->string('submission_digest', 64)->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestampTz('expires_at')->index();
        });
        Schema::table('feedback', function (Blueprint $table): void {
            $table->timestampTz('contact_verified_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('feedback', fn (Blueprint $table) => $table->dropColumn('contact_verified_at'));
        Schema::dropIfExists('feedback_email_challenges');
    }
};
