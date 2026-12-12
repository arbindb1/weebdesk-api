<?php

namespace Database\Seeders\Concerns;

use App\Models\AuctionCharacter;
use App\Models\Character;
use App\Models\GuessWhoCharacter;

/**
 * Art is never invented. A synced `characters` row wins (matched by name, in either name order);
 * otherwise the curated image from an earlier arcade seeder is reused; otherwise there is no image.
 */
trait ResolvesCharacterArt
{
    /** @var array<string, array{0: ?int, 1: ?string}> */
    private array $artCache = [];

    /** @return array{0: ?int, 1: ?string} character id and image url */
    protected function artFor(string $name): array
    {
        return $this->artCache[$name] ??= $this->lookupArt($name);
    }

    /** @return array{0: ?int, 1: ?string} */
    private function lookupArt(string $name): array
    {
        $character = Character::query()
            ->whereIn('name', $this->nameVariants($name))
            ->whereNotNull('image_url')->where('image_url', '!=', '')
            ->orderByDesc('favorites')->orderBy('id')
            ->first();

        if ($character) {
            return [$character->id, $character->image_url];
        }

        $curated = GuessWhoCharacter::query()->where('name', $name)->value('image_url')
            ?? AuctionCharacter::query()->where('name', $name)->value('image_url');

        return [null, $curated ?: null];
    }

    /** @return list<string> */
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
}
