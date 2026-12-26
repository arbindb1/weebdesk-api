<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class FloorSuggestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return ['q' => ['nullable', 'string', 'max:100']];
    }
}
