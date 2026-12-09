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
        Schema::table('users', function (Blueprint $table) {
            $table->string('bio', 280)->nullable();
            $table->string('favorite_artist', 100)->nullable();
            $table->json('favorite_genres')->nullable();
            $table->string('profile_theme', 20)->default('violet');
            $table->boolean('is_profile_public')->default(false);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['bio', 'favorite_artist', 'favorite_genres', 'profile_theme', 'is_profile_public']);
        });
    }
};
