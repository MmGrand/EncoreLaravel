<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quizzes', function (Blueprint $table) {
            $table->boolean('legacy_publication')->default(false);
            $table->date('reserved_date')->nullable()->unique();
            $table->timestampTz('reserved_until')->nullable();
        });
        DB::table('quizzes')->whereNotNull('publication_mode')->update(['legacy_publication' => true]);
    }

    public function down(): void
    {
        Schema::table('quizzes', function (Blueprint $table) {
            $table->dropColumn(['legacy_publication', 'reserved_date', 'reserved_until']);
        });
    }
};
