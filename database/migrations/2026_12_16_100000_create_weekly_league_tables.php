<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('player_progressions', function (Blueprint $table) {
            $table->unsignedTinyInteger('league_tier')->default(1)->index();
        });

        Schema::create('league_seasons', function (Blueprint $table) {
            $table->id();
            $table->string('week_key', 16)->unique();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->string('status', 20)->default('active')->index();
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('league_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('league_season_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('tier');
            $table->unsignedSmallInteger('member_count')->default(0);
            $table->timestamps();
            $table->index(['league_season_id', 'tier', 'member_count']);
        });

        Schema::create('league_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('league_season_id')->constrained()->cascadeOnDelete();
            $table->foreignId('league_group_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('player_progression_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('weekly_xp')->default(0);
            $table->unsignedSmallInteger('final_rank')->nullable();
            $table->string('outcome', 20)->nullable();
            $table->unsignedInteger('reward_coins')->default(0);
            $table->timestamp('reward_claimed_at')->nullable();
            $table->timestamp('joined_at');
            $table->timestamps();
            $table->unique(['league_season_id', 'player_progression_id']);
            $table->index(['league_group_id', 'weekly_xp']);
            $table->index('player_progression_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('league_participants');
        Schema::dropIfExists('league_groups');
        Schema::dropIfExists('league_seasons');

        Schema::table('player_progressions', function (Blueprint $table) {
            $table->dropIndex(['league_tier']);
            $table->dropColumn('league_tier');
        });
    }
};
