<?php

namespace App\Services;

use App\Models\Anime;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Groups seasons, parts, movies, specials and OVAs under one series, by title.
 *
 * Markers such as "Season 2" or "The Movie" are always stripped. Subtitles, trailing
 * numerals and longer movie names are only folded in when the shorter name is itself a
 * known series, so "Mob Psycho 100" or "Dragon Ball Z" are left alone.
 */
class AnimeFranchiseService
{
    private const CACHE_KEY = 'anime:franchises';

    private const TTL_SECONDS = 3600;

    private const SEASON_WORDS = 'second|third|fourth|fifth|sixth|seventh|eighth';

    /** Formats whose longer names ("Spy x Family Code: White") may be folded into a series. */
    private const SIDE_FORMATS = ['movie', 'ova', 'ona', 'special'];

    /** Fan abbreviations, keyed by a title with everything but letters and digits removed. */
    private const ABBREVIATIONS = [
        'attackontitan' => ['AoT', 'SnK'],
        'shingekinokyojin' => ['AoT', 'SnK'],
        'bokunoheroacademia' => ['BNHA', 'MHA'],
        'myheroacademia' => ['MHA', 'BNHA'],
        'chainsawman' => ['CSM'],
        'deathnote' => ['DN'],
        'demonslayerkimetsunoyaiba' => ['KnY'],
        'kimetsunoyaiba' => ['KnY'],
        'dragonballz' => ['DBZ'],
        'fullmetalalchemistbrotherhood' => ['FMAB'],
        'hunterxhunter' => ['HxH'],
        'hunterxhunter2011' => ['HxH'],
        'jojonokimyounabouken' => ['JJBA'],
        'jojosbizarreadventure' => ['JJBA'],
        'jujutsukaisen' => ['JJK'],
        'mobpsycho100' => ['MP100'],
        'neongenesisevangelion' => ['NGE', 'Eva'],
        'onepunchman' => ['OPM'],
        'swordartonline' => ['SAO'],
        'tokyoghoul' => ['TG'],
    ];

    /**
     * One entry per series, in title order. `id` is the canonical anime.
     *
     * @return list<array{id: int, title: string, title_english: ?string, aliases: list<string>, keys: list<string>, members: int}>
     */
    public function series(): array
    {
        return array_values($this->index()['series']);
    }

    /** Whether the guess names the series this anime belongs to. */
    public function sameFranchise(Anime $anime, string $guess): bool
    {
        $index = $this->index();
        $id = $index['of'][(int) $anime->id] ?? null;

        if ($id === null) {
            return false;
        }

        $keys = array_filter([$this->key($guess), $this->key($this->strip($guess))]);

        return array_intersect($keys, $index['series'][$id]['keys']) !== [];
    }

    /** @return list<string> */
    public function abbreviations(Anime $anime): array
    {
        $found = [];

        foreach ([$anime->title, $anime->title_english] as $title) {
            $found = [...$found, ...(self::ABBREVIATIONS[$this->key((string) $title)] ?? [])];
        }

        return array_values(array_unique($found));
    }

    /** Lowercase letters and digits only; "×" counts as "x" so "SPY×FAMILY" can be typed. */
    public function key(string $name): string
    {
        return preg_replace('/[^\p{L}\p{N}]+/u', '', Str::lower(str_replace('×', 'x', $name))) ?? '';
    }

    /** Drops season, part and format markers, keeping the rest of the name as written. */
    public function strip(string $title): string
    {
        $patterns = [
            '/^(gekijouban|eiga)\s+/iu',
            '/\s*\((tv|ova|ona|movie|\d{4})\)$/iu',
            '/[\s:\-–]*\b(the\s+)?final\s+season\b.*$/iu',
            '/[\s:\-–]*\b(\d+(st|nd|rd|th)|'.self::SEASON_WORDS.')\s+season\b.*$/iu',
            '/[\s:\-–]*\b(season|part|cour)\s+(\d+|[ivx]+)\b.*$/iu',
            '/[\s:\-–]*\b(the\s+)?movie\b.*$/iu',
            '/[\s:\-–]+(ova|oad|ona|specials?)(\s+\d+)?$/iu',
        ];

        $current = Str::squish($title);

        do {
            $before = $current;

            foreach ($patterns as $pattern) {
                $next = trim(preg_replace($pattern, '', $current) ?? $current, " \t:-–");
                // A name made of nothing but a marker is kept as it is.
                $current = $next === '' ? $current : $next;
            }
        } while ($current !== $before);

        return $current;
    }

    /** @return array{series: array<int, array{id: int, title: string, title_english: ?string, aliases: list<string>, keys: list<string>, members: int}>, of: array<int, int>} */
    private function index(): array
    {
        // A null result is not cached, so an unsynced database is not remembered as empty.
        $cached = Cache::remember(self::CACHE_KEY, self::TTL_SECONDS, function () {
            $built = $this->build();

            return $built['series'] === [] ? null : $built;
        });

        return $cached ?? ['series' => [], 'of' => []];
    }

