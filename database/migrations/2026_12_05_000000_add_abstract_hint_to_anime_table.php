<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Hand-written first Poster Snipe hint. Null falls back to a genre-based line. */
    public function up(): void
    {
        Schema::table('anime', function (Blueprint $table) {
            $table->text('abstract_hint')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('anime', function (Blueprint $table) {
            $table->dropColumn('abstract_hint');
        });
    }
};
