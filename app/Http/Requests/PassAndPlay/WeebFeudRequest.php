<?php

namespace App\Http\Requests\PassAndPlay;

use App\Models\WeebFeudQuestion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WeebFeudRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'category' => ['nullable', Rule::in(['all', ...WeebFeudQuestion::CATEGORIES])],
            'difficulty' => ['nullable', Rule::in(['all', ...WeebFeudQuestion::DIFFICULTIES])],
            'count' => ['nullable', 'integer', 'min:3', 'max:30'],
        ];
    }
}
