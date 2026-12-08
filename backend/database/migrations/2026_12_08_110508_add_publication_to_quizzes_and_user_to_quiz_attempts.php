<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quizzes', function (Blueprint $table) {
            $table->boolean('is_published')->default(false);
        });

        Schema::table('quiz_attempts', function (Blueprint $table) {
            $table->dropUnique(['quiz_id', 'idempotency_key']);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unique(['quiz_id', 'user_id', 'idempotency_key']);
            $table->index(['user_id', 'created_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::table('quiz_attempts', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'created_at', 'id']);
            $table->dropUnique(['quiz_id', 'user_id', 'idempotency_key']);
            $table->dropConstrainedForeignId('user_id');
            $table->unique(['quiz_id', 'idempotency_key']);
        });

        Schema::table('quizzes', function (Blueprint $table) {
            $table->dropColumn('is_published');
        });
    }
};
