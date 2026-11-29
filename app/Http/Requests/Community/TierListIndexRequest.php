<?php

namespace App\Http\Requests\Community;

use Illuminate\Foundation\Http\FormRequest;

class TierListIndexRequest extends FormRequest
{
    public const SORTS = ['hot', 'top', 'new'];

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'sort' => ['nullable', 'string', 'in:'.implode(',', self::SORTS)],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
