<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('auction_characters', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('anime_title');
            $table->string('image_url')->nullable();
            $table->string('vague_clue');
            $table->unsignedTinyInteger('power_level');
            $table->json('stats');
            $table->timestamps();
        });

        Schema::create('auction_matches', function (Blueprint $table) {
            $table->id();
            $table->string('code', 6)->unique();
            $table->string('status', 16)->default('waiting');
            $table->boolean('is_bot_match')->default(false);
            $table->uuid('p1_uuid');
            $table->uuid('p2_uuid')->nullable();
            $table->string('p1_name', 32);
            $table->string('p2_name', 32)->nullable();
            $table->unsignedInteger('p1_budget')->default(100);
            $table->unsignedInteger('p2_budget')->default(100);
            $table->unsignedTinyInteger('current_lot_index')->default(0);
            $table->json('lots_json');
            $table->json('current_bids_json');
            $table->json('p1_squad_json');
            $table->json('p2_squad_json');
            $table->json('battle_result_json')->nullable();
            $table->timestamp('lot_ends_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('auction_matches');
        Schema::dropIfExists('auction_characters');
    }
};
