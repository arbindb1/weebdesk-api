<?php

namespace App\Console\Commands;

use App\Models\Anime;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;

/**
 * Looks up each pool anime's first opening on AnimeThemes by MAL id and stores
 * the audio file URL. The app plays the first 1s/2s/4s of that file.
 */
class SyncAnimeThemes extends Command
{
    protected $signature = 'anime:sync-themes
        {--pool=is_top : Anime flag column to sync (is_top|is_seasonal)}
        {--limit=0 : Max anime to look up this run (0 = all)}
        {--refresh : Re-check anime that already have a theme}
        {--delay=800 : Milliseconds between AnimeThemes requests (limit 90/min)}';

    protected $description = 'Store each anime\'s opening-theme audio URL from AnimeThemes';

    /** @var array{checked: int, found: int, missing: int, failed: int} */
    private array $counts = ['checked' => 0, 'found' => 0, 'missing' => 0, 'failed' => 0];

    public function handle(): int
    {
        $pool = in_array($this->option('pool'), ['is_top', 'is_seasonal'], true) ? $this->option('pool') : 'is_top';

        $query = Anime::query()->where($pool, true)->orderBy('id');
        if (! $this->option('refresh')) {
            $query->whereNull('theme_audio_url');
        }
        if (($limit = (int) $this->option('limit')) > 0) {
            $query->limit($limit);
        }

        $this->withProgressBar($query->get(), fn (Anime $anime) => $this->sync($anime));
        $this->newLine();
        $this->table(array_keys($this->counts), [$this->counts]);

        if ($this->counts['checked'] > 0 && $this->counts['failed'] === $this->counts['checked']) {
            Log::error('anime:sync-themes failed: AnimeThemes unreachable', $this->counts);
            $this->error('AnimeThemes was unreachable; no records were changed.');

            return self::FAILURE;
        }

        Log::info('anime:sync-themes finished', $this->counts);

        return self::SUCCESS;
    }

    private function sync(Anime $anime): void
    {
        $this->counts['checked']++;
        $json = $this->lookup($anime->mal_id);

        if ($json === null) {
            $this->counts['failed']++;

            return;
        }

        $url = self::firstOpeningAudio($json);
        if ($url === null) {
            $this->counts['missing']++;

            return;
        }

        $anime->update(['theme_audio_url' => $url]);
        $this->counts['found']++;
    }

    /**
     * Audio link of the lowest-numbered OP's first entry and video.
     *
     * @param  array<string, mixed>  $json
     */
    public static function firstOpeningAudio(array $json): ?string
    {
        $themes = collect($json['anime'][0]['animethemes'] ?? [])
            ->where('type', 'OP')
            ->sortBy(fn (array $t) => $t['sequence'] ?? 1);

        foreach ($themes as $theme) {
            foreach ($theme['animethemeentries'] ?? [] as $entry) {
                foreach ($entry['videos'] ?? [] as $video) {
                    if (filled($link = $video['audio']['link'] ?? null)) {
                        return $link;
                    }
                }
            }
        }

        return null;
    }

    /** @return array<string, mixed>|null decoded body, or null on failure */
    private function lookup(int $malId): ?array
    {
        Sleep::for((int) $this->option('delay'))->milliseconds();

        try {
            $response = Http::baseUrl(config('services.animethemes.base_url', 'https://api.animethemes.moe'))
                ->acceptJson()
                ->timeout(20)
                ->retry(2, 2000, throw: false)
                ->get('anime', [
                    'filter[has]' => 'resources',
                    'filter[site]' => 'MyAnimeList',
                    'filter[external_id]' => $malId,
                    'include' => 'animethemes.animethemeentries.videos.audio',
                ]);
        } catch (ConnectionException) {
            return null;
        }

        return $response->successful() && is_array($json = $response->json()) ? $json : null;
    }
}
