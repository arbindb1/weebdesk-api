<?php

namespace App\Console\Commands;

use App\Models\Anime;
use App\Models\Character;
use App\Services\RedFlagScorer;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;

class SyncSeasonalAnime extends Command
{
    protected $signature = 'anime:sync
        {--year=2026 : Season year}
        {--season=fall : winter|spring|summer|fall}
        {--top=200 : How many top-ranked anime to sync}
        {--characters=5 : Characters to sync per anime (0 to skip)}
        {--delay=1100 : Milliseconds to wait between Jikan requests (Jikan allows 60/min)}';

    protected $description = 'Sync a Jikan v4 season plus the top anime and their characters into the database';

    /** Seconds to wait before each retry of a 429/5xx without Retry-After; then give up. */
    private const BACKOFF_SECONDS = [2, 4, 8, 16, 32];

    /** Upper bound on a server-provided Retry-After, in seconds. */
    private const MAX_RETRY_AFTER = 120;

    /** @var array{fetched: int, upserted: int, skipped: int, failed: int} */
    private array $counts = ['fetched' => 0, 'upserted' => 0, 'skipped' => 0, 'failed' => 0];

    /** Requests that returned usable JSON. */
    private int $succeededRequests = 0;

    public function handle(RedFlagScorer $scorer): int
    {
        $this->info('Syncing season...');
        $seasonal = $this->syncSeason();

        $this->info('Syncing top anime...');
        $top = $this->syncTop((int) $this->option('top'));

        $perAnime = (int) $this->option('characters');
        if ($perAnime > 0) {
            $this->info('Syncing characters...');
            $ids = $seasonal->merge($top)->unique();
            $this->withProgressBar($ids, fn (int $malId) => $this->syncCharacters($malId, $perAnime, $scorer));
            $this->newLine();
        }

        $this->table(array_keys($this->counts), [$this->counts]);

        // Nothing came back at all: report failure so a scheduler can alert on it.
        if ($this->succeededRequests === 0) {
            Log::error('anime:sync failed: Jikan unreachable', $this->counts);
            $this->error('Jikan was unreachable; no records were changed.');

            return self::FAILURE;
        }

        Log::info('anime:sync finished', $this->counts);
        $this->info('Done.');

        return self::SUCCESS;
    }

    /** @return Collection<int, int> mal_ids */
    private function syncSeason(): Collection
    {
        $ids = collect();
        $page = 1;

        do {
            $json = $this->get(sprintf('seasons/%d/%s', $this->option('year'), $this->option('season')), ['page' => $page]);
            foreach ($json['data'] ?? [] as $item) {
                if ($anime = $this->upsertAnime($item, ['is_seasonal' => true])) {
                    $ids->push($anime->mal_id);
                }
            }
            $page++;
        } while ($json && ($json['pagination']['has_next_page'] ?? false));

        return $ids;
    }

    /** @return Collection<int, int> mal_ids */
    private function syncTop(int $limit): Collection
    {
        $ids = collect();
        $page = 1;

        while ($ids->count() < $limit) {
            $json = $this->get('top/anime', ['page' => $page, 'limit' => 25]);
            foreach ($json['data'] ?? [] as $item) {
                if ($ids->count() >= $limit) {
                    break;
                }
                if ($anime = $this->upsertAnime($item, ['is_top' => true])) {
                    $ids->push($anime->mal_id);
                }
            }
            if (! $json || ! ($json['pagination']['has_next_page'] ?? false)) {
                break;
            }
            $page++;
        }

        return $ids;
    }

    /**
     * Insert or update by mal_id. Only non-null upstream fields are written, so a
     * partial payload never blanks data we already have.
     *
     * @param  array<string, mixed>  $item
     * @param  array<string, mixed>  $extra
     */
    private function upsertAnime(array $item, array $extra): ?Anime
    {
        $this->counts['fetched']++;

        if (empty($item['mal_id']) || blank($item['title'] ?? null)) {
            $this->counts['skipped']++;

            return null;
        }

        $anime = Anime::updateOrCreate(['mal_id' => $item['mal_id']], $this->withoutNulls([
            'title' => $item['title'],
            'title_english' => $item['title_english'] ?? null,
            'image_url' => $item['images']['jpg']['large_image_url'] ?? $item['images']['jpg']['image_url'] ?? null,
            'type' => $item['type'] ?? null,
            'episodes' => $item['episodes'] ?? null,
            'score' => $item['score'] ?? null,
            'rank' => $item['rank'] ?? null,
            'popularity' => $item['popularity'] ?? null,
            'members' => $item['members'] ?? null,
            'favorites' => $item['favorites'] ?? null,
            'season' => $item['season'] ?? null,
            'year' => $item['year'] ?? null,
            'genres' => $this->names($item['genres'] ?? null),
            'studios' => $this->names($item['studios'] ?? null),
        ]) + $extra);

        $this->counts['upserted']++;

        return $anime;
    }

