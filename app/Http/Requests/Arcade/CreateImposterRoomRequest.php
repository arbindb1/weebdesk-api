<?php

namespace App\Http\Requests\Arcade;

use Illuminate\Foundation\Http\FormRequest;

class CreateImposterRoomRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'player_name' => ['required', 'string', 'min:1', 'max:24'],
            'clue_cycles' => ['sometimes', 'integer', 'between:1,2'],
            'imposter_hint_enabled' => ['sometimes', 'boolean'],
        ];
    }
}
