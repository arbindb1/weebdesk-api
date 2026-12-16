<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mascot_items', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 80)->unique();
            $table->string('name', 80);
            $table->string('slot', 20)->index();
            $table->string('rarity', 20)->default('common')->index();
            $table->unsignedInteger('price_coins')->default(0);
            $table->unsignedInteger('unlock_level')->default(1);
            $table->boolean('is_default')->default(false);
            $table->string('asset_key', 100);
            $table->jsonb('metadata')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('player_mascot_unlocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('player_progression_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mascot_item_id')->constrained()->cascadeOnDelete();
            $table->timestamp('unlocked_at');
            $table->unique(['player_progression_id', 'mascot_item_id']);
        });

        Schema::create('player_mascot_loadouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('player_progression_id')->constrained()->cascadeOnDelete();
            $table->string('slot', 20);
            $table->foreignId('mascot_item_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['player_progression_id', 'slot']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('player_mascot_loadouts');
        Schema::dropIfExists('player_mascot_unlocks');
        Schema::dropIfExists('mascot_items');
    }
};
