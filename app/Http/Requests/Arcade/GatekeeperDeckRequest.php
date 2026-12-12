<?php

namespace App\Http\Requests\Arcade;

use App\Http\Requests\Concerns\HasExcludeIds;
use Illuminate\Foundation\Http\FormRequest;

class GatekeeperDeckRequest extends FormRequest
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
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'exclude_ids' => $this->excludeIdsRules(),
        ];
    }
}
