<?php

namespace Database\Seeders;

use App\Models\Anime;
use App\Models\AnimeQuote;
use App\Models\AuctionCharacter;
use App\Models\Character;
use App\Models\GuessWhoCharacter;
use App\Models\KbcTrio;
use App\Models\WyrPrompt;
use Database\Seeders\Data\AuctionData;
use Database\Seeders\Data\BlitzData;
use Database\Seeders\Data\GuessWhoData;
use Database\Seeders\Data\KbcData;
use Database\Seeders\Data\RedFlagData;
use Database\Seeders\Data\WyrData;
use Illuminate\Database\Seeder;

/**
 * High-volume content for every arcade mode. Safe to run again: rows are keyed by name, title or
 * text, vote counts are only set when a row is created, and nothing is deleted.
 *
 * Images are never guessed. A character's image is taken from the synced `characters` table by
 * name; curated URLs from the older seeders only stay where no synced match exists. Content that
 * needs a synced character (Keep, Bench, Cut trios and red-flag tags) is skipped until that
 * character is synced, and the run says how many were skipped: run `php artisan anime:bulk-sync`
 * and seed again to fill the gaps.
 */
class ArcadeMegaSeeder extends Seeder
{
    /** Keep, Bench, Cut aims for at least this many trios whose three characters all have art. */
    private const KBC_TARGET = 60;

    /** @var array<string, ?Character> */
    private array $imageCache = [];

    /** @var list<string> */
    private array $warnings = [];

    public function run(): void
    {
        // The smaller curated pools first: this seeder adds to them and re-links their images.
        $this->call([AuctionCharacterSeeder::class, GuessWhoCharacterSeeder::class, AnimeQuoteSeeder::class]);

        $this->seedWouldYouRather();
        $this->seedKeepBenchCut();
        $this->seedBlitz();
        $this->seedSquadAuction();
        $this->seedRedFlags();
        $this->seedGuessWho();
        $this->linkImages();

        $this->report();
    }

    private function seedWouldYouRather(): void
    {
        foreach (WyrData::all() as [$category, $a, $b]) {
            // Fixed by the text, so a re-run never changes how a dilemma looks.
            $hash = crc32($a.'|'.$b);

            $prompt = WyrPrompt::query()->firstOrCreate(
                ['option_a' => $a, 'option_b' => $b],
                ['category' => $category, 'votes_a' => 150 + $hash % 2350, 'votes_b' => 150 + intdiv($hash, 7) % 2350],
            );

            if ($prompt->category === null) {
                $prompt->update(['category' => $category]);
            }
        }
    }

    private function seedKeepBenchCut(): void
    {
        $skipped = 0;

        foreach (KbcData::all() as [$title, $names]) {
            $ids = [];

            foreach ($names as $name) {
                $character = $this->characterWithImage($name);

                if ($character === null) {
                    $skipped++;

                    continue 2;
                }

                $ids[] = (int) $character->id;
            }

            if (count(array_unique($ids)) === 3) {
                KbcTrio::query()->firstOrCreate(['title' => $title], ['character_ids' => $ids]);
            }
        }

        if ($skipped > 0) {
            $this->warnings[] = "{$skipped} Keep, Bench, Cut trios skipped: a character is not synced with an image yet.";
        }

        $short = self::KBC_TARGET - $this->playableTrioCount();

        if ($short > 0) {
            $this->fillCastTrios($short);
        }
    }

    /** Trios whose three characters all have art; older placeholder trios do not count. */
    private function playableTrioCount(): int
    {
        return KbcTrio::query()->get()->filter(
            fn (KbcTrio $trio): bool => Character::query()
                ->whereKey($trio->character_ids)
                ->whereNotNull('image_url')->where('image_url', '!=', '')
                ->count() === 3,
        )->count();
    }

    /**
     * Tops the pool up to KBC_TARGET with "<anime> Main Cast" trios: the three most favourited
     * characters with art from the most popular synced anime. Keyed by title, so re-runs add nothing.
     */
    private function fillCastTrios(int $needed): void
    {
        $made = 0;

        $shows = Anime::query()->orderByRaw('popularity is null')->orderBy('popularity')->orderBy('id')->cursor();

        foreach ($shows as $anime) {
            $cast = $anime->characters()
                ->whereNotNull('image_url')->where('image_url', '!=', '')
                ->orderByDesc('favorites')->orderBy('id')
                ->limit(3)->pluck('id')->map(fn ($id): int => (int) $id)->all();

            if (count($cast) < 3) {
                continue;
            }

            $trio = KbcTrio::query()->firstOrCreate(['title' => "{$anime->title}: Main Cast"], ['character_ids' => $cast]);

            if ($trio->wasRecentlyCreated && ++$made >= $needed) {
                break;
            }
        }

        if ($made > 0) {
            $this->warnings[] = "{$made} Keep, Bench, Cut trios are generated \"Main Cast\" trios, standing in for curated ones whose characters are not synced.";
        }
    }

    private function seedBlitz(): void
    {
        $skipped = [];

        foreach (BlitzData::all() as [$malId, $title, $speaker, $prompt]) {
            $anime = Anime::query()->firstOrCreate(['mal_id' => $malId], ['title' => $title]);

            // A synced row under this MAL id must be the show we mean, or the answer would be wrong.
            if (! $this->sameShow($title, $anime)) {
                $skipped[$malId] = $title;

                continue;
            }

            AnimeQuote::query()->firstOrCreate(['anime_id' => $anime->id, 'quote' => $prompt], ['speaker' => $speaker]);
        }

        if ($skipped !== []) {
            $this->warnings[] = 'Blitz skipped '.count($skipped).' shows whose MAL id points at a different title: '.implode('; ', array_map(
                fn (int $id, string $title): string => "{$id} ({$title})",
                array_keys($skipped),
                $skipped,
            )).'.';
        }
    }

