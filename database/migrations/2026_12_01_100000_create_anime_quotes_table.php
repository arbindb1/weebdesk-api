<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('anime_quotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('anime_id')->constrained('anime')->cascadeOnDelete();
            $table->text('quote');
            $table->string('speaker');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('anime_quotes');
    }
};