    /** @return array{series: array<int, array{id: int, title: string, title_english: ?string, aliases: list<string>, keys: list<string>, members: int}>, of: array<int, int>} */
    private function build(): array
    {
        $rows = [];
        $parent = [];
        $bases = [];

        $find = function (int $id) use (&$parent): int {
            while ($parent[$id] !== $id) {
                $id = $parent[$id] = $parent[$parent[$id]];
            }

            return $id;
        };
        $union = function (int $a, int $b) use (&$parent, $find): void {
            $parent[$find($a)] = $find($b);
        };

        $columns = ['id', 'title', 'title_english', 'aliases', 'type', 'members', 'popularity'];

        foreach (Anime::query()->select($columns)->orderBy('title')->orderBy('id')->cursor() as $anime) {
            $id = (int) $anime->id;
            $names = array_values(array_filter([(string) $anime->title, (string) $anime->title_english]));
            $stripped = array_map($this->strip(...), $names);

            $rows[$id] = [
                'anime' => $anime,
                'stripped' => $stripped,
                'derived' => $stripped !== array_map(Str::squish(...), $names),
            ];
            $parent[$id] = $id;

            foreach ($stripped as $name) {
                $key = $this->key($name);

                if ($key === '') {
                    continue;
                }

                isset($bases[$key]) ? $union($id, $bases[$key]) : $bases[$key] = $id;
            }
        }

        foreach ($rows as $id => $row) {
            foreach ($row['stripped'] as $name) {
                $base = $this->shorterSeries($name, (string) $row['anime']->type, $bases);

                if ($base !== null) {
                    $rows[$id]['derived'] = true;
                    $union($id, $base);
                }
            }
        }

        $groups = [];
        foreach (array_keys($rows) as $id) {
            $groups[$find($id)][] = $id;
        }

        $series = [];
        $of = [];

        foreach ($groups as $members) {
            $entry = $this->entry($members, $rows);
            $series[$entry['id']] = $entry;

            foreach ($members as $id) {
                $of[$id] = $entry['id'];
            }
        }

        uasort($series, fn (array $a, array $b) => [$a['title'], $a['id']] <=> [$b['title'], $b['id']]);

        return ['series' => $series, 'of' => $of];
    }

    /**
     * The known series this name extends, by subtitle, numeral or (movies etc.) extra words.
     *
     * @param  array<string, int>  $bases
     */
    private function shorterSeries(string $name, string $type, array $bases): ?int
    {
        $own = $this->key($name);
        $candidates = [];

        $parts = preg_split('/(:\s+|\s+[\-–]\s+)/u', $name) ?: [];
        for ($i = count($parts) - 1; $i > 0; $i--) {
            $candidates[] = implode(' ', array_slice($parts, 0, $i));
        }

        $candidates[] = preg_replace('/\s+(0|[2-9]|1\d|ii|iii|iv|v|vi|vii|viii|ix)$/iu', '', $name) ?? $name;

        if (in_array(Str::lower($type), self::SIDE_FORMATS, true)) {
            $words = explode(' ', $name);
            for ($i = count($words) - 1; $i >= 1; $i--) {
                $prefix = implode(' ', array_slice($words, 0, $i));

                // At least two words ("SPY×FAMILY" is three): one-word names are too easily a coincidence.
                if (preg_match_all('/[\p{L}\p{N}]+/u', str_replace('×', ' x ', $prefix)) >= 2) {
                    $candidates[] = $prefix;
                }
            }
        }

        foreach ($candidates as $candidate) {
            $key = $this->key($candidate);

            if ($key !== $own && isset($bases[$key])) {
                return $bases[$key];
            }
        }

        return null;
    }

    /**
     * @param  list<int>  $members
     * @param  array<int, array{anime: Anime, stripped: list<string>, derived: bool}>  $rows
     * @return array{id: int, title: string, title_english: ?string, aliases: list<string>, keys: list<string>, members: int}
     */
    private function entry(array $members, array $rows): array
    {
        // TV before other formats, the unsuffixed entry before sequels, then the most listed.
        usort($members, function (int $a, int $b) use ($rows) {
            $rank = fn (int $id) => [
                Str::lower((string) $rows[$id]['anime']->type) === 'tv' ? 0 : 1,
                $rows[$id]['derived'] ? 1 : 0,
                -(int) $rows[$id]['anime']->members,
                $rows[$id]['anime']->popularity ?: PHP_INT_MAX,
                $id,
            ];

            return $rank($a) <=> $rank($b);
        });

        $canonical = $rows[$members[0]]['anime'];
        $title = $this->strip((string) $canonical->title);
        $english = filled($canonical->title_english) ? $this->strip((string) $canonical->title_english) : null;

        $names = [];
        $keys = [];
        $listed = 0;

        foreach ($members as $id) {
            $anime = $rows[$id]['anime'];
            $listed = max($listed, (int) $anime->members);
            $own = array_filter([(string) $anime->title, (string) $anime->title_english]);

            array_push($names, ...array_values($own), ...($anime->aliases ?? []), ...$this->abbreviations($anime));

            foreach ([...$own, ...$rows[$id]['stripped']] as $name) {
                $keys[] = $this->key($name);
            }
        }

        array_unshift($names, ...array_filter([$english]));

        foreach ([$title, ...$names] as $name) {
            if (str_contains($name, '×')) {
                $names[] = Str::squish(str_replace('×', ' x ', $name));
            }
        }

        return [
            'id' => (int) $canonical->id,
            'title' => $title,
            'title_english' => $english,
            'aliases' => array_values(array_unique(array_diff($names, [$title]))),
            'keys' => array_values(array_unique(array_filter($keys))),
            'members' => $listed,
        ];
    }
}
