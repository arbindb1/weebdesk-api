<?php

namespace App\Http\Requests\Community;

use App\Http\Requests\Concerns\HasPostRules;
use Illuminate\Foundation\Http\FormRequest;

class StoreTierListRequest extends FormRequest
{
    use HasPostRules;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return $this->postRules();
    }
}
