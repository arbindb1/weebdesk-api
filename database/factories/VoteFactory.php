<?php

namespace Database\Factories;

use App\Models\TierList;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Vote> */
class VoteFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'votable_type' => TierList::class,
            'votable_id' => TierList::factory(),
            'value' => fake()->randomElement([1, -1]),
        ];
    }
}
