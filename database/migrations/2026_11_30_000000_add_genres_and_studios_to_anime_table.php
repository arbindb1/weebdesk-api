<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Genre and studio names (string lists) for AniGrid constraints. */
    public function up(): void
    {
        Schema::table('anime', function (Blueprint $table) {
            $table->json('genres')->nullable();
            $table->json('studios')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('anime', function (Blueprint $table) {
            $table->dropColumn(['genres', 'studios']);
        });
    }
};
