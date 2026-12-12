<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('imposter_rooms', function (Blueprint $table) {
            $table->id();
            $table->string('code', 6)->unique();
            $table->uuid('host_uuid');
            $table->string('status', 16)->default('lobby');
            $table->foreignId('character_id')->nullable()->constrained('auction_characters')->nullOnDelete();
            $table->uuid('imposter_uuid')->nullable();
            $table->unsignedTinyInteger('clue_cycles')->default(2);
            $table->boolean('imposter_hint_enabled')->default(false);
            $table->string('imposter_hint')->nullable();
            $table->json('turn_order_json');
            $table->unsignedSmallInteger('current_turn_index')->default(0);
            $table->timestamp('turn_ends_at')->nullable();
            $table->json('clues_json');
            $table->json('votes_json');
            $table->json('result_json')->nullable();
            $table->json('used_character_ids_json');
            $table->timestamps();
        });

        Schema::create('imposter_players', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained('imposter_rooms')->cascadeOnDelete();
            $table->uuid('player_uuid');
            $table->string('player_name', 24);
            $table->timestamp('joined_at');
            $table->unique(['room_id', 'player_uuid']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('imposter_players');
        Schema::dropIfExists('imposter_rooms');
    }
};
