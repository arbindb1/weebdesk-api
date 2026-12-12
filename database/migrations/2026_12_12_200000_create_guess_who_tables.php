<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guess_who_characters', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('anime_title');
            $table->string('image_url')->nullable();
            $table->json('traits_json');
            $table->timestamps();
        });

        Schema::create('guess_who_matches', function (Blueprint $table) {
            $table->id();
            $table->string('code', 6)->unique();
            $table->string('status', 16)->default('waiting');
            $table->boolean('is_bot_match')->default(false);
            $table->uuid('p1_uuid');
            $table->uuid('p2_uuid')->nullable();
            $table->string('p1_name', 32);
            $table->string('p2_name', 32)->nullable();
            $table->json('board_ids_json');
            $table->unsignedBigInteger('p1_secret_id')->nullable();
            $table->unsignedBigInteger('p2_secret_id')->nullable();
            $table->uuid('current_turn_uuid')->nullable();
            $table->timestamp('turn_ends_at')->nullable();
            $table->json('history_json');
            $table->uuid('winner_uuid')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guess_who_matches');
        Schema::dropIfExists('guess_who_characters');
    }
};
