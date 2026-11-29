<?php

namespace App\Services;

use App\Models\Anime;
use InvalidArgumentException;

/**
 * One AniGrid row or column rule, stored as {type, value}:
 *   decade        "2010s"   year 2010-2019
 *   min_score     "8.5+"    score >= 8.5
 *   min_episodes  "24+"     episodes >= 24
 *   genre         "Action"  genres contains "Action"
 *   studio        "Bones"   studios contains "Bones"
 */
final class AniGridConstraint
{
    public const SCORE_THRESHOLDS = [7.5, 8.0, 8.5, 9.0];

    public const EPISODE_THRESHOLDS = [24, 50, 100];

    /** Types where a row and a column of the same type make a dull or impossible cell. */
    public const SINGLE_VALUED = ['decade', 'min_score', 'min_episodes'];

    private function __construct(
        public readonly string $type,
        public readonly string $value,
        private readonly float $number = 0.0,
    ) {}

    public static function decade(int $start): self
    {
        return new self('decade', $start.'s', $start);
    }

    public static function minScore(float $min): self
    {
        return new self('min_score', number_format($min, 1, '.', '').'+', $min);
    }

    public static function minEpisodes(int $min): self
    {
        return new self('min_episodes', $min.'+', $min);
    }

    public static function genre(string $name): self
    {
        return new self('genre', $name);
    }

    public static function studio(string $name): self
    {
        return new self('studio', $name);
    }

    /** @param  array{type?: mixed, value?: mixed}  $data */
    public static function fromArray(array $data): self
    {
        $type = $data['type'] ?? null;
        $value = is_string($data['value'] ?? null) ? $data['value'] : '';

        return match (true) {
            $type === 'decade' && preg_match('/^(\d{3}0)s$/', $value, $m) === 1 => self::decade((int) $m[1]),
            $type === 'min_score' && preg_match('/^(\d{1,2}(?:\.\d+)?)\+$/', $value, $m) === 1 => self::minScore((float) $m[1]),
            $type === 'min_episodes' && preg_match('/^(\d{1,5})\+$/', $value, $m) === 1 => self::minEpisodes((int) $m[1]),
            $type === 'genre' && $value !== '' => self::genre($value),
            $type === 'studio' && $value !== '' => self::studio($value),
            default => throw new InvalidArgumentException('Invalid AniGrid constraint: '.json_encode($data)),
        };
    }

    /**
     * Every constraint this anime satisfies, from the fixed threshold lists.
     * Must agree with matches(); the generator builds its pools from this.
     *
     * @return list<self>
     */
    public static function allFor(Anime $anime): array
    {
        $constraints = [];

        if ($anime->year !== null) {
            $constraints[] = self::decade(intdiv((int) $anime->year, 10) * 10);
        }
        foreach (self::SCORE_THRESHOLDS as $min) {
            if ($anime->score !== null && $anime->score >= $min) {
                $constraints[] = self::minScore($min);
            }
        }
        foreach (self::EPISODE_THRESHOLDS as $min) {
            if ($anime->episodes !== null && $anime->episodes >= $min) {
                $constraints[] = self::minEpisodes($min);
            }
        }
        foreach (self::names($anime->genres) as $genre) {
            $constraints[] = self::genre($genre);
        }
        foreach (self::names($anime->studios) as $studio) {
            $constraints[] = self::studio($studio);
        }

        return $constraints;
    }

    public function matches(Anime $anime): bool
    {
        return match ($this->type) {
            'decade' => $anime->year !== null && intdiv((int) $anime->year, 10) * 10 === (int) $this->number,
            'min_score' => $anime->score !== null && $anime->score >= $this->number,
            'min_episodes' => $anime->episodes !== null && $anime->episodes >= $this->number,
            'genre' => in_array($this->value, self::names($anime->genres), true),
            'studio' => in_array($this->value, self::names($anime->studios), true),
            default => false,
        };
    }

    /** True when this rule shouldn't sit on the opposite axis of $other. */
    public function conflictsWith(self $other): bool
    {
        return $this->type === $other->type && in_array($this->type, self::SINGLE_VALUED, true);
    }

    public function key(): string
    {
        return $this->type.':'.$this->value;
    }

    public function label(): string
    {
        return match ($this->type) {
            'min_score' => 'Score '.$this->value,
            'min_episodes' => $this->value.' episodes',
            default => $this->value,
        };
    }

    /** @return array{type: string, value: string} */
    public function toArray(): array
    {
        return ['type' => $this->type, 'value' => $this->value];
    }

    /** @return list<string> */
    private static function names(mixed $list): array
    {
        return is_array($list) ? array_values(array_filter($list, 'is_string')) : [];
    }
}
