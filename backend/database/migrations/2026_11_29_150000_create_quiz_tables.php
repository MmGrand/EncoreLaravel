<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quizzes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->timestamps();
            $table->index('user_id');
        });

        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_id')->constrained()->cascadeOnDelete();
            $table->text('text');
            $table->string('audio_path')->unique();
            $table->unsignedInteger('audio_duration_ms');
            $table->unsignedInteger('position');
            $table->timestamps();
            $table->unique(['quiz_id', 'position']);
        });

        Schema::create('options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->string('text');
            $table->boolean('is_correct')->default(false);
            $table->unsignedInteger('position');
            $table->timestamps();
            $table->unique(['question_id', 'position']);
        });

        Schema::create('audio_deletions', function (Blueprint $table) {
            $table->id();
            $table->string('object_key')->unique();
            $table->timestamp('available_at');
            $table->timestamps();
        });

        DB::statement('ALTER TABLE questions ADD CONSTRAINT questions_values_nonnegative CHECK (position >= 0 AND audio_duration_ms >= 0)');
        DB::statement('ALTER TABLE options ADD CONSTRAINT options_position_nonnegative CHECK (position >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('audio_deletions');
        Schema::dropIfExists('options');
        Schema::dropIfExists('questions');
        Schema::dropIfExists('quizzes');
    }
};
