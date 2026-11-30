<?php

namespace Database\Seeders;

use App\Models\Anime;
use App\Models\ConnectionsPuzzle;
use App\Models\EmojiPlotPuzzle;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Fourteen days each of AniConnections and Emoji Plot. Safe to run again: dates
 * are fixed, and synced anime rows are left untouched.
 */
class CuratedPuzzlesSeeder extends Seeder
{
    /** Date of the first puzzle. Later dates cycle through the set. */
    public const FIRST_DATE = '2026-11-29';

    public function run(): void
    {
        $first = Carbon::parse(self::FIRST_DATE);

        foreach (self::connections() as $day => $groups) {
            $rows = [];
            foreach ($groups as $title => $items) {
                $rows[] = ['title' => $title, 'difficulty' => count($rows) + 1, 'items' => $items];
            }

            ConnectionsPuzzle::query()->updateOrCreate(
                ['drop_date' => $first->copy()->addDays($day)->toDateString()],
                ['groups' => $rows],
            );
        }

        foreach (self::emojiPlots() as $day => [$malId, $title, $english, $emojis]) {
            // A placeholder row if not synced yet; a later sync fills it in by mal_id.
            $anime = Anime::query()->firstOrCreate(['mal_id' => $malId], ['title' => $title, 'title_english' => $english]);

            EmojiPlotPuzzle::query()->updateOrCreate(
                ['drop_date' => $first->copy()->addDays($day)->toDateString()],
                ['anime_id' => $anime->id, 'emojis' => $emojis],
            );
        }
    }

    /**
     * One entry per day: group title => four items, easiest group first.
     *
     * @return list<array<string, list<string>>>
     */
    private static function connections(): array
    {
        return [
            [
                'Straw Hat Pirates' => ['Zoro', 'Nami', 'Usopp', 'Sanji'],
                'Studio Ghibli films' => ['Ponyo', 'Porco Rosso', 'Princess Mononoke', 'Whisper of the Heart'],
                'Akatsuki members' => ['Itachi', 'Kisame', 'Deidara', 'Sasori'],
                'Shinigami in Death Note' => ['Ryuk', 'Rem', 'Gelus', 'Sidoh'],
            ],
            [
                'Survey Corps members' => ['Levi', 'Hange', 'Erwin', 'Sasha'],
                'Demon Slayer Hashira' => ['Giyu', 'Kyojuro', 'Shinobu', 'Mitsuri'],
                'Kyoto Animation series' => ['K-On!', 'Clannad', 'Hyouka', 'Violet Evergarden'],
                'Homunculi in Fullmetal Alchemist' => ['Envy', 'Greed', 'Gluttony', 'Lust'],
            ],
            [
                'Sports anime' => ['Haikyu!!', 'Slam Dunk', 'Blue Lock', "Kuroko's Basketball"],
                'U.A. High Class 1-A students' => ['Bakugo', 'Todoroki', 'Uraraka', 'Iida'],
                'Studio MAPPA series' => ['Jujutsu Kaisen', 'Chainsaw Man', 'Dorohedoro', 'Yuri!!! on Ice'],
                'Nen types in Hunter x Hunter' => ['Enhancer', 'Transmuter', 'Emitter', 'Conjurer'],
            ],
            [
                'Saiyans' => ['Goku', 'Vegeta', 'Raditz', 'Nappa'],
                'Mecha anime' => ['Mobile Suit Gundam', 'Neon Genesis Evangelion', 'Gurren Lagann', 'Code Geass'],
                'Satoshi Kon films' => ['Perfect Blue', 'Paprika', 'Millennium Actress', 'Tokyo Godfathers'],
                'Phantom Troupe members' => ['Chrollo', 'Feitan', 'Machi', 'Shalnark'],
            ],
            [
                'Fairy Tail wizards' => ['Natsu', 'Lucy', 'Erza', 'Gray'],
                'Isekai anime' => ['Re:Zero', 'KonoSuba', 'Overlord', 'No Game No Life'],
                'Makoto Shinkai films' => ['Your Name', 'Weathering with You', 'Suzume', '5 Centimeters per Second'],
                'Zanpakuto in Bleach' => ['Zangetsu', 'Senbonzakura', 'Hyorinmaru', 'Benihime'],
            ],
            [
                'The Forger household' => ['Loid', 'Yor', 'Anya', 'Bond'],
                'Tokyo Jujutsu High students' => ['Yuji', 'Megumi', 'Nobara', 'Maki'],
                'Titans in Attack on Titan' => ['Armored', 'Colossal', 'Female', 'Beast'],
                'Studio Trigger works' => ['Kill la Kill', 'Little Witch Academia', 'Promare', 'SSSS.Gridman'],
            ],
            [
                'Cowboy Bebop crew' => ['Spike', 'Jet', 'Faye', 'Ed'],
                'Sailor Guardians' => ['Usagi', 'Ami', 'Rei', 'Makoto'],
                "Stands in JoJo's Bizarre Adventure" => ['Star Platinum', 'The World', 'Crazy Diamond', 'Gold Experience'],
                'Madhouse series' => ['Death Note', 'Monster', 'One Punch Man', 'A Place Further Than the Universe'],
            ],
            [
                "Frieren's travelling companions" => ['Fern', 'Stark', 'Himmel', 'Heiter'],
                'Evangelion pilots' => ['Shinji', 'Asuka', 'Rei', 'Kaworu'],
                'Food-centred anime' => ['Food Wars!', 'Yakitate!! Japan', 'Toriko', 'Delicious in Dungeon'],
                'Quirks in My Hero Academia' => ['One For All', 'Explosion', 'Half-Cold Half-Hot', 'Zero Gravity'],
            ],
            [
                'Karasuno volleyball players' => ['Hinata', 'Kageyama', 'Tsukishima', 'Nishinoya'],
                'Romantic comedies' => ['Toradora!', 'Kaguya-sama: Love Is War', 'Horimiya', 'My Dress-Up Darling'],
                'Tailed beasts in Naruto' => ['Shukaku', 'Matatabi', 'Kurama', 'Gyuki'],
                'Studio Bones series' => ['Mob Psycho 100', 'Soul Eater', 'Noragami', 'Eureka Seven'],
            ],
            [
                'Death Note characters' => ['Light', 'L', 'Misa', 'Near'],
                'Music anime' => ['Your Lie in April', 'Beck', 'Nodame Cantabile', 'Bocchi the Rock!'],
                'Devil Fruits in One Piece' => ['Gomu Gomu', 'Mera Mera', 'Hie Hie', 'Ope Ope'],
                'Wit Studio series' => ['Vinland Saga', 'Ranking of Kings', "The Ancient Magus' Bride", 'Great Pretender'],
            ],
            [
                'Demon Slayer travelling companions' => ['Tanjiro', 'Nezuko', 'Zenitsu', 'Inosuke'],
                'Gotei 13 captains' => ['Byakuya', 'Toshiro', 'Kenpachi', 'Mayuri'],
                'Works by CLAMP' => ['Cardcaptor Sakura', 'xxxHOLiC', 'Chobits', 'Magic Knight Rayearth'],
                'Animated by ufotable' => ['Fate/Zero', 'The Garden of Sinners', 'God Eater', 'Tales of Zestiria the X'],
            ],
            [
                'Future Gadget Lab members' => ['Okabe', 'Kurisu', 'Daru', 'Mayuri'],
                'Magical girl anime' => ['Madoka Magica', 'Pretty Cure', 'Tokyo Mew Mew', 'Sailor Moon'],
                'Mamoru Hosoda films' => ['Wolf Children', 'Summer Wars', 'Belle', 'Mirai'],
                'Manga by Naoki Urasawa' => ['Monster', '20th Century Boys', 'Pluto', 'Yawara!'],
            ],
            [
                'Chainsaw Man devil hunters' => ['Denji', 'Power', 'Aki', 'Makima'],
                'Code Geass characters' => ['Lelouch', 'Suzaku', 'C.C.', 'Kallen'],
                'Hidden villages in Naruto' => ['Konoha', 'Suna', 'Kiri', 'Iwa'],
                'Directed by Shinichiro Watanabe' => ['Cowboy Bebop', 'Samurai Champloo', 'Space Dandy', 'Terror in Resonance'],
            ],
            [
                'Hunter Exam friends' => ['Gon', 'Killua', 'Kurapika', 'Leorio'],
                'Fullmetal Alchemist characters' => ['Edward', 'Alphonse', 'Winry', 'Mustang'],
                'Time travel anime' => ['Steins;Gate', 'Erased', 'Tokyo Revengers', 'The Girl Who Leapt Through Time'],
                'Manga by Akira Toriyama' => ['Dr. Slump', 'Dragon Ball', 'Sand Land', 'Jaco the Galactic Patrolman'],
            ],
        ];
    }

