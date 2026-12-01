<?php

namespace App\Http\Requests\Arcade;

use Illuminate\Foundation\Http\FormRequest;

class PosterSnipeGuessRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // Empty is a skip: always a wrong guess.
            'guess' => ['present', 'nullable', 'string', 'max:255'],
            'round' => ['sometimes', 'integer', 'min:0', 'max:200'],
        ];
    }
}
