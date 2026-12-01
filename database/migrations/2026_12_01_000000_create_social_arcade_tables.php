<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Public voting modes: Keep, Bench, Cut and Anime Would You Rather. */
    public function up(): void
    {
        Schema::create('kbc_trios', function (Blueprint $table) {
            $table->id();
            $table->string('title')->unique();
            // Three characters.id values.
            $table->json('character_ids');
            // Each map is character id => votes.
            $table->json('keep_counts');
            $table->json('bench_counts');
            $table->json('cut_counts');
            $table->timestamps();
        });

        Schema::create('wyr_prompts', function (Blueprint $table) {
            $table->id();
            $table->string('option_a');
            $table->string('option_b');
            $table->unsignedInteger('votes_a')->default(0);
            $table->unsignedInteger('votes_b')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wyr_prompts');
        Schema::dropIfExists('kbc_trios');
    }
};
