<?php

namespace App\Http\Requests\Concerns;

use App\Support\ExcludeIds;

/** Optional `exclude_ids=12,45,89` for endless modes (at most ExcludeIds::MAX ids are used). */
trait HasExcludeIds
{
    /** @return list<string> */
    protected function excludeIdsRules(): array
    {
        return ['sometimes', 'nullable', 'string', 'max:3000'];
    }

    /** @return list<int> */
    public function excludeIds(): array
    {
        return ExcludeIds::parse($this->input('exclude_ids'));
    }
}
