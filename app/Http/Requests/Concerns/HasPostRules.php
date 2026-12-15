<?php

namespace App\Http\Requests\Concerns;

use App\Models\TierList;
use Closure;
use Illuminate\Validation\Rule;

/**
 * A community post is a tier list, or a shared result card (post_type + metadata)
 * that needs no tier items.
 */
trait HasPostRules
{
    private const METADATA_MAX_BYTES = 8192;

    /**
     * @param  string  $currentType  the type kept when the request does not send one
     * @return array<string, mixed>
     */
    protected function postRules(string $currentType = 'standard'): array
    {
        $standard = ($this->input('post_type') ?? $currentType) === 'standard';

        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'post_type' => ['sometimes', 'nullable', Rule::in(TierList::POST_TYPES)],
            'metadata' => ['sometimes', 'nullable', 'array', function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_array($value)) {
                    return;
                }

                if ($value !== [] && array_is_list($value)) {
                    $fail("The {$attribute} field must be an object.");
                } elseif (strlen((string) json_encode($value)) > self::METADATA_MAX_BYTES) {
                    $fail("The {$attribute} field is too large.");
                }
            }],
            'items' => $standard ? ['required', 'array', 'min:1'] : ['sometimes', 'array'],
            'items.*.tier' => ['required', Rule::in(config('tier_lists.tiers'))],
            'items.*.anime_id' => ['required', 'integer', 'exists:anime,id'],
        ];
    }

    /**
     * Validated input ready to save; a null post_type means "not sent".
     *
     * @return array<string, mixed>
     */
    public function postData(): array
    {
        $data = $this->validated();

        if (($data['post_type'] ?? null) === null) {
            unset($data['post_type']);
        }

        return $data;
    }
}
