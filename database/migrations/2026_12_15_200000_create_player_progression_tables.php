<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('player_progressions', function (Blueprint $table) {
            $table->id();
            $table->uuid('guest_uuid')->unique();
            $table->unsignedBigInteger('xp')->default(0);
            $table->unsignedInteger('level')->default(1);
            $table->unsignedInteger('coins')->default(0);
            $table->string('rank_tier', 30)->default('E-Rank');
            $table->unsignedInteger('elo_rating')->default(1000);
            $table->unsignedInteger('current_streak')->default(0);
            $table->unsignedInteger('longest_streak')->default(0);
            $table->date('last_played_date')->nullable();
            $table->unsignedInteger('games_played')->default(0);
            $table->unsignedInteger('games_won')->default(0);
            $table->timestamps();
        });

        Schema::create('xp_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('player_progression_id')->constrained()->cascadeOnDelete();
            $table->string('source', 50)->index();
            $table->unsignedInteger('xp_delta');
            $table->unsignedInteger('coins_delta')->default(0);
            $table->string('idempotency_key', 100)->nullable()->unique();
            $table->jsonb('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('xp_transactions');
        Schema::dropIfExists('player_progressions');
    }
};
