<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class FibbageLieRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'round_index' => ['required', 'integer', 'min:0'],
            'lie_text' => ['required', 'string', 'max:60'],
        ];
    }
}
