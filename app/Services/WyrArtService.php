<?php

namespace App\Services;

use App\Models\Anime;
use App\Models\Character;
use App\Models\WyrPrompt;
use Illuminate\Support\Str;

/**
 * Gives Would You Rather options art from the synced catalog, by who or what the option
 * names. Only empty images are filled, and an option naming nobody stays null so the app
 * can show its own fallback. Reads the local database only.
 */
class WyrArtService
{
    /** How an option refers to a character => the names they are synced under. */
    private const CHARACTERS = [
        'Aizen' => ['Sousuke Aizen'], 'Ainz' => ['Ainz Ooal Gown', 'Momonga'], 'Bakugo' => ['Katsuki Bakugou', 'Katsuki Bakugo'],
        'Byakugan' => ['Neji Hyuuga'], 'Dio' => ['Dio Brando'], 'Edward' => ['Edward Elric'], 'Eren' => ['Eren Yeager', 'Eren Jaeger'],
        'Escanor' => ['Escanor'], 'Frieza' => ['Frieza', 'Freeza'], 'Gendo Ikari' => ['Gendou Ikari', 'Gendo Ikari'],
        'Gin Ichimaru' => ['Gin Ichimaru'], 'Gohan' => ['Gohan Son', 'Gohan'], 'Gojo' => ['Satoru Gojou', 'Satoru Gojo'],
        'Gon' => ['Gon Freecss'], 'Guts' => ['Guts'], 'Hisoka' => ['Hisoka Morow', 'Hisoka'], 'Itachi' => ['Itachi Uchiha'],
        'Johan Liebert' => ['Johan Liebert'], 'Kakashi' => ['Kakashi Hatake'], 'Kaneki' => ['Ken Kaneki'],
        'Killua' => ['Killua Zoldyck'], 'Kurama' => ['Kurama'], 'Kurapika' => ['Kurapika'], 'Kyubey' => ['Kyubey'],
        'L' => ['L Lawliet', 'L'], 'Lelouch' => ['Lelouch Lamperouge'], 'Levi' => ['Levi', 'Levi Ackerman'],
        'Light' => ['Light Yagami'], 'Luffy' => ['Monkey D. Luffy', 'Luffy Monkey'], 'Madara' => ['Madara Uchiha'],
        'Makima' => ['Makima'], 'Meliodas' => ['Meliodas'], 'Meruem' => ['Meruem'], 'Midoriya' => ['Izuku Midoriya'],
        'Mikasa' => ['Mikasa Ackerman'], 'Mustang' => ['Roy Mustang'], 'Muzan' => ['Muzan Kibutsuji'],
        'Rimuru' => ['Rimuru Tempest'], 'Saitama' => ['Saitama'], 'Sakura' => ['Sakura Haruno'],
        'Sharingan' => ['Itachi Uchiha'], 'Shigaraki' => ['Tomura Shigaraki'], 'Subaru' => ['Subaru Natsuki'],
        'Sukuna' => ['Ryoumen Sukuna', 'Sukuna'], 'Vegeta' => ['Vegeta'], 'Zoro' => ['Zoro Roronoa', 'Roronoa Zoro'],
    ];

    /** How an option refers to a series without naming it => that series' title. */
    private const SERIES = [
        'Big 3' => 'Naruto', 'Digimon' => 'Digimon Adventure', 'Ghibli' => 'Spirited Away', 'Jinchuriki' => 'Naruto',
        'Konosuba' => 'Kono Subarashii Sekai ni Shukufuku wo!', 'Nen' => 'Hunter x Hunter', 'Pokemon' => 'Pokemon',
        'SAO' => 'Sword Art Online', 'Soul Reaper' => 'Bleach', 'Stand' => "JoJo's Bizarre Adventure",
        'Titan' => 'Attack on Titan', 'Zanpakuto' => 'Bleach',
    ];

    /** @var array<string, ?string> */
    private array $characterArt = [];

