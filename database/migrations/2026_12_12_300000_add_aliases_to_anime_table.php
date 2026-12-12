<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Searchable alternative titles (English, romaji, synonyms) for the Poster Snipe catalog. */
    public function up(): void
    {
        Schema::table('anime', function (Blueprint $table) {
            $table->json('aliases')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('anime', function (Blueprint $table) {
            $table->dropColumn('aliases');
        });
    }
};
