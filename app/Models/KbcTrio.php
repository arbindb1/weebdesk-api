<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * @property string $title
 * @property list<int> $character_ids
 * @property array<int, int> $keep_counts
 * @property array<int, int> $bench_counts
 * @property array<int, int> $cut_counts
 */
class KbcTrio extends Model
{
    public const ROLES = ['keep', 'bench', 'cut'];

    protected $guarded = [];

    protected $attributes = ['keep_counts' => '{}', 'bench_counts' => '{}', 'cut_counts' => '{}'];

    protected function casts(): array
    {
        return [
            'character_ids' => 'array',
            'keep_counts' => 'array',
            'bench_counts' => 'array',
            'cut_counts' => 'array',
        ];
    }

    /**
     * Counts one ballot. The counts live in JSON, so the row is locked while
     * they are read and rewritten; otherwise concurrent votes overwrite each other.
     *
     * @param  array{keep: int, bench: int, cut: int}  $picks  role => character id
     */
    public function recordVote(array $picks): self
    {
        return DB::transaction(function () use ($picks): self {
            // Writing first takes the lock on every driver (SQLite ignores FOR UPDATE).
            static::query()->whereKey($this->getKey())->update(['updated_at' => now()]);

            $trio = static::query()->whereKey($this->getKey())->firstOrFail();

            foreach (self::ROLES as $role) {
                $column = $role.'_counts';
                $counts = $trio->{$column};
                $counts[$picks[$role]] = ($counts[$picks[$role]] ?? 0) + 1;
                $trio->{$column} = $counts;
            }

            $trio->save();

            return $trio;
        }, attempts: 3);
    }

    /**
     * How each character's votes divide between the three roles, in whole percent.
     *
     * @return list<array{id: int, keep: int, bench: int, cut: int}>
     */
    public function splits(): array
    {
        return array_map(function (int $id): array {
            $keep = $this->keep_counts[$id] ?? 0;
            $bench = $this->bench_counts[$id] ?? 0;
            $cut = $this->cut_counts[$id] ?? 0;
            $total = max(1, $keep + $bench + $cut);

            return [
                'id' => $id,
                'keep' => (int) round($keep * 100 / $total),
                'bench' => (int) round($bench * 100 / $total),
                'cut' => (int) round($cut * 100 / $total),
            ];
        }, $this->character_ids);
    }
}
