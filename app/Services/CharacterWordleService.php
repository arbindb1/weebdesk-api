<?php

namespace App\Services;

use App\Models\Anime;
use App\Models\Character;

/**
 * Daily "guess the character" puzzle. Each guess is compared with the target;
 * "higher"/"lower" describe the target relative to the guess.
 */
class CharacterWordleService
{
    private const GAME = 'character-wordle';

    public function __construct(private DailyAttemptService $attempts) {}

    /** @return array{attempts_used: int, solved: bool, result: null, character: ?Character} */
    public function show(string $guestUuid): array
    {
        $attempt = $this->attempt($guestUuid);

        return [
            'attempts_used' => $attempt['attempts_used'],
            'solved' => $attempt['solved'],
            'result' => null,
            'character' => $this->attempts->isFinished($attempt) ? $this->find($attempt['target_id']) : null,
        ];
    }

    /**
     * @return array{attempts_used: int, solved: bool, result: array<string, int|string|null>, character: ?Character}
     */
    public function guess(string $guestUuid, int $characterId): array
    {
        $attempt = $this->attempt($guestUuid);
        $target = $this->find($attempt['target_id']);
        $guess = $this->find($characterId);

        $attempt = $this->attempts->record($attempt, $guess->is($target));

        return [
            'attempts_used' => $attempt['attempts_used'],
            'solved' => $attempt['solved'],
            'result' => $this->compare($guess, $target),
            'character' => $this->attempts->isFinished($attempt) ? $target : null,
        ];
    }

    /**
     * `year` and `role` are null when either side has no data. "series" means
     * the same anime entry: we store no franchise links between seasons.
     *
     * @return array{character_id: int, series: string, year: ?string, role: ?string, favorites: string}
     */
    public function compare(Character $guess, Character $target): array
    {
        $same = $guess->is($target);

        $guessYear = $guess->anime?->getAttribute('year');
        $targetYear = $target->anime?->getAttribute('year');
        $guessRole = $guess->getAttribute('role');
        $targetRole = $target->getAttribute('role');

        $year = $guessYear === null || $targetYear === null
            ? null
            : $this->direction((int) $guessYear, (int) $targetYear);
        $role = $guessRole === null || $targetRole === null
            ? null
            : (strcasecmp($guessRole, $targetRole) === 0 ? 'match' : 'miss');

        return [
            'character_id' => (int) $guess->getKey(),
            'series' => $guess->getAttribute('anime_id') === $target->getAttribute('anime_id') ? 'match' : 'miss',
            'year' => $same ? 'match' : $year,
            'role' => $same ? 'match' : $role,
            'favorites' => $this->direction((int) $guess->getAttribute('favorites'), (int) $target->getAttribute('favorites')),
        ];
    }

    private function direction(int $guess, int $target): string
    {
        return match ($target <=> $guess) {
            1 => 'higher',
            -1 => 'lower',
            default => 'match',
        };
    }

    private function find(int $id): Character
    {
        return Character::query()->with('anime:id,title,year')->findOrFail($id);
    }

    /** @return array{id: int, target_id: int, attempts_used: int, solved: bool} */
    private function attempt(string $guestUuid): array
    {
        return $this->attempts->today(self::GAME, $guestUuid, fn (string $date) => $this->attempts->pickId(
            Character::query()->whereIn('anime_id', Anime::query()->where('is_top', true)->select('id')),
            self::GAME,
            $date,
        ));
    }
}
