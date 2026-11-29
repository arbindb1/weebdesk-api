<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Full URL of the anime's first opening audio on AnimeThemes (a.animethemes.moe). */
    public function up(): void
    {
        Schema::table('anime', function (Blueprint $table) {
            $table->string('theme_audio_url')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('anime', function (Blueprint $table) {
            $table->dropColumn('theme_audio_url');
        });
    }
};
