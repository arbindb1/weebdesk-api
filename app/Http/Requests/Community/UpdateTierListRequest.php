<?php

namespace App\Http\Requests\Community;

use App\Http\Requests\Concerns\HasPostRules;
use App\Models\TierList;
use Illuminate\Foundation\Http\FormRequest;

class UpdateTierListRequest extends FormRequest
{
    use HasPostRules;

    public function authorize(): bool
    {
        /** @var TierList $tierList */
        $tierList = $this->route('tierList');

        return $tierList->user_id === $this->user()->id;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var TierList $tierList */
        $tierList = $this->route('tierList');

        return $this->postRules($tierList->post_type);
    }
}
