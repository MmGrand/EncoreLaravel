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
        Schema::table('quizzes', function (Blueprint $table) {
            $table->string('publication_mode')->nullable();
        });

        DB::table('quizzes')
            ->where('is_published', true)
            ->orWhereNotNull('questions_locked_at')
            ->orWhereExists(DB::table('quiz_play_sessions')->selectRaw('1')->whereColumn('quiz_id', 'quizzes.id'))
            ->update(['publication_mode' => 'ranked']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('quizzes', function (Blueprint $table) {
            $table->dropColumn('publication_mode');
        });
    }
};
