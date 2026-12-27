<?php

namespace App\Http\Requests\PassAndPlay;

use Illuminate\Foundation\Http\FormRequest;

class CompletePartyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'game_type' => ['required', 'in:forehead_charades,pass_the_bomb,family_feud'],
            'idempotency_key' => ['required', 'string', 'max:120'],
            'players_count' => ['required', 'integer', 'between:2,12'],
            'rounds_played' => ['required', 'integer', 'between:1,30'],
            'duration_seconds' => ['nullable', 'integer', 'min:10', 'max:7200'],
            'summary' => ['nullable', 'array'],
        ];
    }
}
