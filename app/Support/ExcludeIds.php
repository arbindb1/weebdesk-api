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
     * Reads a comma-separated id list. Junk is dropped, duplicates are merged and
     * only the newest MAX ids are kept (clients append the latest ones last).
     *
     * @return list<int>
     */
    public static function parse(mixed $raw): array
    {
        if (! is_string($raw) || $raw === '') {
            return [];
        }

        $ids = [];
        foreach (explode(',', $raw) as $part) {
            $part = trim($part);

            if (ctype_digit($part) && (int) $part > 0) {
                $ids[(int) $part] = true;
            }
        }

        return array_slice(array_keys($ids), -self::MAX);
    }

    /**
     * Random rows that are not excluded. If fewer than $limit are left (the player
     * has seen most or all of the pool) the batch is topped up with excluded rows,
     * so a long session never gets an empty response.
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

        $fill = (clone $query)->whereIn($key, $exclude)->inRandomOrder()->limit($limit - $fresh->count())->get();

        return $fresh->concat($fill);
    }
}
