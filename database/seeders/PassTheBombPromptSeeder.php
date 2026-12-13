<?php

namespace Database\Seeders;

use App\Models\PassTheBombPrompt;
use Illuminate\Database\Seeder;

/** Pass the Bomb prompts. Upserted on `prompt`, so it is safe to run again. */
class PassTheBombPromptSeeder extends Seeder
{
    private const PROMPTS = [
        'shonen' => [
            'easy' => [
                'Name a member of the Straw Hat Pirates!',
                'Name a jutsu used in Naruto!',
                'Name a Saiyan from Dragon Ball!',
                'Name a Hashira or demon slayer from Demon Slayer!',
                'Name a student from Class 1-A in My Hero Academia!',
            ],
            'medium' => [
                'Name a sorcerer from Jujutsu Kaisen!',
                'Name a Bankai from Bleach!',
                'Name a member of the Phantom Troupe or a Hunter from Hunter x Hunter!',
                'Name a Devil Fruit from One Piece!',
                'Name a Fairy Tail guild mage!',
            ],
            'hard' => [
                'Name a member of the Akatsuki!',
                'Name an Espada from Bleach!',
                'Name a Stand from JoJo\'s Bizarre Adventure!',
                'Name a Magic Knight squad from Black Clover!',
                'Name an arc from Gintama or One Piece!',
            ],
        ],
        'characters' => [
            'easy' => [
                'Name a character with spiky hair!',
                'Name a character who uses a sword!',
                'Name a character with white hair!',
                'Name an anime mascot or animal companion!',
                'Name a character who loves to eat!',
            ],
            'medium' => [
                'Name a character who wears glasses!',
                'Name a character with an eyepatch or covered eye!',
                'Name a villain who turned good!',
                'Name a mentor who is way too powerful!',
                'Name a tsundere!',
            ],
            'hard' => [
                'Name a character who fights with a gun!',
                'Name a character who is secretly royalty!',
                'Name a yandere!',
                'Name a character voiced to sound calm but is terrifying!',
                'Name a strategist who never picks up a weapon!',
            ],
        ],
        'studios_tropes' => [
            'easy' => [
                'Name a classic anime school trope!',
                'Name an isekai anime!',
                'Name a Studio Ghibli movie!',
                'Name something that happens in a beach episode!',
                'Name a power-up trope!',
            ],
            'medium' => [
                'Name an anime by MAPPA!',
                'Name an anime by Kyoto Animation!',
                'Name an anime by Toei Animation!',
                'Name an anime with a tournament arc!',
                'Name a sports anime!',
            ],
            'hard' => [
                'Name an anime by ufotable!',
                'Name an anime by Wit Studio!',
                'Name an anime by Bones!',
                'Name an anime by Studio Trigger!',
                'Name an anime by Madhouse!',
            ],
        ],
        'hardcore' => [
            'easy' => [
                'Name an anime that started before 2000!',
                'Name a mecha anime!',
                'Name an anime with a one-word title!',
                'Name an anime opening singer or band!',
                'Name a psychological thriller anime!',
            ],
            'medium' => [
                'Name a time-loop or time-travel anime!',
                'Name a Japanese voice actor!',
                'Name an anime director!',
                'Name an anime adapted from a light novel!',
                'Name an original anime with no source manga!',
            ],
            'hard' => [
                'Name an anime composer!',
                'Name an anime movie not made by Ghibli or Makoto Shinkai!',
                'Name a seinen manga magazine or a series that ran in one!',
                'Name an anime that aired in the 1980s!',
                'Name an OVA series!',
            ],
        ],
    ];

    public function run(): void
    {
        $now = now();
        $rows = [];

        foreach (self::PROMPTS as $category => $byDifficulty) {
            foreach ($byDifficulty as $difficulty => $prompts) {
                foreach ($prompts as $prompt) {
                    $rows[] = compact('prompt', 'category', 'difficulty') + ['created_at' => $now, 'updated_at' => $now];
                }
            }
        }

        // `is_active` is left out so a re-run keeps prompts that were switched off.
        PassTheBombPrompt::upsert($rows, ['prompt'], ['category', 'difficulty', 'updated_at']);
    }
}
