<?php

namespace Database\Seeders;

use App\Models\WeebFeudQuestion;
use Illuminate\Database\Seeder;

/** Weeb Feud survey boards. Upserted on `prompt`, so it is safe to run again. */
class WeebFeudQuestionSeeder extends Seeder
{
    /**
     * category => difficulty => prompt => answers in rank order.
     * Each answer is [label, points, ...aliases]; points are invented for play.
     */
    private const BOARDS = [
        'shonen' => [
            'easy' => [
                'Name a member of the Straw Hat Pirates' => [
                    ['Monkey D. Luffy', 30, 'luffy', 'straw hat'],
                    ['Roronoa Zoro', 24, 'zoro'],
                    ['Sanji', 17, 'vinsmoke sanji', 'black leg'],
                    ['Nami', 12, 'cat burglar'],
                    ['Tony Tony Chopper', 9, 'chopper'],
                    ['Nico Robin', 5, 'robin'],
                ],
                'Name a jutsu from Naruto' => [
                    ['Shadow Clone Jutsu', 31, 'shadow clone', 'kage bunshin'],
                    ['Rasengan', 26, 'spiral sphere'],
                    ['Chidori', 18, 'lightning blade', 'raikiri'],
                    ['Fireball Jutsu', 11, 'fireball', 'katon'],
                    ['Summoning Jutsu', 7, 'summoning', 'kuchiyose'],
                    ['Sexy Jutsu', 4, 'sexy no jutsu', 'harem jutsu'],
                ],
                'Name a Demon Slayer character fans love' => [
                    ['Tanjiro Kamado', 27, 'tanjiro'],
                    ['Nezuko Kamado', 25, 'nezuko'],
                    ['Zenitsu Agatsuma', 17, 'zenitsu'],
                    ['Kyojuro Rengoku', 14, 'rengoku', 'flame hashira'],
                    ['Inosuke Hashibira', 9, 'inosuke'],
                    ['Giyu Tomioka', 5, 'giyu', 'water hashira'],
                ],
            ],
            'medium' => [
                'Name a sorcerer or curse from Jujutsu Kaisen' => [
                    ['Satoru Gojo', 36, 'gojo'],
                    ['Ryomen Sukuna', 21, 'sukuna'],
                    ['Yuji Itadori', 16, 'itadori', 'yuji'],
                    ['Megumi Fushiguro', 11, 'megumi'],
                    ['Nobara Kugisaki', 8, 'nobara'],
                    ['Kento Nanami', 5, 'nanami'],
                ],
                'Name a transformation from Dragon Ball' => [
                    ['Super Saiyan', 35, 'ssj', 'super saiyan 1'],
                    ['Ultra Instinct', 23, 'ui'],
                    ['Super Saiyan Blue', 15, 'ssb', 'ssgss'],
                    ['Super Saiyan 3', 11, 'ssj3'],
                    ['Great Ape', 8, 'oozaru'],
                    ['Super Saiyan God', 5, 'ssg', 'red hair goku'],
                ],
                'Name a student of Class 1-A in My Hero Academia' => [
                    ['Katsuki Bakugo', 28, 'bakugo', 'kacchan'],
                    ['Izuku Midoriya', 25, 'deku', 'midoriya'],
                    ['Shoto Todoroki', 22, 'todoroki'],
                    ['Ochaco Uraraka', 11, 'uraraka', 'uravity'],
                    ['Eijiro Kirishima', 7, 'kirishima', 'red riot'],
                    ['Tenya Iida', 4, 'iida', 'ingenium'],
                ],
            ],
            'hard' => [
                'Name a member of the Akatsuki' => [
                    ['Itachi Uchiha', 34, 'itachi'],
                    ['Pain', 22, 'nagato', 'yahiko'],
                    ['Obito Uchiha', 14, 'obito', 'tobi'],
                    ['Deidara', 11, 'art is an explosion'],
                    ['Kisame Hoshigaki', 9, 'kisame'],
                    ['Hidan', 6, 'jashin'],
                ],
                'Name an Espada from Bleach' => [
                    ['Ulquiorra Cifer', 33, 'ulquiorra'],
                    ['Grimmjow Jaegerjaquez', 27, 'grimmjow'],
                    ['Coyote Starrk', 13, 'starrk', 'stark'],
                    ['Nnoitra Gilga', 10, 'nnoitra'],
                    ['Tier Harribel', 8, 'harribel', 'halibel'],
                    ['Baraggan Louisenbairn', 5, 'baraggan', 'barragan'],
                ],
            ],
        ],
        'characters' => [
            'easy' => [
                'Name an anime character with spiky hair' => [
                    ['Goku', 35, 'son goku', 'kakarot'],
                    ['Naruto Uzumaki', 24, 'naruto'],
                    ['Yugi Muto', 14, 'yugi', 'yami yugi'],
                    ['Vegeta', 10, 'prince vegeta'],
                    ['Gon Freecss', 8, 'gon'],
                    ['Asta', 5, 'black bull asta'],
                ],
                'Name an anime character who uses a sword' => [
                    ['Roronoa Zoro', 29, 'zoro'],
                    ['Ichigo Kurosaki', 23, 'ichigo'],
                    ['Kirito', 18, 'kazuto kirigaya'],
                    ['Levi Ackerman', 12, 'levi', 'captain levi'],
                    ['Kenshin Himura', 9, 'kenshin', 'battousai'],
                    ['Guts', 6, 'black swordsman'],
                ],
                'Name an anime mascot or animal companion' => [
                    ['Pikachu', 45, 'pika'],
                    ['Tony Tony Chopper', 16, 'chopper'],
                    ['Happy', 12, 'happy the cat'],
                    ['Kon', 9, 'mod soul'],
                    ['Pochita', 8, 'chainsaw dog'],
                    ['Jiji', 6, "kiki's cat"],
                ],
            ],
            'medium' => [
                'Name a mentor who is way too powerful' => [
                    ['Satoru Gojo', 33, 'gojo'],
                    ['Kakashi Hatake', 27, 'kakashi'],
                    ['All Might', 16, 'toshinori yagi'],
                    ['Jiraiya', 10, 'pervy sage'],
                    ['Master Roshi', 7, 'roshi', 'muten roshi'],
                    ['Koro-sensei', 5, 'korosensei'],
                ],
                'Name a famous tsundere' => [
                    ['Taiga Aisaka', 30, 'taiga', 'palmtop tiger'],
                    ['Asuka Langley', 24, 'asuka'],
                    ['Vegeta', 15, 'prince vegeta'],
                    ['Rin Tohsaka', 12, 'rin', 'tohsaka'],
                    ['Kurisu Makise', 10, 'kurisu', 'christina'],
                    ['Katsuki Bakugo', 5, 'bakugo', 'kacchan'],
                ],
            ],
            'hard' => [
                'Name a villain who later joins the heroes' => [
                    ['Vegeta', 38, 'prince vegeta'],
                    ['Piccolo', 20, 'ma junior'],
                    ['Sasuke Uchiha', 16, 'sasuke'],
                    ['Gaara', 11, 'gaara of the sand'],
                    ['Hiei', 7, 'jagan hiei'],
                    ['Gajeel Redfox', 4, 'gajeel'],
                ],
                'Name a strategist who wins with brains' => [
                    ['Light Yagami', 28, 'light', 'kira'],
                    ['Lelouch', 26, 'lelouch lamperouge', 'zero'],
                    ['L', 17, 'l lawliet', 'ryuzaki'],
                    ['Shikamaru Nara', 14, 'shikamaru'],
                    ['Senku Ishigami', 9, 'senku'],
                    ['Armin Arlert', 4, 'armin'],
                ],
                'Name a famous yandere' => [
                    ['Yuno Gasai', 48, 'yuno'],
                    ['Himiko Toga', 21, 'toga'],
                    ['Satou Matsuzaka', 9, 'satou', 'sato'],
                    ['Kotonoha Katsura', 8, 'kotonoha'],
                    ['Lucy', 7, 'nyu'],
                    ['Esdeath', 5, 'esdese'],
                ],
            ],
        ],
        'tropes_memes' => [
            'easy' => [
                'Name something that happens in a beach episode' => [
                    ['Swimsuit reveal', 34, 'swimsuits', 'bikini'],
                    ['Watermelon smashing', 23, 'watermelon', 'suikawari'],
                    ['Beach volleyball', 17, 'volleyball'],
                    ['Sunscreen scene', 12, 'sunscreen', 'sunblock'],
                    ['Building sandcastles', 7, 'sandcastle', 'buried in sand'],
                    ['Fireworks at night', 4, 'fireworks', 'sparklers'],
                ],
                'Name a sign you are watching an isekai' => [
                    ['Truck-kun strikes', 39, 'truck', 'truck-kun'],
                    ['Overpowered cheat skill', 24, 'op skill', 'cheat skill'],
                    ['Status screen', 14, 'stats', 'level up window'],
                    ['Adventurers guild', 10, 'guild'],
                    ['Elf companion', 6, 'elf', 'elf girl'],
                    ['Demon lord', 4, 'demon king', 'maou'],
                ],
            ],
            'medium' => [
                'Name a classic anime school trope' => [
                    ['Running late with toast in mouth', 31, 'toast', 'bread in mouth'],
                    ['Window seat in the back row', 24, 'window seat', 'protagonist seat'],
                    ['Rooftop lunch', 16, 'rooftop'],
                    ['Culture festival', 12, 'school festival', 'maid cafe'],
                    ['Mysterious transfer student', 9, 'transfer student'],
                    ['Love letter in the shoe locker', 5, 'shoe locker', 'love letter'],
                ],
                'Name an anime meme everybody knows' => [
                    ["It's over 9000", 32, 'over 9000', 'over nine thousand'],
                    ['Is this a pigeon?', 21, 'pigeon', 'butterfly meme'],
                    ['Omae wa mou shindeiru', 18, 'omae wa mou', 'nani'],
                    ['JoJo pose', 13, 'jojo', 'menacing'],
                    ['Naruto run', 10, 'area 51 run'],
                    ['Just according to keikaku', 5, 'keikaku', 'just as planned'],
                ],
                'Name a power-up moment trope' => [
                    ['Power of friendship', 38, 'friendship', 'nakama power'],
                    ['New transformation', 26, 'transformation', 'new form'],
                    ['Tragic flashback', 14, 'flashback'],
                    ['Screaming for a whole episode', 10, 'screaming', 'charging up'],
                    ['Hidden bloodline', 6, 'bloodline', 'secret heritage'],
                    ['Removing weighted clothes', 4, 'weights', 'training weights'],
                ],
            ],
            'hard' => [
                'Name a sign a character is about to die' => [
                    ['Talking about plans after the battle', 33, 'future plans', 'death flag'],
                    ['Sudden backstory flashback', 27, 'flashback', 'backstory'],
                    ['Saying "go on without me"', 15, 'go on ahead', 'leave me'],
                    ['Promising to come back', 11, 'i will return', 'promise'],
                    ['Gentle smile', 8, 'smile'],
                    ['Showing a family photo', 4, 'photo', 'locket'],
                ],
                'Name a visual gag anime uses to show emotion' => [
                    ['Giant sweat drop', 34, 'sweatdrop', 'sweat drop'],
                    ['Nosebleed', 26, 'nose bleed'],
                    ['Popping forehead vein', 17, 'anger vein', 'vein'],
                    ['Chibi mode', 10, 'chibi', 'super deformed'],
                    ['Soul leaving the body', 6, 'soul', 'ghost'],
                    ['Glasses glint', 4, 'glasses flash', 'shiny glasses'],
                ],
            ],
        ],
        'studios_culture' => [
            'easy' => [
                'Name an anime everyone recommends to beginners' => [
                    ['Death Note', 32, 'deathnote'],
                    ['Attack on Titan', 24, 'aot', 'shingeki no kyojin'],
                    ['Fullmetal Alchemist: Brotherhood', 17, 'fmab', 'fma brotherhood'],
                    ['Demon Slayer', 12, 'kimetsu no yaiba'],
                    ['My Hero Academia', 8, 'mha', 'boku no hero academia'],
                    ['One Punch Man', 5, 'opm'],
                ],
                'Name a Studio Ghibli movie' => [
                    ['Spirited Away', 36, 'sen to chihiro'],
                    ['My Neighbor Totoro', 28, 'totoro'],
                    ["Howl's Moving Castle", 16, 'howl', 'howls moving castle'],
                    ['Princess Mononoke', 11, 'mononoke'],
                    ["Kiki's Delivery Service", 5, 'kiki'],
                    ['Ponyo', 3, 'ponyo on the cliff'],
                ],
            ],
            'medium' => [
                'Name something you find at an anime convention' => [
                    ['Cosplayers', 40, 'cosplay'],
                    ['Merch booths', 22, 'merch', 'dealer hall'],
                    ['Artist alley', 13, 'artists', 'fan art'],
                    ['Voice actor panels', 11, 'panels', 'guests'],
                    ['Long lines', 8, 'queues', 'lines'],
                    ['Body pillows', 4, 'dakimakura', 'body pillow'],
                ],
                'Name an anime animation studio' => [
                    ['MAPPA', 29, 'studio mappa'],
                    ['ufotable', 24, 'ufo table'],
                    ['Kyoto Animation', 17, 'kyoani'],
                    ['Toei Animation', 13, 'toei'],
                    ['Studio Bones', 9, 'bones'],
                    ['Wit Studio', 6, 'wit'],
                ],
            ],
            'hard' => [
                'Name an anime composer or theme song artist' => [
                    ['Hiroyuki Sawano', 31, 'sawano'],
                    ['LiSA', 24, 'gurenge'],
                    ['Yoko Kanno', 17, 'kanno'],
                    ['YOASOBI', 13, 'idol'],
                    ['Joe Hisaishi', 9, 'hisaishi'],
                    ['Yuki Kajiura', 5, 'kajiura'],
                ],
                'Name an anime director' => [
                    ['Hayao Miyazaki', 46, 'miyazaki'],
                    ['Makoto Shinkai', 23, 'shinkai'],
                    ['Hideaki Anno', 12, 'anno'],
                    ['Satoshi Kon', 8, 'kon satoshi'],
                    ['Shinichiro Watanabe', 6, 'watanabe'],
                    ['Mamoru Hosoda', 4, 'hosoda'],
                ],
                'Name a Japanese word anime fans use in real life' => [
                    ['Baka', 30, 'idiot'],
                    ['Kawaii', 27, 'cute'],
                    ['Senpai', 16, 'sempai'],
                    ['Nani', 12, 'what'],
                    ['Sugoi', 9, 'amazing'],
                    ['Yamete', 3, 'yamero', 'stop'],
                ],
            ],
        ],
    ];

    public function run(): void
    {
        $now = now();
        $rows = [];

        foreach (self::BOARDS as $category => $byDifficulty) {
            foreach ($byDifficulty as $difficulty => $boards) {
                foreach ($boards as $prompt => $answers) {
                    $ranked = [];

                    foreach ($answers as $index => $answer) {
                        [$label, $points] = $answer;
                        $ranked[] = ['rank' => $index + 1, 'label' => $label, 'points' => $points, 'aliases' => array_slice($answer, 2)];
                    }

                    // upsert() skips Eloquent casts, so encode here.
                    $rows[] = compact('prompt', 'category', 'difficulty') + ['answers' => json_encode($ranked), 'created_at' => $now, 'updated_at' => $now];
                }
            }
        }

        // `is_active` is left out so a re-run keeps boards that were switched off.
        WeebFeudQuestion::upsert($rows, ['prompt'], ['category', 'difficulty', 'answers', 'updated_at']);
    }
}
