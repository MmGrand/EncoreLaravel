<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('quiz_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('score');
            $table->unsignedInteger('total');
            $table->uuid('idempotency_key')->nullable();
            $table->string('answers_hash', 64)->nullable();
            $table->json('result_snapshot')->nullable();
            $table->timestamp('created_at');
            $table->unique(['quiz_id', 'idempotency_key']);
            $table->index(['quiz_id', 'created_at', 'id']);
        });

        DB::statement('ALTER TABLE quiz_attempts ADD CONSTRAINT quiz_attempts_score_valid CHECK (score >= 0 AND total > 0 AND score <= total)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('quiz_attempts');
    }
};
