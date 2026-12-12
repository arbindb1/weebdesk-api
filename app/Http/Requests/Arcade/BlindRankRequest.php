<?php

namespace App\Http\Requests\Arcade;

use App\Http\Requests\Concerns\HasExcludeIds;
use Illuminate\Foundation\Http\FormRequest;

class BlindRankRequest extends FormRequest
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
            'type' => ['nullable', 'in:anime,characters'],
            'exclude_ids' => $this->excludeIdsRules(),
        ];
    }
}
