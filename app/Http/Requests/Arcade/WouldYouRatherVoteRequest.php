<?php

namespace App\Http\Requests\Arcade;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WouldYouRatherVoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'prompt_id' => ['required', 'integer', 'exists:wyr_prompts,id'],
            'choice' => ['required', Rule::in(['a', 'b'])],
        ];
    }
}
