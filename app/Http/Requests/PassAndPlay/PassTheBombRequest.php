<?php

namespace App\Http\Requests\PassAndPlay;

use App\Http\Requests\Concerns\HasExcludeIds;
use App\Models\PassTheBombPrompt;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PassTheBombRequest extends FormRequest
{
    use HasExcludeIds;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'category' => ['nullable', Rule::in(['all', ...PassTheBombPrompt::CATEGORIES])],
            'difficulty' => ['nullable', Rule::in(['all', ...PassTheBombPrompt::DIFFICULTIES])],
            'exclude_ids' => $this->excludeIdsRules(),
            'count' => ['nullable', 'integer', 'min:5', 'max:100'],
        ];
    }
}
