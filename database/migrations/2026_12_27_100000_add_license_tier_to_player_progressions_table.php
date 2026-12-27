<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('player_progressions', function (Blueprint $table) {
            // Null means "follow my rank".
            $table->string('license_tier', 30)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('player_progressions', function (Blueprint $table) {
            $table->dropColumn('license_tier');
        });
    }
};
