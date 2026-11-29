<?php

namespace App\Http\Requests\Arcade;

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
            'winner_ids' => ['required', 'array', 'min:1'],
            'winner_ids.*' => ['integer', 'distinct', 'exists:anime,id'],
        ];
    }
}
