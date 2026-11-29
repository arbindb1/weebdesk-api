<?php

namespace App\Console\Commands;

use App\Models\Anime;
use App\Models\Character;
use App\Services\RedFlagScorer;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;

/**
 * Fallback for anime:sync when Jikan is unreachable. Pulls the same data from
 * AniList GraphQL, keyed by MAL id so a later Jikan sync updates the same rows.
 *
 * Differences from Jikan: score is AniList's averageScore / 10, members is
 * AniList's popularity (list count), and character ids are AniList ids shifted
 * by CHARACTER_ID_OFFSET so they never collide with MAL character ids.
 */
class SyncAniListAnime extends Command
{
    protected $signature = 'anime:sync-anilist
        {--year=2026 : Season year}
        {--season=fall : winter|spring|summer|fall}
        {--top=200 : How many top-rated anime to sync}
        {--characters=5 : Characters to sync per anime (0 to skip)}
        {--delay=2100 : Milliseconds between AniList requests}';

    protected $description = 'Sync a season plus top anime and characters from AniList (Jikan fallback)';

    public const CHARACTER_ID_OFFSET = 100_000_000;

    private const ENDPOINT = 'https://graphql.anilist.co';

    private const PER_PAGE = 25;

    private const QUERY = <<<'GQL'
    query ($page: Int, $perPage: Int, $sort: [MediaSort], $season: MediaSeason, $seasonYear: Int, $chars: Int) {
      Page(page: $page, perPage: $perPage) {
        pageInfo { hasNextPage }
        media(type: ANIME, isAdult: false, sort: $sort, season: $season, seasonYear: $seasonYear) {
          idMal
          title { romaji english }
          coverImage { extraLarge large }
          format
          episodes
          averageScore
          popularity
          favourites
          season
          seasonYear
          genres
          studios(isMain: true) { nodes { name } }
          rankings { rank type allTime }
          characters(sort: FAVOURITES_DESC, perPage: $chars) {
            edges {
              role
              node { id name { full } image { large } favourites description }
            }
          }
        }
      }
    }
    GQL;

    /** @var array{fetched: int, upserted: int, skipped: int, failed: int} */
    private array $counts = ['fetched' => 0, 'upserted' => 0, 'skipped' => 0, 'failed' => 0];

    private int $succeededRequests = 0;

