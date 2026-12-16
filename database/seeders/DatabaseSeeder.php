<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([CuratedPuzzlesSeeder::class, SocialArcadeSeeder::class, AnimeQuoteSeeder::class, AuctionCharacterSeeder::class, GuessWhoCharacterSeeder::class, ArcadeMegaSeeder::class, GatekeeperSeeder::class, PassTheBombPromptSeeder::class, WeebFeudQuestionSeeder::class, MascotItemSeeder::class]);

        // User::factory(10)->create();

        if (! User::query()->where('email', 'test@example.com')->exists()) {
            User::factory()->create(['name' => 'Test User', 'email' => 'test@example.com']);
        }
    }
}
