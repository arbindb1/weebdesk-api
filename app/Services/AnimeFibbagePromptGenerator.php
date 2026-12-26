<?php

namespace App\Services;

use App\Models\Anime;
use Illuminate\Support\Str;

/**
 * Fill-in-the-blank prompt bank for Anime Fibbage. Every curated entry is a real production/lore fact;
 * `fallback_lies` are plausible decoys used only when a player times out without writing a lie.
 */
class AnimeFibbagePromptGenerator
{
    public const MIN_ROUNDS = 3;

    public const MAX_ROUNDS = 7;

    public const DEFAULT_ROUNDS = 5;

    /**
     * @param  ?list<array<string, mixed>>  $bank  override the curated bank (tests)
     * @return list<array{prompt_id: string, category: string, prompt_text: string, truth: string, fallback_lies: list<string>}>
     */
    public function generate(int $rounds, ?array $bank = null): array
    {
        $rounds = max(self::MIN_ROUNDS, min(self::MAX_ROUNDS, $rounds));
        $pool = $bank ?? self::bank();
        shuffle($pool);
        $deck = array_slice($pool, 0, $rounds);

        // Curated bank is always preferred; the Anime table only tops up a short bank.
        if (count($deck) < $rounds) {
            $deck = array_merge($deck, $this->dynamicPrompts($rounds - count($deck)));
        }

        return array_values($deck);
    }

    /** lowercase, trim, collapse spaces, strip punctuation and leading articles (a/an/the). */
    public static function normalizeAnswer(string $text): string
    {
        $text = mb_strtolower($text);
        $text = preg_replace('/[^\p{L}\p{N}\s]+/u', '', $text) ?? $text;
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);

