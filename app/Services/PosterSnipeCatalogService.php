<?php

namespace App\Services;

/**
 * Search list for Poster Snipe's instant search: one entry per series with every name
 * its seasons and movies go by. Carries nothing that could single out the daily answer.
 */
class PosterSnipeCatalogService
{
    public function __construct(private AnimeFranchiseService $franchises) {}

    /** @return list<array{id: int, title: string, title_english: ?string, aliases: list<string>}> */
    public function all(): array
    {
        return array_map(fn (array $series) => [
            'id' => $series['id'],
            'title' => $series['title'],
            'title_english' => $series['title_english'],
            'aliases' => $series['aliases'],
        ], $this->franchises->series());
    }
}
