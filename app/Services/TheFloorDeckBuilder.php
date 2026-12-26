<?php

namespace App\Services;

use App\Models\Anime;
use Illuminate\Support\Str;

/**
 * Builds the shuffled poster deck for The Floor. Category `auto` picks a random themed subset (genre, era,
 * top rated) with >= MIN_THEME poster-backed anime, else the whole catalog. 503 when < MIN_CATALOG anime qualify.
 */
class TheFloorDeckBuilder
{
    public const DECK_SIZE = 40;

    public const MIN_CATALOG = 10;

    public const MIN_THEME = 25;

    public function __construct(private readonly AnimeChainHelper $helper) {}

    /**
     * @return array{category: array{slug: string, label: string}, deck: list<array<string, mixed>>}
     */
    public function build(string $requested = 'auto'): array
    {
        /** @var array<int, Anime> $valid */
        $valid = [];
        foreach (Anime::query()->select('id', 'title', 'title_english', 'aliases', 'image_url', 'genres', 'year', 'score')
            ->whereNotNull('image_url')->where('image_url', '!=', '')->cursor() as $anime) {
            if ($this->helper->displayTitle($anime) !== null || $this->helper->key((string) $anime->title) !== '') {
                $valid[$anime->id] = $anime;
            }
        }
        if (count($valid) < self::MIN_CATALOG) {
            abort(503, 'Not enough anime posters are available to start The Floor.');
        }

        $buckets = $this->buckets($valid);
        $all = ['slug' => 'all', 'label' => 'All Anime'];
        $category = $all;
        $ids = array_keys($valid);

        $requested = Str::lower(trim($requested));
        if ($requested !== 'all') {
            if (isset($buckets[$requested]) && count($buckets[$requested]['ids']) >= self::MIN_CATALOG) {
                $category = ['slug' => $requested, 'label' => $buckets[$requested]['label']];
                $ids = $buckets[$requested]['ids'];
            } else {
                $themed = array_filter($buckets, fn ($b) => count($b['ids']) >= self::MIN_THEME);
                if ($themed !== []) {
                    $slug = array_rand($themed);
                    $category = ['slug' => (string) $slug, 'label' => $themed[$slug]['label']];
                    $ids = $themed[$slug]['ids'];
                }
            }
        }

        shuffle($ids);
        $deck = [];
        foreach (array_slice($ids, 0, self::DECK_SIZE) as $i => $id) {
            $anime = $valid[$id];
            $deck[] = [
                'index' => $i,
                'anime_id' => $anime->id,
                'image_url' => $anime->image_url,
                'display_title' => $this->helper->displayTitle($anime) ?? $anime->title,
                'accepted_titles' => array_values(array_unique(array_map(
                    fn (string $t) => $this->helper->key($t), $this->helper->titlesFor($anime),
                ))),
            ];
        }

        return ['category' => $category, 'deck' => $deck];
    }

    /**
     * @param  array<int, Anime>  $valid
     * @return array<string, array{label: string, ids: list<int>}>
     */
    private function buckets(array $valid): array
    {
        $b = [];
        $add = function (string $slug, string $label, int $id) use (&$b) {
            $b[$slug]['label'] = $label;
            $b[$slug]['ids'][] = $id;
        };
        foreach ($valid as $id => $a) {
            foreach (array_unique($a->genres ?? []) as $genre) {
                if (is_string($genre) && ($slug = Str::slug($genre)) !== '') {
                    $add($slug, "{$genre} Anime", $id);
                }
            }
            $year = (int) $a->year;
            if ($year >= 2020) {
                $add('2020s', '2020s Anime', $id);
            } elseif ($year >= 2010) {
                $add('2010s', '2010s Anime', $id);
            } elseif ($year >= 2000) {
                $add('2000s', '2000s Anime', $id);
            }
            if ($a->score !== null && (float) $a->score >= 8.0) {
                $add('top-rated', 'Top Rated', $id);
            }
        }

        return $b;
    }
}
