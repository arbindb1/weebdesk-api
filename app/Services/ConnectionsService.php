<?php

namespace App\Services;

use App\Models\ConnectionsAttempt;
use App\Models\ConnectionsPuzzle;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Daily AniConnections: sort 16 items into four groups of four. Group titles
 * and membership stay on the server until a group is solved or the game ends.
 *
 * @phpstan-type Group array{title: string, difficulty: int, items: list<string>}
 * @phpstan-type State array{drop_date: string, status: ?string, items: list<string>, mistakes_left: int, solved: bool, finished: bool, solved_groups: list<Group>, groups: ?list<Group>}
 */
class ConnectionsService
{
    public const MAX_MISTAKES = 4;

    public function __construct(private CuratedPuzzleService $puzzles) {}

    /** @return State */
    public function show(string $guestUuid): array
    {
        $attempt = $this->attempt($guestUuid);

        return $this->state($attempt, $this->puzzle($attempt), null);
    }

    /**
     * @param  list<string>  $items
     * @return State
     */
    public function guess(string $guestUuid, array $items): array
    {
        $attempt = $this->attempt($guestUuid);
        $puzzle = $this->puzzle($attempt);

        abort_if($this->isFinished($attempt, $puzzle), 422, 'This puzzle is already finished.');

        $guess = $this->normalize($items);

        if (array_diff($guess, $this->normalize($this->remaining($attempt, $puzzle))) !== []) {
            throw ValidationException::withMessages(['items' => 'Pick four items that are still on the board.']);
        }

        sort($guess);

        abort_if(in_array($guess, $attempt->guesses, true), 422, 'You already guessed those four.');

        [$group, $overlap] = $this->closestGroup($puzzle, $guess);
        $status = match ($overlap) {
            4 => 'correct',
            3 => 'one_away',
            default => 'wrong',
        };

        $solved = $attempt->solved_groups;
        if ($status === 'correct') {
            $solved[] = $group;
        }

        $used = $attempt->guesses_used;
        $attempt->fill([
            'guesses_used' => $used + 1,
            'mistakes' => $attempt->mistakes + ($status === 'correct' ? 0 : 1),
            'solved_groups' => $solved,
            'guesses' => [...$attempt->guesses, $guess],
        ]);

        // Compare-and-set on guesses_used: parallel guesses can't dodge the mistake limit.
        $updated = ConnectionsAttempt::query()
            ->whereKey($attempt->id)
            ->where('guesses_used', $used)
            ->update($attempt->getDirty());

        abort_if($updated === 0, 409, 'Another guess was just recorded. Refresh and try again.');

        return $this->state($attempt, $puzzle, $status);
    }

    /** @return State */
    private function state(ConnectionsAttempt $attempt, ConnectionsPuzzle $puzzle, ?string $status): array
    {
        $finished = $this->isFinished($attempt, $puzzle);
        $items = $finished ? [] : $this->remaining($attempt, $puzzle);

        // A per-date shuffle: stable on reload, unrelated to the stored group order.
        usort($items, fn (string $a, string $b) => md5($attempt->drop_date.$a) <=> md5($attempt->drop_date.$b));

        return [
            'drop_date' => $attempt->drop_date,
            'status' => $status,
            'items' => $items,
            'mistakes_left' => self::MAX_MISTAKES - $attempt->mistakes,
            'solved' => count($attempt->solved_groups) === count($puzzle->groups),
            'finished' => $finished,
            'solved_groups' => array_map(fn (int $i) => $puzzle->groups[$i], $attempt->solved_groups),
            'groups' => $finished ? $puzzle->groups : null,
        ];
    }

    /** @return list<string> items of unsolved groups */
    private function remaining(ConnectionsAttempt $attempt, ConnectionsPuzzle $puzzle): array
    {
        $items = [];
        foreach ($puzzle->groups as $index => $group) {
            if (! in_array($index, $attempt->solved_groups, true)) {
                array_push($items, ...$group['items']);
            }
        }

        return $items;
    }

    /**
     * @param  list<string>  $guess  normalized
     * @return array{int, int} index of the group sharing the most items, and how many
     */
    private function closestGroup(ConnectionsPuzzle $puzzle, array $guess): array
    {
        $best = [0, 0];
        foreach ($puzzle->groups as $index => $group) {
            $overlap = count(array_intersect($guess, $this->normalize($group['items'])));
            if ($overlap > $best[1]) {
                $best = [$index, $overlap];
            }
        }

        return $best;
    }

    /**
     * @param  list<string>  $items
     * @return list<string>
     */
    private function normalize(array $items): array
    {
        return array_map(fn (string $item) => mb_strtolower(trim($item)), $items);
    }

    private function isFinished(ConnectionsAttempt $attempt, ConnectionsPuzzle $puzzle): bool
    {
        return $attempt->mistakes >= self::MAX_MISTAKES
            || count($attempt->solved_groups) === count($puzzle->groups);
    }

    private function puzzle(ConnectionsAttempt $attempt): ConnectionsPuzzle
    {
        return ConnectionsPuzzle::query()->findOrFail($attempt->connections_puzzle_id);
    }

    /** Today's attempt, created on first visit. */
    private function attempt(string $guestUuid): ConnectionsAttempt
    {
        $key = ['guest_uuid' => $guestUuid, 'drop_date' => Carbon::today()->toDateString()];
        $attempt = ConnectionsAttempt::query()->where($key)->first();

        if ($attempt === null) {
            // Ignores the unique-key clash when two first requests race.
            ConnectionsAttempt::query()->insertOrIgnore($key + [
                'connections_puzzle_id' => $this->puzzles->forDate(ConnectionsPuzzle::query(), $key['drop_date'])->id,
                'solved_groups' => '[]',
                'guesses' => '[]',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // Re-read so column defaults are loaded.
            $attempt = ConnectionsAttempt::query()->where($key)->firstOrFail();
        }

        return $attempt;
    }
}
