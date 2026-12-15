<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Lets a community post be a shared result card as well as a tier list. */
    public function up(): void
    {
        Schema::table('tier_lists', function (Blueprint $table) {
            $table->string('post_type', 32)->default('standard');
            $table->jsonb('metadata')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tier_lists', function (Blueprint $table) {
            $table->dropColumn(['post_type', 'metadata']);
        });
    }
};
