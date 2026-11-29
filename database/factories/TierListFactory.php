<?php

namespace Database\Factories;

use App\Models\Anime;
use App\Models\TierList;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TierList> */
class TierListFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'title' => fake()->unique()->sentence(4),
            'description' => fake()->optional()->paragraph(),
            'items' => Anime::factory()
                ->count(3)
                ->create()
                ->map(fn (Anime $anime) => ['tier' => fake()->randomElement(['S', 'A', 'B', 'C', 'D', 'F']), 'anime_id' => $anime->id])
                ->all(),
            'upvotes_count' => 0,
            'downvotes_count' => 0,
            'comments_count' => 0,
        ];
    }
}
