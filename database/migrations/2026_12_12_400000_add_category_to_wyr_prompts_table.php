<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wyr_prompts', function (Blueprint $table) {
            // POWER TRADE, VILLAIN ARC, CURSED FATE, ISEKAI RULE, HOT TAKE; null for older prompts.
            $table->string('category', 32)->nullable()->after('option_b');
        });
    }

    public function down(): void
    {
        Schema::table('wyr_prompts', fn (Blueprint $table) => $table->dropColumn('category'));
    }
};
