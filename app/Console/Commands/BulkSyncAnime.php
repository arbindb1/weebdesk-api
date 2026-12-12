<?php

namespace App\Console\Commands;

use App\Models\Anime;
use App\Models\Character;
use App\Services\RedFlagScorer;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

/**
 * Bulk-populates popular anime and their top characters from AniList, one
 * GraphQL query per 50-anime page. Idempotent (keyed by MAL id) and resumable
 * through --start-page. Character ids are AniList ids shifted by
 * SyncAniListAnime::CHARACTER_ID_OFFSET, matching anime:sync-anilist.
 */
class BulkSyncAnime extends Command
{
    protected $signature = 'anime:bulk-sync
        {--pages=10 : Number of 50-item pages (10 pages = 500 anime)}
        {--characters-per-anime=4 : Top main/supporting characters per anime}
        {--start-page=1 : Page to start from, to resume an interrupted run}';

    protected $description = 'Bulk-sync the most popular anime and their top characters from AniList';

    private const ENDPOINT = 'https://graphql.anilist.co';

    private const PER_PAGE = 50;

    private const PAGE_DELAY_MS = 2200;

    private const MAX_RETRIES = 3;

    private const MAX_ALIASES = 8;

    private const QUERY = <<<'GQL'
    query ($page: Int, $perPage: Int, $charsPerAnime: Int) {
      Page(page: $page, perPage: $perPage) {
        pageInfo { hasNextPage }
        media(type: ANIME, isAdult: false, format_in: [TV, MOVIE], sort: POPULARITY_DESC) {
          id
          idMal
          format
          title { romaji english }
          synonyms
          seasonYear
          episodes
          averageScore
          popularity
          genres
          studios(isMain: true) { nodes { name } }
          coverImage { extraLarge large }
          characters(sort: [ROLE, FAVOURITES_DESC], perPage: $charsPerAnime) {
            edges {
              role
              node { id name { full } image { large } favourites description(asHtml: false) }
            }
          }
        }
      }
    }
    GQL;

    private int $animeCount = 0;

    private int $characterCount = 0;

    private int $skipped = 0;

    private int $failedPages = 0;