    /**
     * One entry per day: [MAL id, title, English title, six emojis from the
     * vaguest clue to the most obvious].
     *
     * @return list<array{int, string, string, list<string>}>
     */
    private static function emojiPlots(): array
    {
        return [
            [1535, 'Death Note', 'Death Note', ['🧠', '⚖️', '🍰', '🍎', '💀', '📓']],
            [16498, 'Shingeki no Kyojin', 'Attack on Titan', ['🗝️', '🐦', '🧱', '⚔️', '👣', '👹']],
            [21, 'One Piece', 'One Piece', ['🌊', '🗺️', '💰', '🍖', '👒', '🏴‍☠️']],
            [5114, 'Fullmetal Alchemist: Brotherhood', 'Fullmetal Alchemist: Brotherhood', ['👬', '🚂', '⭕', '⚗️', '🦾', '🛡️']],
            [38000, 'Kimetsu no Yaiba', 'Demon Slayer: Kimetsu no Yaiba', ['🏔️', '📦', '🎋', '🌊', '🗡️', '👹']],
            [20, 'Naruto', 'Naruto', ['👦', '🌀', '🍜', '🍃', '🦊', '🥷']],
            [50265, 'Spy x Family', 'Spy x Family', ['🏠', '🥜', '🔮', '🗡️', '🕵️', '👨‍👩‍👧']],
            [9253, 'Steins;Gate', 'Steins;Gate', ['🥼', '🍌', '📱', '📨', '⏳', '🕰️']],
            [52991, 'Sousou no Frieren', "Frieren: Beyond Journey's End", ['⚰️', '⏳', '🌼', '📚', '🧝‍♀️', '🪄']],
            [30276, 'One Punch Man', 'One-Punch Man', ['🛒', '🦸', '🏋️', '🥱', '🥚', '👊']],
            [32281, 'Kimi no Na wa.', 'Your Name.', ['🏙️', '⛩️', '🧵', '☄️', '🔄', '📛']],
            [199, 'Sen to Chihiro no Kamikakushi', 'Spirited Away', ['🚗', '🐷', '🛁', '🐉', '👻', '👧']],
            [20583, 'Haikyuu!!', 'Haikyu!!', ['🏫', '🐦‍⬛', '👑', '🍊', '🙌', '🏐']],
            [1, 'Cowboy Bebop', 'Cowboy Bebop', ['🐕', '🚬', '🎷', '💰', '🚀', '🤠']],
        ];
    }
}
