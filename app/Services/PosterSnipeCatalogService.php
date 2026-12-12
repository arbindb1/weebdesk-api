<?php

namespace App\Services;

use App\Models\Anime;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Search list for Poster Snipe's instant search: every local anime with its
 * other names. Carries nothing that could single out the daily answer.
 */
class PosterSnipeCatalogService
{
    private const CACHE_KEY = 'poster-snipe:catalog';

    private const TTL_SECONDS = 3600;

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

    /** @return list<array{id: int, title: string, aliases: list<string>}> */
    public function all(): array
    {
        // A null result is not cached, so an unsynced database is not remembered as empty.
        return Cache::remember(self::CACHE_KEY, self::TTL_SECONDS, fn () => $this->build() ?: null) ?? [];
    }

    /** @return list<string> */
    public function abbreviations(Anime $anime): array
    {
        $found = [];

        foreach ([$anime->title, $anime->title_english] as $title) {
            $key = preg_replace('/[^\p{L}\p{N}]+/u', '', Str::lower((string) $title)) ?? '';
            $found = [...$found, ...(self::ABBREVIATIONS[$key] ?? [])];
        }

        return array_values(array_unique($found));
    }

    /** @return list<array{id: int, title: string, aliases: list<string>}> */
    private function build(): array
    {
        $entries = [];

        foreach (Anime::query()->orderBy('title')->orderBy('id')->select(['id', 'title', 'title_english', 'aliases'])->cursor() as $anime) {
            $title = (string) $anime->title;
            $names = array_filter([(string) $anime->title_english, ...($anime->aliases ?? []), ...$this->abbreviations($anime)]);

            $entries[] = [
                'id' => (int) $anime->id,
                'title' => $title,
                'aliases' => array_values(array_unique(array_diff($names, [$title]))),
            ];
        }

        return $entries;
    }
}