    public function handle(RedFlagScorer $scorer): int
    {
        $pages = max(1, (int) $this->option('pages'));
        $chars = max(1, (int) $this->option('characters-per-anime'));
        $start = max(1, (int) $this->option('start-page'));

        $bar = $this->output->createProgressBar($pages);
        $bar->start();

        $lastPage = $start - 1;

        for ($page = $start; $page < $start + $pages; $page++) {
            $data = $this->fetchPage($page, $chars);

            if ($data === null) {
                $this->failedPages++;
                $bar->advance();

                break;
            }

            foreach ($data['media'] ?? [] as $media) {
                $this->syncAnime($media, $scorer);
            }

            $lastPage = $page;
            $bar->advance();

            if (! ($data['pageInfo']['hasNextPage'] ?? false)) {
                break;
            }

            Sleep::for(self::PAGE_DELAY_MS)->milliseconds();
        }

        $bar->finish();
        $this->newLine(2);
        $this->info("Synced {$this->animeCount} anime, {$this->characterCount} characters ({$this->skipped} skipped).");

        if ($this->failedPages > 0) {
            $this->error('Stopped early after repeated failures. Resume with --start-page='.($lastPage + 1));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * POST one page, honouring Retry-After and retrying 429/5xx/connection errors.
     *
     * @return array<string, mixed>|null the `Page` object
     */
    private function fetchPage(int $page, int $chars): ?array
    {
        $variables = ['page' => $page, 'perPage' => self::PER_PAGE, 'charsPerAnime' => $chars];

        for ($attempt = 0; $attempt <= self::MAX_RETRIES; $attempt++) {
            try {
                $response = Http::acceptJson()->timeout(30)
                    ->post(self::ENDPOINT, ['query' => self::QUERY, 'variables' => $variables]);
            } catch (ConnectionException) {
                Sleep::for(5 * ($attempt + 1))->seconds();

                continue;
            }

            if ($response->successful() && is_array($data = $response->json('data.Page'))) {
                // Out of quota: wait out the window before the next request.
                $remaining = $response->header('X-RateLimit-Remaining');
                if ($remaining !== '' && (int) $remaining <= 1) {
                    Sleep::for(60)->seconds();
                }

                return $data;
            }

            if ($response->status() !== 429 && ! $response->serverError()) {
                $this->warn('AniList error '.$response->status());

                return null;
            }

            Sleep::for($this->retryDelay($response, $attempt))->seconds();
        }

        return null;
    }

    private function retryDelay(Response $response, int $attempt): int
    {
        $retryAfter = (int) $response->header('Retry-After');

        return $retryAfter > 0 ? min($retryAfter, 120) : 5 * ($attempt + 1);
    }

    /** @param  array<string, mixed>  $m */
    private function syncAnime(array $m, RedFlagScorer $scorer): void
    {
        $title = $m['title']['romaji'] ?? $m['title']['english'] ?? null;
        $image = $m['coverImage']['extraLarge'] ?? $m['coverImage']['large'] ?? null;

        if (empty($m['idMal']) || blank($title) || ! $this->realImage($image)) {
            $this->skipped++;

            return;
        }

        $fields = array_filter([
            'title' => $title,
            'title_english' => $m['title']['english'] ?? null,
            'image_url' => $image,
            'type' => ($m['format'] ?? null) === 'MOVIE' ? 'Movie' : 'TV',
            'episodes' => $m['episodes'] ?? null,
            'score' => isset($m['averageScore']) ? round($m['averageScore'] / 10, 2) : null,
            'members' => $m['popularity'] ?? null,
            'year' => $m['seasonYear'] ?? null,
            'genres' => $this->strings($m['genres'] ?? null),
            'studios' => $this->strings(array_column($m['studios']['nodes'] ?? [], 'name')),
            'aliases' => $this->aliases($title, $m['title']['english'] ?? null, $m['synonyms'] ?? []),
        ], fn ($value) => $value !== null);

        $anime = Anime::updateOrCreate(['mal_id' => $m['idMal']], $fields);
        $this->animeCount++;

        $top = null;

        foreach ($m['characters']['edges'] ?? [] as $edge) {
            $character = $this->syncCharacter($anime, $edge, $scorer);
            $top ??= $character?->name;
        }

        if (blank($anime->abstract_hint)) {
            $anime->update(['abstract_hint' => $this->fallbackHint($anime, $top)]);
        }
    }

    /** @param  array<string, mixed>  $edge */
    private function syncCharacter(Anime $anime, array $edge, RedFlagScorer $scorer): ?Character
    {
        $node = $edge['node'] ?? [];
        $image = $node['image']['large'] ?? null;

        if (empty($node['id']) || blank($node['name']['full'] ?? null) || ! $this->realImage($image)) {
            $this->skipped++;

            return null;
        }

        $character = Character::firstOrNew(['mal_id' => SyncAniListAnime::CHARACTER_ID_OFFSET + $node['id']]);
        $character->fill([
            'anime_id' => $anime->id,
            'name' => $node['name']['full'],
            'image_url' => $image,
            'role' => isset($edge['role']) ? ucfirst(strtolower($edge['role'])) : $character->role,
            'favorites' => $node['favourites'] ?? 0,
        ]);

        if ($character->tags === null) {
            $character->tags = $scorer->extractTags($node['description'] ?? null);
        }

        $character->save();
        $this->characterCount++;

        return $character;
    }

    /** Vague tier-1 hint built from metadata. Never contains the title. */
    private function fallbackHint(Anime $anime, ?string $topCharacter): string
    {
        $genres = array_slice($anime->genres ?? [], 0, 2);
        $kind = $anime->type === 'Movie' ? 'film' : 'series';
        $parts = [($genres === [] ? 'An' : 'A '.Str::lower(implode('/', $genres))).' '.$kind];

        if ($anime->year) {
            $parts[0] .= " from {$anime->year}";
        }
        if ($anime->studios) {
            $parts[] = "made by {$anime->studios[0]}";
        }
        if ($anime->episodes && $anime->type !== 'Movie') {
            $parts[] = "running {$anime->episodes} episodes";
        }

        $hint = implode(', ', $parts).'.';

        $titleWords = preg_split('/[^\p{L}\p{N}]+/u', Str::lower($anime->title.' '.$anime->title_english)) ?: [];
        $leaks = $topCharacter !== null && array_filter(
            $titleWords,
            fn (string $word) => mb_strlen($word) >= 4 && str_contains(Str::lower($topCharacter), $word),
        ) !== [];

        return $topCharacter !== null && ! $leaks ? "{$hint} Starring {$topCharacter}." : $hint;
    }

    /** @return list<string>|null */
    private function aliases(string $title, ?string $english, mixed $synonyms): ?array
    {
        $aliases = [];
        $seen = [Str::lower($title)];

        foreach ([$english, ...(is_array($synonyms) ? $synonyms : [])] as $name) {
            $name = is_string($name) ? trim($name) : '';
            $key = Str::lower($name);

            // Latin-script, short enough to type, and not already the main title.
            if ($name === '' || mb_strlen($name) > 60 || ! preg_match('/[A-Za-z0-9]/', $name) || in_array($key, $seen, true)) {
                continue;
            }

            $seen[] = $key;
            $aliases[] = $name;
        }

        return $aliases === [] ? null : array_slice($aliases, 0, self::MAX_ALIASES);
    }

    private function realImage(mixed $url): bool
    {
        return is_string($url) && $url !== '' && ! str_contains($url, 'default.') && ! str_contains($url, 'placeholder');
    }

    /** @return list<string>|null */
    private function strings(mixed $values): ?array
    {
        if (! is_array($values)) {
            return null;
        }

        $strings = array_values(array_unique(array_filter(
            array_map(fn ($v) => is_string($v) ? trim($v) : '', $values),
            fn (string $v) => $v !== '',
        )));

        return $strings === [] ? null : $strings;
    }
}
