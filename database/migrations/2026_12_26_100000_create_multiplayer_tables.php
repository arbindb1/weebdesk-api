<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('game_rooms', function (Blueprint $table) {
            $table->id();
            $table->string('code', 8)->unique();
            $table->string('game_type', 50)->index();
            $table->string('mode', 20)->index();
            $table->boolean('is_ranked')->default(false);
            $table->string('status', 20)->default('waiting')->index();
            $table->foreignId('host_progression_id')->nullable()
                ->constrained('player_progressions')->nullOnDelete();
            $table->unsignedTinyInteger('max_players')->default(2);
            $table->unsignedTinyInteger('min_players')->default(2);
            $table->jsonb('settings')->nullable();
            $table->jsonb('state')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });

        Schema::create('game_room_players', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_room_id')->constrained()->cascadeOnDelete();
            $table->foreignId('player_progression_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('seat_number');
            $table->boolean('is_ready')->default(false);
            $table->boolean('is_connected')->default(true);
            $table->unsignedInteger('score')->default(0);
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('joined_at');
            $table->timestamps();

            $table->unique(['game_room_id', 'player_progression_id']);
        });

        Schema::create('matchmaking_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('player_progression_id')->constrained()->cascadeOnDelete();
            $table->string('game_type', 50);
            $table->unsignedInteger('elo_rating');
            $table->string('status', 20)->default('searching');
            $table->foreignId('matched_room_id')->nullable()
                ->constrained('game_rooms')->nullOnDelete();
            $table->timestamp('expires_at')->index();
            $table->timestamps();

            $table->index(['game_type', 'status', 'elo_rating']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('matchmaking_tickets');
        Schema::dropIfExists('game_room_players');
        Schema::dropIfExists('game_rooms');
    }
};
