<?php

namespace App\Http\Requests\Community;

use App\Models\TierList;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTierListRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var TierList $tierList */
        $tierList = $this->route('tierList');

        return $tierList->user_id === $this->user()->id;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.tier' => ['required', Rule::in(config('tier_lists.tiers'))],
            'items.*.anime_id' => ['required', 'integer', 'exists:anime,id'],
        ];
    }
}
