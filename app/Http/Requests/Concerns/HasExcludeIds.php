<?php

namespace App\Http\Requests\Concerns;

use App\Support\ExcludeIds;
use Closure;

/** Optional `exclude_ids=12,45,89` (or `exclude_ids[]=12`) for endless modes; ExcludeIds::MAX are used. */
trait HasExcludeIds
{
    /** @return list<mixed> */
    protected function excludeIdsRules(): array
    {
        return ['sometimes', 'nullable', function (string $attribute, mixed $value, Closure $fail): void {
            $valid = is_string($value) ? strlen($value) <= 5000 : is_array($value) && count($value) <= 1000;

            if (! $valid) {
                $fail("The {$attribute} field must be a comma-separated string or an array of ids.");
            }
        }];
    }

    /** @return list<int> */
    public function excludeIds(): array
    {
        return ExcludeIds::parse($this->input('exclude_ids'));
    }
}
