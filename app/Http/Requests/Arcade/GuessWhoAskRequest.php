<?php

namespace App\Http\Requests\Arcade;

use App\Models\GuessWhoCharacter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuessWhoAskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'trait_key' => ['required', 'string', Rule::in(GuessWhoCharacter::TRAITS)],
        ];
    }
}