    public function handle(RedFlagScorer $scorer): int
    {
        $chars = max(0, (int) $this->option('characters'));

        $this->info('Syncing season...');
        $this->syncPages(
            ['sort' => ['POPULARITY_DESC'], 'season' => strtoupper((string) $this->option('season')), 'seasonYear' => (int) $this->option('year')],
            PHP_INT_MAX,
            ['is_seasonal' => true],
            $chars,
            $scorer,
        );

        $this->info('Syncing top anime...');
        $this->syncPages(['sort' => ['SCORE_DESC']], (int) $this->option('top'), ['is_top' => true], $chars, $scorer);

        $this->table(array_keys($this->counts), [$this->counts]);

        if ($this->succeededRequests === 0) {
            Log::error('anime:sync-anilist failed: AniList unreachable', $this->counts);
            $this->error('AniList was unreachable; no records were changed.');

            return self::FAILURE;
        }

        Log::info('anime:sync-anilist finished', $this->counts);
        $this->info('Done.');

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<string, bool>  $flags
     */
    private function syncPages(array $filters, int $limit, array $flags, int $chars, RedFlagScorer $scorer): void
    {
        $synced = 0;

        for ($page = 1; $synced < $limit; $page++) {
            $data = $this->query($filters + ['page' => $page, 'perPage' => self::PER_PAGE, 'chars' => max(1, $chars)]);
            if ($data === null) {
                return;
            }

            foreach ($data['media'] ?? [] as $media) {
                if ($synced >= $limit) {
                    break;
                }
                $anime = $this->upsertAnime($media, $flags);
                if ($anime === null) {
                    continue;
                }
                $synced++;
                if ($chars > 0) {
                    $this->upsertCharacters($anime, $media['characters']['edges'] ?? [], $scorer);
                }
            }

            if (! ($data['pageInfo']['hasNextPage'] ?? false)) {
                return;
            }
        }
    }

    /**
     * @param  array<string, mixed>  $m
     * @param  array<string, bool>  $flags
     */
    private function upsertAnime(array $m, array $flags): ?Anime
    {
        $this->counts['fetched']++;

        $title = $m['title']['romaji'] ?? $m['title']['english'] ?? null;
        if (empty($m['idMal']) || blank($title)) {
            $this->counts['skipped']++;

            return null;
        }

        $rankings = collect($m['rankings'] ?? [])->where('allTime', true);

        $anime = Anime::updateOrCreate(['mal_id' => $m['idMal']], $this->withoutNulls([
            'title' => $title,
            'title_english' => $m['title']['english'] ?? null,
            'image_url' => $m['coverImage']['extraLarge'] ?? $m['coverImage']['large'] ?? null,
            'type' => $this->format($m['format'] ?? null),
            'episodes' => $m['episodes'] ?? null,
            'score' => isset($m['averageScore']) ? round($m['averageScore'] / 10, 2) : null,
            'rank' => $rankings->firstWhere('type', 'RATED')['rank'] ?? null,
            'popularity' => $rankings->firstWhere('type', 'POPULAR')['rank'] ?? null,
            'members' => $m['popularity'] ?? null,
            'favorites' => $m['favourites'] ?? null,
            'season' => isset($m['season']) ? strtolower($m['season']) : null,
            'year' => $m['seasonYear'] ?? null,
            'genres' => $this->strings($m['genres'] ?? null),
            'studios' => $this->strings(array_column($m['studios']['nodes'] ?? [], 'name')),
        ]) + $flags);

        $this->counts['upserted']++;

        return $anime;
    }

    /** @param  array<int, array<string, mixed>>  $edges */
    private function upsertCharacters(Anime $anime, array $edges, RedFlagScorer $scorer): void
    {
        foreach ($edges as $edge) {
            $this->counts['fetched']++;
            $node = $edge['node'] ?? [];

            if (empty($node['id']) || blank($node['name']['full'] ?? null)) {
                $this->counts['skipped']++;

                continue;
            }

            $character = Character::firstOrNew(['mal_id' => self::CHARACTER_ID_OFFSET + $node['id']]);
            $character->fill(['anime_id' => $anime->id] + $this->withoutNulls([
                'name' => $node['name']['full'],
                'image_url' => $node['image']['large'] ?? null,
                'role' => isset($edge['role']) ? ucfirst(strtolower($edge['role'])) : null,
                'favorites' => $node['favourites'] ?? null,
            ]));

            if ($character->tags === null) {
                $character->tags = $scorer->extractTags($node['description'] ?? null);
            }

            $character->save();
            $this->counts['upserted']++;
        }
    }

    private function format(?string $format): ?string
    {
        return match ($format) {
            null => null,
            'TV', 'OVA', 'ONA' => $format,
            'TV_SHORT' => 'TV',
            'MOVIE' => 'Movie',
            'SPECIAL' => 'Special',
            'MUSIC' => 'Music',
            default => ucfirst(strtolower($format)),
        };
    }

    /**
     * POST the GraphQL query, retrying 429/5xx/connection errors a few times.
     *
     * @param  array<string, mixed>  $variables
     * @return array<string, mixed>|null the `Page` object
     */
    private function query(array $variables): ?array
    {
        $delay = (int) $this->option('delay');

        foreach ([0, 5, 15, 30] as $backoff) {
            Sleep::for($delay + $backoff * 1000)->milliseconds();

            try {
                $response = Http::acceptJson()->timeout(30)
                    ->post(self::ENDPOINT, ['query' => self::QUERY, 'variables' => $variables]);
            } catch (ConnectionException) {
                continue;
            }

            if ($response->successful() && is_array($page = $response->json('data.Page'))) {
                $this->succeededRequests++;

                return $page;
            }

            if ($response->status() !== 429 && ! $response->serverError()) {
                $this->warn('AniList error '.$response->status().': '.$response->body());
                break;
            }
        }

        $this->counts['failed']++;

        return null;
    }

    /**
     * A clean string list, or null when missing or empty so it never blanks stored data.
     *
     * @return list<string>|null
     */
    private function strings(mixed $values): ?array
    {
        if (! is_array($values)) {
            return null;
        }

        $strings = [];
        foreach ($values as $value) {
            $value = is_string($value) ? trim($value) : '';
            if ($value !== '' && ! in_array($value, $strings, true)) {
                $strings[] = $value;
            }
        }

        return $strings === [] ? null : $strings;
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function withoutNulls(array $fields): array
    {
        return array_filter($fields, fn ($value) => $value !== null);
    }
}
