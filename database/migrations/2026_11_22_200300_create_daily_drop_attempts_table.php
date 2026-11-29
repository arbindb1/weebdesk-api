<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_drop_attempts', function (Blueprint $table) {
            $table->id();
            $table->string('guest_uuid');
            $table->date('drop_date');
            $table->foreignId('anime_id')->constrained('anime')->cascadeOnDelete();
            $table->unsignedTinyInteger('guesses_used')->default(0);
            $table->boolean('solved')->default(false);
            $table->timestamps();

            $table->unique(['guest_uuid', 'drop_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_drop_attempts');
    }
};
