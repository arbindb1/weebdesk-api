<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pass_the_bomb_prompts', function (Blueprint $table) {
            $table->id();
            $table->string('prompt')->unique();
            $table->string('category', 50)->index();
            $table->string('difficulty', 20)->default('medium')->index();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pass_the_bomb_prompts');
    }
};
