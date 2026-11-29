<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Columns hold R2 object keys (optionally with ?v=), not full URLs. */
    public function up(): void
    {
        Schema::table('anime', function (Blueprint $table) {
            $table->string('r2_audio_1s')->nullable();
            $table->string('r2_audio_2s')->nullable();
            $table->string('r2_audio_4s')->nullable();
            $table->string('r2_frame_url')->nullable();
        });

        Schema::table('characters', function (Blueprint $table) {
            $table->string('r2_silhouette_url')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('anime', function (Blueprint $table) {
            $table->dropColumn(['r2_audio_1s', 'r2_audio_2s', 'r2_audio_4s', 'r2_frame_url']);
        });

        Schema::table('characters', function (Blueprint $table) {
            $table->dropColumn('r2_silhouette_url');
        });
    }
};
