<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wyr_prompts', function (Blueprint $table) {
            $table->string('image_a_url')->nullable();
            $table->string('image_b_url')->nullable();
        });

        Schema::table('anime_quotes', function (Blueprint $table) {
            $table->string('image_url')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('wyr_prompts', fn (Blueprint $table) => $table->dropColumn(['image_a_url', 'image_b_url']));
        Schema::table('anime_quotes', fn (Blueprint $table) => $table->dropColumn('image_url'));
    }
};
