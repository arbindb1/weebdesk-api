<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One 3x3 grid per day: three row and three column constraints.
        Schema::create('anigrid_puzzles', function (Blueprint $table) {
            $table->id();
            $table->date('drop_date')->unique();
            $table->json('rows');
            $table->json('cols');
            $table->timestamps();
        });

        // Correct-pick tallies per cell, so rarity is one indexed lookup.
        Schema::create('anigrid_picks', function (Blueprint $table) {
            $table->id();
            $table->date('drop_date');
            $table->unsignedTinyInteger('cell_index');
            $table->foreignId('anime_id')->constrained('anime')->cascadeOnDelete();
            $table->unsignedInteger('picks_count')->default(0);
            $table->timestamps();

            $table->unique(['drop_date', 'cell_index', 'anime_id']);
        });

        // Per-guest board: cells maps cell_index => anime_id for correct picks.
        Schema::create('anigrid_boards', function (Blueprint $table) {
            $table->id();
            $table->string('guest_uuid');
            $table->date('drop_date');
            $table->unsignedTinyInteger('guesses_used')->default(0);
            $table->json('cells')->nullable();
            $table->timestamps();

            $table->unique(['guest_uuid', 'drop_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('anigrid_boards');
        Schema::dropIfExists('anigrid_picks');
        Schema::dropIfExists('anigrid_puzzles');
    }
};