        return preg_replace('/^(a|an|the)\s+(?=\S)/u', '', $text) ?? $text;
    }

    /** @return list<array{prompt_id: string, category: string, prompt_text: string, truth: string, fallback_lies: list<string>}> */
    private function dynamicPrompts(int $count): array
    {
        $anime = Anime::query()->whereNotNull('studios')->whereNotNull('title')->inRandomOrder()->limit(60)->get()
            ->filter(fn (Anime $a) => ! empty($a->studios[0]));
        $studios = $anime->map(fn (Anime $a) => (string) $a->studios[0])->unique()->values();
        $out = [];
        foreach ($anime as $a) {
            if (count($out) >= $count) {
                break;
            }
            $truth = (string) $a->studios[0];
            $lies = $studios->reject(fn ($s) => self::normalizeAnswer($s) === self::normalizeAnswer($truth))->shuffle()->take(3)->values()->all();
            if (count($lies) < 3) {
                continue;
            }
            $out[] = [
                'prompt_id' => 'dyn-studio-'.$a->id,
                'category' => 'BEHIND THE SCENES',
                'prompt_text' => ($a->title_english ?: $a->title).' was animated by ______.',
                'truth' => $truth,
                'fallback_lies' => $lies,
            ];
        }

        return $out;
    }

    /** @return list<array{prompt_id: string, category: string, prompt_text: string, truth: string, fallback_lies: list<string>}> */
    public static function bank(): array
    {
        $b = 'BEHIND THE SCENES';
        $w = 'WILD LORE';
        $m = 'MANGA FACT';
        $c = 'CREATOR TRIVIA';
        $p = 'PLOT TWIST';

        $rows = [
            [$b, 'Studio Ghibli is named after an Italian word for a hot ______ wind.', 'desert', ['ocean', 'mountain', 'winter']],
            [$b, 'In 2020, Demon Slayer: Mugen Train dethroned ______ as Japan\'s highest-grossing film ever.', 'Spirited Away', ['Your Name', 'Princess Mononoke', 'Titanic']],
            [$b, 'Hayao Miyazaki\'s 2023 film The Boy and the ______ won the 2024 Oscar for Best Animated Feature.', 'Heron', ['Fox', 'Crow', 'Whale']],
            [$b, 'The longest-running animated TV series in the world, airing since 1969, is ______-san.', 'Sazae', ['Doraemon', 'Chibi Maruko', 'Anpan']],
            [$b, 'Attack on Titan\'s first three seasons were animated by Wit Studio, while the final season was made by ______.', 'MAPPA', ['Madhouse', 'Bones', 'Trigger']],
            [$b, 'The jazz band that performed the Cowboy Bebop soundtrack is called The ______.', 'Seatbelts', ['Bounty Hunters', 'Syndicate', 'Red Dragons']],
            [$b, 'Hideaki Anno has said he was struggling with ______ when he conceived Neon Genesis Evangelion.', 'depression', ['stage fright', 'bankruptcy', 'insomnia']],
            [$b, 'The 1988 film Akira is set in Neo-Tokyo in the year ______.', '2019', ['1999', '2045', '2088']],
            [$b, 'The studio that animated Naruto and Bleach is Studio ______.', 'Pierrot', ['Gainax', 'Sunrise', 'Ufotable']],
            [$b, 'The Studio Ghibli logo features the character ______.', 'Totoro', ['Jiji', 'Calcifer', 'No-Face']],
            [$w, 'Doraemon is terrified of mice because one chewed off his ______.', 'ears', ['tail', 'bell', 'pocket']],
            [$w, 'Usagi Tsukino\'s first name in Sailor Moon literally means ______ in Japanese.', 'rabbit', ['princess', 'starlight', 'crescent']],
            [$w, 'Ein, the "data dog" in Cowboy Bebop, is a Pembroke Welsh ______.', 'Corgi', ['Terrier', 'Spaniel', 'Shepherd']],
            [$w, 'Anya Forger\'s favourite food in Spy x Family is ______.', 'peanuts', ['pancakes', 'strawberries', 'ramen']],
            [$w, 'Satoru Gojo\'s famous inherited trait in Jujutsu Kaisen is called the Six ______.', 'Eyes', ['Fingers', 'Paths', 'Gates']],
            [$w, 'The nickname "Deku" was originally Bakugo\'s way of calling Izuku ______.', 'useless', ['tiny', 'cowardly', 'quiet']],
            [$w, 'Denji\'s devil partner in Chainsaw Man is named ______.', 'Pochita', ['Chainy', 'Bonzo', 'Kobeni']],
            [$w, 'Senku Ishigami\'s catchphrase in Dr. Stone is "10 billion ______!"', 'percent', ['volts', 'years', 'atoms']],
            [$w, 'In Death Note, L\'s full name is L ______.', 'Lawliet', ['Lightwood', 'Lockhart', 'Lindbergh']],
            [$w, 'In Code Geass, Lelouch\'s Geass grants him absolute ______.', 'obedience', ['foresight', 'invisibility', 'immortality']],
            [$m, 'Eiichiro Oda holds a Guinness World Record for the most ______ of a comic series published by a single author.', 'copies', ['chapters', 'characters', 'volumes']],
            [$m, 'Before becoming a mangaka, Fullmetal Alchemist\'s Hiromu Arakawa grew up on a ______ farm in Hokkaido.', 'dairy', ['rice', 'potato', 'sheep']],
            [$m, 'Demon Slayer\'s anonymous creator Koyoharu Gotouge draws their self-portrait as a ______.', 'crocodile', ['fox', 'owl', 'tanuki']],
            [$m, 'One-Punch Man began as a ______ by ONE before Yusuke Murata redrew it.', 'webcomic', ['light novel', 'video game', 'radio drama']],
            [$m, 'Yoshihiro Togashi\'s frequent Hunter x Hunter hiatuses are linked to chronic ______ problems.', 'back', ['eyesight', 'wrist', 'hearing']],
            [$m, 'Osamu Tezuka\'s most famous creation, ______ Boy, debuted in 1952.', 'Astro', ['Atom Jr.', 'Cosmo', 'Rocket']],
            [$m, 'Before his debut, Attack on Titan creator Hajime Isayama worked part-time at an ______ cafe.', 'internet', ['anime', 'owl', 'maid']],
            [$m, 'Death Note\'s artwork was drawn by ______.', 'Takeshi Obata', ['Tite Kubo', 'Eiichiro Oda', 'Kentaro Miura']],
            [$c, 'Sailor Moon creator Naoko Takeuchi is married to Hunter x Hunter creator ______.', 'Yoshihiro Togashi', ['Masashi Kishimoto', 'Eiichiro Oda', 'Tite Kubo']],
            [$c, 'Akira Toriyama also designed the characters for the Dragon ______ video game series.', 'Quest', ['Force', 'Saga', 'Hunter']],
            [$c, 'Goku was inspired by Sun Wukong from the classic Chinese novel Journey to the ______.', 'West', ['East', 'Mountain', 'Underworld']],
            [$c, 'Naruto\'s name comes from a ______ topping commonly served on ramen.', 'fish cake', ['seaweed', 'pickled egg', 'bamboo shoot']],
            [$c, 'Dragon Ball\'s Super Saiyan transformation made Goku\'s hair turn ______.', 'golden', ['silver', 'crimson', 'white']],
            [$p, 'In Dragon Ball, Goku first goes Super Saiyan after witnessing the death of ______.', 'Krillin', ['Gohan', 'Bulma', 'Piccolo']],
            [$p, 'In Attack on Titan, the Colossal Titan is secretly ______.', 'Bertolt', ['Reiner', 'Jean', 'Armin']],
            [$p, 'In Fullmetal Alchemist, the Elric brothers lost their bodies trying to resurrect their ______.', 'mother', ['father', 'sister', 'teacher']],
            [$p, 'In Madoka Magica, the veteran magical girl Mami Tomoe is killed in episode ______.', '3', ['1', '7', '12']],
            [$p, 'In Neon Genesis Evangelion, Kaworu Nagisa is revealed to be the final ______.', 'Angel', ['Pilot', 'Clone', 'Commander']],
            [$p, 'In Steins;Gate, the time-travel device is built around a modified ______.', 'microwave', ['refrigerator', 'telephone booth', 'washing machine']],
            [$p, 'One Piece\'s Gomu Gomu no Mi is revealed to be the Hito Hito no Mi, Model: ______.', 'Nika', ['Buddha', 'Sun', 'Joyboy']],
            [$p, 'Itachi Uchiha massacred his clan on secret orders from Konoha\'s ______.', 'elders', ['Hokage', 'Akatsuki', 'ANBU']],
        ];

        return array_map(fn (array $r) => [
            'prompt_id' => Str::slug(mb_substr($r[1], 0, 60)),
            'category' => $r[0],
            'prompt_text' => $r[1],
            'truth' => $r[2],
            'fallback_lies' => $r[3],
        ], $rows);
    }
}
