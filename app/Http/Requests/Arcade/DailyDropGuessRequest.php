<?php

namespace App\Http\Requests\Arcade;

use Illuminate\Foundation\Http\FormRequest;

class DailyDropGuessRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'guess' => ['nullable', 'string', 'max:255'],
            'skipped' => ['sometimes', 'boolean'],
        ];
    }
}
