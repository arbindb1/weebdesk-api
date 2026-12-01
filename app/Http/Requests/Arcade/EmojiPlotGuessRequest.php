<?php

namespace App\Http\Requests\Arcade;

use Illuminate\Foundation\Http\FormRequest;

class EmojiPlotGuessRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // Emoji Plot has no skip.
            'guess' => ['required', 'string', 'max:255'],
            'round' => ['sometimes', 'integer', 'min:0', 'max:200'],
        ];
    }
}
