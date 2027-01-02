<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('player_progressions', function (Blueprint $table) {
            $table->unsignedTinyInteger('streak_freezes')->default(0);
        });

        Schema::create('daily_quest_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('player_progression_id')->constrained()->cascadeOnDelete();
            $table->date('quest_date');
            $table->string('quest_key', 40);
            $table->unsignedInteger('coins');
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['player_progression_id', 'quest_date', 'quest_key'], 'daily_quest_claims_once');
        });

        // Quests, tick marks and the daily reward cap all read one player's rows for today.
        Schema::table('xp_transactions', function (Blueprint $table) {
            $table->index(['player_progression_id', 'created_at'], 'xp_transactions_player_day');
        });
    }

    public function down(): void
    {
        // A plain index for the foreign key, which MySQL refuses to leave without one.
        Schema::table('xp_transactions', function (Blueprint $table) {
            $table->index('player_progression_id');
            $table->dropIndex('xp_transactions_player_day');
        });

        Schema::dropIfExists('daily_quest_claims');

        Schema::table('player_progressions', function (Blueprint $table) {
            $table->dropColumn('streak_freezes');
        });
    }
};
