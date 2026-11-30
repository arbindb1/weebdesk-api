<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Per-guest progress for the daily arcade games (Poster Snipe, Character Wordle, Emoji Plot). */
    public function up(): void
    {
        Schema::create('arcade_attempts', function (Blueprint $table) {
            $table->id();
            $table->string('game', 30);
            $table->string('guest_uuid');
            $table->date('drop_date');
            // anime.id, characters.id or emoji_plot_puzzles.id, depending on `game`.
            $table->unsignedBigInteger('target_id');
            $table->unsignedTinyInteger('attempts_used')->default(0);
            $table->boolean('solved')->default(false);
            $table->timestamps();

            $table->unique(['guest_uuid', 'drop_date', 'game']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('arcade_attempts');
    }
};
