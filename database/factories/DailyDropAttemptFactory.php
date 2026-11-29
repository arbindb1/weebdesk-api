<?php

namespace Database\Factories;

use App\Models\Anime;
use App\Models\DailyDropAttempt;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<DailyDropAttempt> */
class DailyDropAttemptFactory extends Factory
{
    public function definition(): array
    {
        return [
            'guest_uuid' => (string) Str::uuid(),
            'drop_date' => now()->toDateString(),
            'anime_id' => Anime::factory(),
            'guesses_used' => 0,
            'solved' => false,
        ];
    }
}
