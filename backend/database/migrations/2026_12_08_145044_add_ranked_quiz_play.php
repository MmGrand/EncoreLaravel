<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('quizzes', function (Blueprint $table) {
            $table->timestamp('questions_locked_at')->nullable();
        });

        Schema::table('quiz_attempts', function (Blueprint $table) {
            $table->unsignedBigInteger('duration_ms')->nullable();
            $table->index(['quiz_id', 'score', 'duration_ms', 'created_at', 'id']);
        });

        Schema::create('quiz_play_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('question_started_at', 6)->nullable();
            $table->json('answers');
            $table->timestamp('finished_at')->nullable();
            $table->unique(['quiz_id', 'user_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('quiz_play_sessions');
        Schema::table('quiz_attempts', function (Blueprint $table) {
            $table->dropIndex(['quiz_id', 'score', 'duration_ms', 'created_at', 'id']);
            $table->dropColumn('duration_ms');
        });
        Schema::table('quizzes', function (Blueprint $table) {
            $table->dropColumn('questions_locked_at');
        });
    }
};
