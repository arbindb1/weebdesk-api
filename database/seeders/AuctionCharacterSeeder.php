<?php

namespace Database\Seeders;

use App\Models\AuctionCharacter;
use Illuminate\Database\Seeder;

/**
 * Squad Auction character pool. Clues are deliberately indirect: habits, quirks
 * and personality only — never titles, weapon names or signature techniques.
 * image_url stays null until real art is uploaded (no guessed URLs).
 */
class AuctionCharacterSeeder extends Seeder
{
    public function run(): void
    {
        // [name, anime, clue, power, attack, speed, iq, hax, durability]
        $characters = [
            ['Satoru Gojo', 'Jujutsu Kaisen', 'Hides his eyes to nerf himself, obsessed with sweets, hated by his own bosses', 98, 95, 95, 88, 100, 92],
            ['Kakashi Hatake', 'Naruto', 'Always late with dumb excuses, reads questionable paperbacks in public', 80, 78, 85, 92, 80, 70],
            ['Roronoa Zoro', 'One Piece', 'Terrible sense of direction, naps anywhere, never drops his bottle', 88, 94, 82, 55, 60, 93],
            ['Levi Ackerman', 'Attack on Titan', 'Cleaning freak with a short fuse, holds his teacup in the strangest way', 82, 88, 95, 80, 40, 72],
            ['Son Goku', 'Dragon Ball', 'Forgets his family for a good fight, failed a driving test, eats like ten people', 99, 99, 97, 45, 75, 97],
            ['Ryomen Sukuna', 'Jujutsu Kaisen', 'Freeloads inside a teenager, too many eyes for one face, a famously picky eater', 97, 96, 90, 85, 98, 90],
            ['Killua Zoldyck', 'Hunter x Hunter', 'Ran away from the family business, has a sweet tooth, kept his best friend alive out of spite', 78, 75, 93, 85, 78, 65],
            ['Lelouch vi Britannia', 'Code Geass', 'Exiled royal who treats wars like a board game, shares a room with a girl who lives on pizza', 70, 25, 35, 100, 90, 30],
            ['Saitama', 'One-Punch Man', 'Lost his hair to a beginner workout, never misses a supermarket sale, chronically bored', 100, 100, 98, 40, 70, 100],
            ['Monkey D. Luffy', 'One Piece', 'Bottomless stomach, sinks like a rock, picks his friends on vibes alone', 92, 90, 85, 45, 85, 95],
            ['Itachi Uchiha', 'Naruto', 'Did the unforgivable for the greater good, loves dumplings on a stick, coughs a lot for a villain', 88, 75, 85, 98, 95, 55],
            ['Eren Yeager', 'Attack on Titan', 'Angry kid who kept moving forward until the whole map regretted it', 85, 88, 60, 70, 85, 88],
            ['Light Yagami', 'Death Note', 'Top student with a stationery hobby, eats chips like a covert operation', 55, 15, 30, 99, 95, 20],
            ['L Lawliet', 'Death Note', 'Sits like a gargoyle, lives on sugar, allergic to socks', 50, 35, 40, 100, 30, 25],
            ['Naruto Uzumaki', 'Naruto', 'Village prankster turned boss, same noodle order every night, talks enemies into friendship', 95, 92, 90, 60, 90, 95],
            ['Vegeta', 'Dragon Ball', 'Self-proclaimed royalty, eternal second place, secretly a decent dad', 94, 95, 93, 75, 70, 92],
            ['Edward Elric', 'Fullmetal Alchemist: Brotherhood', 'Do not call him small, partly made of spare parts, gave up too much for his little brother', 72, 70, 75, 90, 85, 65],
            ['Spike Spiegel', 'Cowboy Bebop', 'Broke drifter who claims to hate kids and dogs, ends up living with both', 60, 75, 80, 70, 30, 55],
            ['Shigeo Kageyama', 'Mob Psycho 100', 'Bland bowl-cut kid whose mentor is a con man, mood tracked as a percentage', 93, 80, 70, 60, 99, 75],
            ['Rimuru Tempest', 'That Time I Got Reincarnated as a Slime', 'Office worker who died on a sidewalk, now eats anything and somehow runs a country', 96, 88, 88, 92, 99, 94],
            ['Tanjiro Kamado', 'Demon Slayer', 'Hard head, sharp nose, carries his sister around in a box', 75, 78, 80, 65, 70, 78],
            ['Gon Freecss', 'Hunter x Hunter', 'Country kid chasing a deadbeat dad, once sold his whole future for one punch', 80, 88, 85, 40, 72, 80],
            ['Guts', 'Berserk', 'Missing an eye and an arm, carries something too big to be called a tool, cursed with awful friends', 87, 95, 70, 65, 60, 96],
            ['Alucard', 'Hellsing', 'Ancient lodger in a British basement, dresses in red, loses on purpose to keep things fun', 95, 90, 85, 75, 97, 100],
            ['Megumin', 'KonoSuba', 'Can do exactly one thing per day, then has to be carried home', 65, 99, 10, 60, 80, 10],
            ['Ainz Ooal Gown', 'Overlord', 'Gamer who never logged out, bluffs through every meeting, has no face to keep straight', 95, 70, 60, 90, 99, 90],
            ['All Might', 'My Hero Academia', 'Smiles through a hole in his side, switches between buff and bony', 90, 98, 90, 60, 60, 85],
            ['Kusuo Saiki', 'The Disastrous Life of Saiki K.', 'Wants only peace, quiet and a jiggly coffee dessert, wears hair clips to hold back', 99, 70, 90, 95, 100, 85],
            ['Kenpachi Zaraki', 'Bleach', 'Rings when he walks, covers an eye to keep fights fair, gets lost following a child', 89, 97, 80, 30, 50, 95],
            ['Mikasa Ackerman', 'Attack on Titan', 'Wears a childhood gift even in summer, overprotective of one hothead', 80, 85, 90, 70, 40, 75],
        ];

        foreach ($characters as [$name, $anime, $clue, $power, $attack, $speed, $iq, $hax, $durability]) {
            AuctionCharacter::updateOrCreate(['name' => $name], [
                'anime_title' => $anime,
                'image_url' => null,
                'vague_clue' => $clue,
                'power_level' => $power,
                'stats' => compact('attack', 'speed', 'iq', 'hax', 'durability'),
            ]);
        }
    }
}
