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
            $table->string('answer_mode', 6)->default('choice');
        });

        Schema::table('questions', function (Blueprint $table) {
            $table->jsonb('text_answer')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->dropColumn('text_answer');
        });

        Schema::table('quizzes', function (Blueprint $table) {
            $table->dropColumn('answer_mode');
        });
    }
};