    /** @var list<array{id: int, title: string, title_english: ?string, aliases: list<string>, keys: list<string>, members: int}>|null */
    private ?array $series = null;

    public function __construct(private AnimeFranchiseService $franchises) {}

    /** @return int how many images were filled */
    public function fill(): int
    {
        $filled = 0;

        foreach (WyrPrompt::query()->whereNull('image_a_url')->orWhereNull('image_b_url')->get() as $prompt) {
            foreach (['a', 'b'] as $side) {
                if (filled($prompt->getAttribute("image_{$side}_url"))) {
                    continue;
                }

                $url = $this->imageFor((string) $prompt->getAttribute("option_{$side}"));

                if ($url !== null) {
                    $prompt->setAttribute("image_{$side}_url", $url);
                    $filled++;
                }
            }

            $prompt->save();
        }

        return $filled;
    }

    /** A named character's art, else the poster of a named series. */
    public function imageFor(string $option): ?string
    {
        foreach ($this->mentioned(self::CHARACTERS, $option) as $names) {
            foreach ($names as $name) {
                if (($url = $this->character($name)) !== null) {
                    return $url;
                }
            }
        }

        foreach ($this->mentioned(self::SERIES, $option) as $title) {
            if (($url = $this->poster(fn (array $series) => in_array($this->franchises->key($title), $series['keys'], true))) !== null) {
                return $url;
            }
        }

        // A series named outright. Case-sensitive, so a show called "Monster" ignores "monsters".
        return $this->poster(function (array $series) use ($option) {
            foreach (array_filter([$series['title'], $series['title_english']]) as $title) {
                if (mb_strlen($title) >= 5 && str_contains($option, $title)
                    && preg_match('/(?<![\p{L}\p{N}])'.preg_quote($title, '/').'(?![\p{L}\p{N}])/u', $option)) {
                    return true;
                }
            }

            return false;
        });
    }

    /**
     * Values whose keyword appears in the option, in the order they are mentioned.
     *
     * @template TValue
     *
     * @param  array<string, TValue>  $map
     * @return list<TValue>
     */
    private function mentioned(array $map, string $option): array
    {
        $found = [];

        foreach ($map as $keyword => $value) {
            // "L" alone is too common a letter: only the possessive "L's" counts.
            $tail = $keyword === 'L' ? "(?='s)" : '(?![\p{L}\p{N}])';

            if (preg_match('/(?<![\p{L}\p{N}])'.preg_quote((string) $keyword, '/').$tail.'/u', $option, $match, PREG_OFFSET_CAPTURE)) {
                $found[$match[0][1]] = $value;
            }
        }

        ksort($found);

        return array_values($found);
    }

    private function character(string $name): ?string
    {
        // AniList stores "First Last", MyAnimeList "Last, First"; family name order varies too.
        $words = explode(' ', $name);
        $last = array_pop($words);
        $rest = implode(' ', $words);
        $variants = $rest === '' ? [$name] : [$name, "{$last} {$rest}", "{$last}, {$rest}", "{$rest}, {$last}"];

        return $this->characterArt[$name] ??= Character::query()
            ->whereIn('name', $variants)
            ->whereNotNull('image_url')->where('image_url', '!=', '')
            ->orderByDesc('favorites')->orderBy('id')
            ->value('image_url');
    }

    /** @param  callable(array{title: string, title_english: ?string, keys: list<string>}): bool  $matches */
    private function poster(callable $matches): ?string
    {
        $this->series ??= collect($this->franchises->series())->sortByDesc('members')->values()->all();

        foreach ($this->series as $series) {
            if (! $matches($series)) {
                continue;
            }

            $url = Anime::query()->whereKey($series['id'])->value('image_url');

            if (filled($url) && ! Str::contains($url, ['questionmark', 'qm_50', 'apple-touch-icon', '/cover/medium/default.'])) {
                return $url;
            }
        }

        return null;
    }
}
