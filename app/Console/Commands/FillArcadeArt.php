<?php

namespace App\Console\Commands;

use App\Models\Anime;
use App\Models\AnimeQuote;
use App\Models\Character;
use App\Models\WyrPrompt;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/**
 * Fills art that the season/top syncs miss: seeded anime and characters,
 * quote speakers, and Would You Rather options. Only touches empty images,
 * so it is safe to run again.
 */
class FillArcadeArt extends Command
{
    protected $signature = 'arcade:fill-art {--delay=2100 : Milliseconds between AniList requests}';

    protected $description = 'Fill missing anime, character, quote and Would You Rather images from AniList';

    /** Would You Rather option => the character who illustrates it. */
    private const OPTION_ART = [
        'Own a Death Note' => 'Ryuk',
        'Have the power of Geass' => 'Lelouch Lamperouge',
        'Eat a Devil Fruit and never swim again' => 'Monkey D. Luffy',
        'Train Haki for ten years' => 'Silvers Rayleigh',
        'Join the Survey Corps' => 'Levi',
        'Join the Demon Slayer Corps' => 'Tanjirou Kamado',
        'Live in the world of Pokémon' => 'Pikachu',
        'Live in the world of Digimon' => 'Agumon',
        'Be reincarnated as a slime' => 'Rimuru Tempest',
        'Return by death like Subaru' => 'Subaru Natsuki',
        'Have the Sharingan' => 'Itachi Uchiha',
        'Have the Byakugan' => 'Neji Hyuuga',
        'Attend U.A. High School' => 'Izuku Midoriya',
        'Attend Tokyo Jujutsu High' => 'Yuuji Itadori',
        'Sail with the Straw Hats' => 'Nami',
        'Fly with the Bebop crew' => 'Spike Spiegel',
        'Be as strong as Saitama but always bored' => 'Saitama',
        'Be as weak as Mumen Rider but admired' => 'Mumen Rider',
        'Perform alchemy with equivalent exchange' => 'Edward Elric',
        'Use Nen with a strict vow' => 'Kurapika',
        'Send one text to your past self' => 'Rintarou Okabe',
        'See one day of your future' => 'Yukiteru Amano',
        'Have Gojo as your teacher' => 'Satoru Gojou',
        'Have Kakashi as your teacher' => 'Kakashi Hatake',
        'Pilot an Evangelion' => 'Asuka Langley',
        'Pilot a Gundam' => 'Amuro Ray',
        'Be trapped in Sword Art Online' => 'Kirito',
        'Be trapped in the world of No Game No Life' => 'Shiro',
        "Eat at Soma's diner for life" => 'Souma Yukihira',
        "Eat Sanji's cooking for life" => 'Sanji',
        'Have a Stand' => 'Joutarou Kuujou',
        'Have a Zanpakuto' => 'Ichigo Kurosaki',
        'Forget your favorite anime entirely' => 'Frieren',
        'Never watch a new anime again' => 'Gintoki Sakata',
        'Watch only subbed anime' => 'Konata Izumi',
        'Watch only dubbed anime' => 'All Might',
        'Wait years for the next season' => 'Guts',
        'Get it now with rushed animation' => 'Zenitsu Agatsuma',
        'Binge a 1000-episode series' => 'Roronoa Zoro',
        'Watch 40 different 25-episode series' => 'Anya Forger',
    ];

    /** @var array<string, ?string> */
    private array $found = [];

    public function handle(): int
    {
        $this->fillAnime();

        foreach (Character::query()->whereNull('image_url')->get() as $character) {
            $this->apply($character, 'image_url', $character->name);
        }

        foreach (AnimeQuote::query()->whereNull('image_url')->get() as $quote) {
            $this->apply($quote, 'image_url', $quote->speaker);
        }

        foreach (WyrPrompt::query()->get() as $prompt) {
            foreach (['a', 'b'] as $side) {
                $name = self::OPTION_ART[$prompt->getAttribute("option_{$side}")] ?? null;
                if ($name !== null && $prompt->getAttribute("image_{$side}_url") === null) {
                    $this->apply($prompt, "image_{$side}_url", $name);
                }
            }
        }

        $this->info(sprintf(
            'Still missing: anime %d, characters %d, quotes %d.',
            Anime::query()->whereNull('image_url')->count(),
            Character::query()->whereNull('image_url')->count(),
            AnimeQuote::query()->whereNull('image_url')->count(),
        ));

        return self::SUCCESS;
    }

    private function apply(Character|AnimeQuote|WyrPrompt $model, string $column, string $name): void
    {
        if (! array_key_exists($name, $this->found)) {
            $data = $this->post(
                'query ($q: String) { Page(perPage: 1) { characters(search: $q, sort: FAVOURITES_DESC) { image { large } } } }',
                ['q' => $name],
            );
            $this->found[$name] = $data['Page']['characters'][0]['image']['large'] ?? null;
        }

        if ($this->found[$name] !== null) {
            $model->update([$column => $this->found[$name]]);
        }
    }

    private function fillAnime(): void
    {
        foreach (Anime::query()->whereNull('image_url')->pluck('mal_id')->chunk(50) as $ids) {
            $data = $this->post(
                'query ($ids: [Int]) { Page(perPage: 50) { media(type: ANIME, idMal_in: $ids) { idMal coverImage { extraLarge } episodes seasonYear averageScore popularity favourites } } }',
                ['ids' => $ids->values()->all()],
            );

            foreach ($data['Page']['media'] ?? [] as $m) {
                Anime::query()->where('mal_id', $m['idMal'])->update(array_filter([
                    'image_url' => $m['coverImage']['extraLarge'] ?? null,
                    'episodes' => $m['episodes'] ?? null,
                    'year' => $m['seasonYear'] ?? null,
                    'score' => isset($m['averageScore']) ? $m['averageScore'] / 10 : null,
                    'members' => $m['popularity'] ?? null,
                    'favorites' => $m['favourites'] ?? null,
                ], fn ($value) => $value !== null));
            }
        }
    }

    /**
     * @param  array<string, mixed>  $variables
     * @return array<string, mixed>
     */
    private function post(string $query, array $variables): array
    {
        foreach ([0, 20, 60] as $backoff) {
            Sleep::for((int) $this->option('delay') + $backoff * 1000)->milliseconds();

            try {
                $response = Http::acceptJson()->timeout(30)
                    ->post('https://graphql.anilist.co', ['query' => $query, 'variables' => $variables]);
            } catch (ConnectionException) {
                continue;
            }

            if ($response->successful()) {
                return $response->json('data') ?? [];
            }

            if ($response->status() !== 429 && ! $response->serverError()) {
                break;
            }
        }

        $this->warn('AniList request failed: '.json_encode($variables));

        return [];
    }
}
