<?php

namespace App\Http\Requests\PassAndPlay;

use App\Support\PassAndPlay\BombPromptBank;
use App\Support\PassAndPlay\CharadesBank;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Query validation for the unified Pass & Play catalog endpoints. */
class PassAndPlayRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'category' => ['nullable', Rule::in(array_keys(CharadesBank::DECK_TAGS))],
            'pack' => ['nullable', Rule::in(array_keys(BombPromptBank::PACKS))],
            'count' => ['nullable', 'integer'],
            'rounds' => ['nullable', 'integer'],
        ];
    }

    public function clamped(string $key, int $default, int $min, int $max): int
    {
        return max($min, min($max, $this->integer($key, $default)));
    }
}
