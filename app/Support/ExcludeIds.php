<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/** Anti-repetition for the solo arcade modes: skip rows the player has already seen. */
final class ExcludeIds
{
    public const MAX = 200;

    /**
     * Reads a comma-separated string or an array of ids. Junk is dropped, duplicates are
     * merged and only the newest MAX ids are kept (clients append the latest ones last).
     *
     * @param  ?string  $type  also accept "<type>_<id>" tokens, e.g. charades card ids
     * @return list<int>
     */
    public static function parse(mixed $raw, ?string $type = null): array
    {
        if (is_string($raw)) {
            $raw = explode(',', $raw);
        }

        if (! is_array($raw)) {
            return [];
        }

        $ids = [];
        foreach ($raw as $part) {
            if (! is_string($part) && ! is_int($part)) {
                continue;
            }

            $part = trim((string) $part);

            if ($type !== null && str_starts_with($part, "{$type}_")) {
                $part = substr($part, strlen($type) + 1);
            }

            if (ctype_digit($part) && (int) $part > 0) {
                $ids[(int) $part] = true;
            }
        }

        return array_slice(array_keys($ids), -self::MAX);
    }

    /**
     * Random rows that are not excluded. If fewer than $limit are left (the player
     * has seen most or all of the pool) the batch is topped up with the excluded rows
     * seen longest ago, so a long session never gets an empty response.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<int>  $exclude
     * @return Collection<int, TModel>
     */
    public static function pick(Builder $query, array $exclude, int $limit): Collection
    {
        if ($exclude === []) {
            return (clone $query)->inRandomOrder()->limit($limit)->get();
        }

        $key = $query->getModel()->getQualifiedKeyName();

        $fresh = (clone $query)->whereNotIn($key, $exclude)->inRandomOrder()->limit($limit)->get();

        if ($fresh->count() >= $limit) {
            return $fresh;
        }

        // At most MAX rows, so the oldest can be picked in PHP.
        $age = array_flip($exclude);
        $fill = (clone $query)->whereIn($key, $exclude)->get()
            ->sortBy(fn (Model $row) => $age[$row->getKey()])
            ->take($limit - $fresh->count());

        return $fresh->concat($fill);
    }
}
