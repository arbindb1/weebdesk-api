<?php

namespace App\Http\Requests;

use App\Services\ProgressionService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateLicenseTierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['tier' => ['required', 'string', Rule::in(array_keys(ProgressionService::licenseTiers()))]];
    }
}
