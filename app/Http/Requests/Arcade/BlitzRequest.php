<?php

namespace App\Http\Requests\Arcade;

use App\Http\Requests\Concerns\HasExcludeIds;
use Illuminate\Foundation\Http\FormRequest;

class BlitzRequest extends FormRequest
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
            'mode' => ['nullable', 'in:all,quotes,audio'],
            'exclude_ids' => $this->excludeIdsRules(),
        ];
    }
}
