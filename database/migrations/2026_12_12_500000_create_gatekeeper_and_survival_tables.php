<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Gatekeeper: each row is one ID card the player admits or denies.
        Schema::create('gatekeeper_ids', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('anime_title');
            $table->foreignId('character_id')->nullable()->constrained('characters')->nullOnDelete();
            $table->string('image_url')->nullable();
            // What the ID card shows, for example {"affiliation": "...", "role": "..."}.
            $table->json('fields');
            $table->string('verdict', 8); // admit | deny
            $table->string('reason');
            $table->timestamps();
        });

        // Truck-kun survival: bosses to face and the cards the player fights with.
        Schema::create('survival_bosses', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('anime_title');
            $table->foreignId('character_id')->nullable()->constrained('characters')->nullOnDelete();
            $table->string('image_url')->nullable();
            $table->unsignedTinyInteger('tier')->default(1)->index();
            $table->unsignedSmallInteger('hp');
            $table->unsignedSmallInteger('attack');
            $table->string('weakness', 16); // a survival_cards.type that deals bonus damage
            $table->timestamps();
        });

        Schema::create('survival_cards', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('type', 16)->index(); // attack | defense | heal | trick
            $table->unsignedTinyInteger('cost');
            $table->unsignedSmallInteger('power');
            $table->string('description');
            $table->string('source_name')->nullable(); // character the card is themed on
            $table->foreignId('character_id')->nullable()->constrained('characters')->nullOnDelete();
            $table->string('image_url')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('survival_cards');
        Schema::dropIfExists('survival_bosses');
        Schema::dropIfExists('gatekeeper_ids');
    }
};
