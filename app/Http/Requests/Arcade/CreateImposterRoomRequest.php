<?php

namespace App\Http\Requests\Arcade;

use Illuminate\Foundation\Http\FormRequest;

class CreateImposterRoomRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** Older app builds send nickname / clue_rounds / imposter_hint. */
    protected function prepareForValidation(): void
    {
        foreach (['player_name' => 'nickname', 'clue_cycles' => 'clue_rounds', 'imposter_hint_enabled' => 'imposter_hint'] as $key => $legacy) {
            if (! $this->has($key) && $this->has($legacy)) {
                $this->merge([$key => $this->input($legacy)]);
            }
        }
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
