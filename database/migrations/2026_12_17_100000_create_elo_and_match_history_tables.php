<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('player_progressions', function (Blueprint $table) {
            $table->unsignedInteger('peak_elo')->default(1000)->after('elo_rating');
            $table->unsignedInteger('ranked_matches_played')->default(0)->after('peak_elo');
            $table->unsignedInteger('ranked_wins')->default(0)->after('ranked_matches_played');
            $table->index('elo_rating');
        });

        Schema::create('match_records', function (Blueprint $table) {
            $table->id();
            $table->string('idempotency_key', 100)->nullable()->unique();
            $table->string('game_type', 50)->index();
            $table->string('mode', 20)->index();
            $table->boolean('is_ranked')->default(false)->index();
            $table->string('status', 20)->default('completed');
            $table->foreignId('winner_progression_id')->nullable()
                ->constrained('player_progressions')->nullOnDelete();
            $table->jsonb('metadata')->nullable();
            $table->timestamp('played_at')->index();
            $table->timestamps();
        });

        Schema::create('match_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('match_record_id')->constrained()->cascadeOnDelete();
            $table->foreignId('player_progression_id')->constrained()->cascadeOnDelete();
            $table->string('result', 16);
            $table->unsignedInteger('score')->default(0);
            $table->unsignedSmallInteger('placement')->nullable();
            $table->unsignedInteger('elo_before')->nullable();
            $table->unsignedInteger('elo_after')->nullable();
            $table->integer('elo_delta')->default(0);
            $table->unsignedInteger('xp_earned')->default(0);
            $table->unsignedInteger('coins_earned')->default(0);
            $table->jsonb('metadata')->nullable();
            $table->timestamps();

            $table->unique(['match_record_id', 'player_progression_id']);
            $table->index(['player_progression_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('match_participants');
        Schema::dropIfExists('match_records');

        Schema::table('player_progressions', function (Blueprint $table) {
            $table->dropIndex(['elo_rating']);
            $table->dropColumn(['peak_elo', 'ranked_matches_played', 'ranked_wins']);
        });
    }
};
