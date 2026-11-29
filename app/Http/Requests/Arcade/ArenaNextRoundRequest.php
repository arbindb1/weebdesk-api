<?php

namespace App\Http\Requests\Arcade;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

class ArenaNextRoundRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'winner_ids' => [
                'required',
                'array',
                'min:1',
                // One winner crowns a champion; otherwise every winner needs an opponent.
                function (string $attribute, mixed $value, Closure $fail) {
                    if (is_array($value) && count($value) > 1 && count($value) % 2 !== 0) {
                        $fail('The :attribute must contain 1 or an even number of anime.');
                    }
                },
            ],
            'winner_ids.*' => ['integer', 'distinct', 'exists:anime,id'],
        ];
    }
}
