<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Hand-written daily puzzles (AniConnections, Emoji Plot). Emoji Plot
     * progress lives in arcade_attempts; Connections needs its own state.
     */
    public function up(): void
    {
        // groups: four of {title, difficulty 1-4, items: four strings}.
        Schema::create('connections_puzzles', function (Blueprint $table) {
            $table->id();
            $table->date('drop_date')->unique();
            $table->json('groups');
            $table->timestamps();
        });

        // emojis: six, vaguest clue first.
        Schema::create('emoji_plot_puzzles', function (Blueprint $table) {
            $table->id();
            $table->date('drop_date')->unique();
            $table->foreignId('anime_id')->constrained('anime')->cascadeOnDelete();
            $table->json('emojis');
            $table->timestamps();
        });

        Schema::create('connections_attempts', function (Blueprint $table) {
            $table->id();
            $table->string('guest_uuid');
            $table->date('drop_date');
            // Stored so a row added during the day can't swap a puzzle in progress.
            $table->foreignId('connections_puzzle_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('guesses_used')->default(0);
            $table->unsignedTinyInteger('mistakes')->default(0);
            // Group indexes in the order solved.
            $table->json('solved_groups');
            // Every submitted set, so a repeat costs nothing.
            $table->json('guesses');
            $table->timestamps();

            $table->unique(['guest_uuid', 'drop_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('connections_attempts');
        Schema::dropIfExists('emoji_plot_puzzles');
        Schema::dropIfExists('connections_puzzles');
    }
};
