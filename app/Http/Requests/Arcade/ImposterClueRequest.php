<?php

namespace App\Http\Requests\Arcade;

use Illuminate\Foundation\Http\FormRequest;

class ImposterClueRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('word'))) {
            $this->merge(['word' => trim($this->input('word'))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'word' => ['required', 'string', 'max:24', 'regex:/^[\p{L}\p{N}-]+$/u'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['word.regex' => 'A clue must be a single word (letters, numbers and hyphens only).'];
    }
}