    private function syncCharacters(int $animeMalId, int $limit, RedFlagScorer $scorer): void
    {
        $anime = Anime::where('mal_id', $animeMalId)->first();
        $json = $anime ? $this->get("anime/{$animeMalId}/characters") : null;

        if (! $anime || ! $json) {
            return;
        }

        $entries = collect($json['data'] ?? [])
            ->sortByDesc('favorites')
            ->take($limit);

        foreach ($entries as $entry) {
            $this->counts['fetched']++;
            $c = $entry['character'] ?? [];

            if (empty($c['mal_id']) || blank($c['name'] ?? null)) {
                $this->counts['skipped']++;

                continue;
            }

            $character = Character::firstOrNew(['mal_id' => $c['mal_id']]);

            $character->fill(['anime_id' => $anime->id] + $this->withoutNulls([
                'name' => $c['name'],
                'image_url' => $c['images']['jpg']['image_url'] ?? null,
                'role' => $entry['role'] ?? null,
                'favorites' => $entry['favorites'] ?? null,
            ]));

            // Tags need the character bio, which is a separate request. Fetch once.
            if ($character->tags === null) {
                $detail = $this->get("characters/{$c['mal_id']}");
                if ($detail) {
                    $character->tags = $scorer->extractTags($detail['data']['about'] ?? null);
                }
            }

            $character->save();
            $this->counts['upserted']++;
        }
    }

    /**
     * Names from a Jikan entity list ([{mal_id, name, ...}]). Null when missing or
     * empty, so a partial payload never blanks a stored list.
     *
     * @return list<string>|null
     */
    private function names(mixed $entities): ?array
    {
        if (! is_array($entities)) {
            return null;
        }

        $names = [];
        foreach ($entities as $entity) {
            $name = is_array($entity) && is_string($entity['name'] ?? null) ? trim($entity['name']) : '';
            if ($name !== '' && ! in_array($name, $names, true)) {
                $names[] = $name;
            }
        }

        return $names === [] ? null : $names;
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function withoutNulls(array $fields): array
    {
        return array_filter($fields, fn ($value) => $value !== null);
    }

    /**
     * GET from Jikan, pacing requests and retrying 429/5xx/connection errors.
     * 429 honors Retry-After; otherwise back off exponentially with jitter, then give up.
     *
     * @param  array<string, int>  $query
     * @return array{data?: array<array-key, mixed>, pagination?: array{has_next_page?: bool}}|null
     */
    private function get(string $path, array $query = []): ?array
    {
        $delay = (int) $this->option('delay');

        for ($attempt = 0; ; $attempt++) {
            if ($delay > 0) {
                Sleep::for($delay)->milliseconds();
            }

            $response = $this->send($path, $query);

            if ($response?->successful() && is_array($json = $response->json())) {
                $this->succeededRequests++;

                return $json;
            }

            $retryable = $response === null || $response->status() === 429 || $response->serverError();

            if (! $retryable || $attempt >= count(self::BACKOFF_SECONDS)) {
                $this->counts['failed']++;
                $this->warn(sprintf('Request failed (%s): %s', $response?->status() ?? 'connection error', $path));

                return null;
            }

            $wait = $this->retryAfterSeconds($response) ?? self::BACKOFF_SECONDS[$attempt] + random_int(0, 1000) / 1000;
            Sleep::for((int) round($wait * 1000))->milliseconds();
        }
    }

    /** @param  array<string, int>  $query */
    private function send(string $path, array $query): ?Response
    {
        try {
            return Http::baseUrl(config('services.jikan.base_url', 'https://api.jikan.moe/v4'))
                ->acceptJson()
                ->timeout(20)
                ->get($path, $query);
        } catch (ConnectionException) {
            return null;
        }
    }

    /** Retry-After as seconds (delta or HTTP date), or null when absent or unparseable. */
    private function retryAfterSeconds(?Response $response): ?float
    {
        $header = trim($response?->header('Retry-After') ?? '');

        if ($header === '') {
            return null;
        }

        if (is_numeric($header)) {
            $seconds = (float) $header;
        } else {
            try {
                $seconds = (float) Carbon::now()->diffInSeconds(Carbon::parse($header), false);
            } catch (\Throwable) {
                return null;
            }
        }

        return min(max($seconds, 0.0), self::MAX_RETRY_AFTER);
    }
}