    private function seedSquadAuction(): void
    {
        foreach (AuctionData::all() as [$name, $anime, $clue, $power, $attack, $speed, $iq, $hax, $durability]) {
            AuctionCharacter::query()->updateOrCreate(['name' => $name], [
                'anime_title' => $anime,
                'vague_clue' => $clue,
                'power_level' => $power,
                'stats' => compact('attack', 'speed', 'iq', 'hax', 'durability'),
            ]);
        }
    }

    private function seedRedFlags(): void
    {
        $known = array_keys((array) config('redflags.weights'));
        $missing = 0;

        foreach (RedFlagData::all() as [$name, $tags]) {
            $character = $this->character($name);

            if ($character === null) {
                $missing++;

                continue;
            }

            // Keeps whatever the bio sync found and adds the curated tags.
            $merged = array_values(array_unique([...($character->tags ?? []), ...array_intersect($tags, $known)]));

            if ($merged !== ($character->tags ?? [])) {
                $character->update(['tags' => $merged]);
            }
        }

        if ($missing > 0) {
            $this->warnings[] = "{$missing} red-flag characters are not synced yet, so they were not tagged.";
        }
    }

    private function seedGuessWho(): void
    {
        foreach (GuessWhoData::all() as [$name, $anime, $bits]) {
            $traits = [];
            foreach (GuessWhoCharacter::TRAITS as $i => $key) {
                $traits[$key] = $bits[$i] === '1';
            }

            GuessWhoCharacter::query()->updateOrCreate(['name' => $name], ['anime_title' => $anime, 'traits_json' => $traits]);
        }
    }

    /** Swaps in the synced image wherever a card has a synced match; fills quote art for speakers. */
    private function linkImages(): void
    {
        foreach ([AuctionCharacter::query(), GuessWhoCharacter::query()] as $query) {
            foreach ($query->cursor() as $card) {
                $image = $this->characterWithImage((string) $card->name)?->image_url;

                if ($image !== null && $image !== $card->image_url) {
                    $card->update(['image_url' => $image]);
                }
            }
        }

        $labels = [BlitzData::STUDIO, BlitzData::ABILITY, BlitzData::LORE];

        foreach (AnimeQuote::query()->whereNull('image_url')->whereNotIn('speaker', $labels)->cursor() as $quote) {
            $image = $this->characterWithImage((string) $quote->speaker)?->image_url;

            if ($image !== null) {
                $quote->update(['image_url' => $image]);
            }
        }
    }

    private function report(): void
    {
        $command = $this->command;

        if ($command === null) {
            return;
        }

        $command->info(sprintf(
            'Arcade content: %d Would You Rather, %d Keep/Bench/Cut, %d Blitz questions, %d Squad Auction, %d Guess Who, %d characters with red-flag tags.',
            WyrPrompt::count(),
            KbcTrio::count(),
            AnimeQuote::count(),
            AuctionCharacter::count(),
            GuessWhoCharacter::count(),
            Character::query()->whereNotNull('tags')->where('tags', '!=', '[]')->count(),
        ));

        if (Anime::query()->whereNotNull('image_url')->count() < 300) {
            $this->warnings[] = 'Fewer than 300 anime with posters are synced. Endless modes use whatever is synced; run `php artisan anime:bulk-sync` for the full pool.';
        }

        foreach ($this->warnings as $warning) {
            $command->warn($warning);
        }
    }

    private function characterWithImage(string $name): ?Character
    {
        return $this->character($name, true);
    }

    /** The best-known synced character under this name, in either name order. */
    private function character(string $name, bool $withImage = false): ?Character
    {
        $key = ($withImage ? 'i:' : 'a:').$name;

        if (! array_key_exists($key, $this->imageCache)) {
            $query = Character::query()->whereIn('name', $this->nameVariants($name));

            if ($withImage) {
                $query->whereNotNull('image_url')->where('image_url', '!=', '');
            }

            $this->imageCache[$key] = $query->orderByDesc('favorites')->orderBy('id')->first();
        }

        return $this->imageCache[$key];
    }

    /**
     * "Naruto Uzumaki" is stored as is by AniList and as "Uzumaki, Naruto" by MyAnimeList.
     *
     * @return list<string>
     */
    private function nameVariants(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];

        if (count($parts) < 2) {
            return [$name];
        }

        $last = array_pop($parts);
        $rest = implode(' ', $parts);

        return [$name, "{$last}, {$rest}", "{$rest}, {$last}"];
    }

    /** True for a placeholder this seeder made, or when a synced title or alias looks like ours. */
    private function sameShow(string $title, Anime $anime): bool
    {
        $wanted = $this->normalize($title);

        foreach ([$anime->title, $anime->title_english, ...($anime->aliases ?? [])] as $candidate) {
            $candidate = $this->normalize((string) $candidate);

            if ($candidate === '') {
                continue;
            }

            similar_text($wanted, $candidate, $percent);

            if (str_contains($candidate, $wanted) || str_contains($wanted, $candidate) || $percent >= 55) {
                return true;
            }
        }

        return false;
    }

    private function normalize(string $title): string
    {
        return preg_replace('/[^a-z0-9]+/', '', mb_strtolower($title)) ?? '';
    }
}
