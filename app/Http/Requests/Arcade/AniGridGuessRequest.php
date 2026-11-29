<?php

namespace App\Http\Requests\Arcade;

use Illuminate\Foundation\Http\FormRequest;

class AniGridGuessRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'row' => ['required', 'integer', 'between:0,2'],
            'col' => ['required', 'integer', 'between:0,2'],
            'anime_id' => ['required', 'integer', 'exists:anime,id'],
        ];
    }
}
