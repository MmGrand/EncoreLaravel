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
        Schema::create('daily_quiz_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_id')->unique()->constrained()->cascadeOnDelete();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamps();
        });

        Schema::create('daily_quiz_releases', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->string('slot');
            $table->foreignId('quiz_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('submission_id')->nullable()->unique()
                ->constrained('daily_quiz_submissions')->nullOnDelete();
            $table->timestamps();
            $table->unique(['date', 'slot']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('daily_quiz_releases');
        Schema::dropIfExists('daily_quiz_submissions');
    }
};
