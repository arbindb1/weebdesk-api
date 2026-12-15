<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Truck-kun Survival was removed; its two content tables are no longer used.
 * Red Flag Scanner had no dedicated table (it read characters.tags, which stays).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('survival_cards');
        Schema::dropIfExists('survival_bosses');
    }

    public function down(): void
    {
        // Intentionally empty: the feature is gone. The original create migration is kept for history.
    }
};
