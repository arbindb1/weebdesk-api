<?php

namespace App\Http\Requests;

use App\Services\MascotWardrobeService;
use Illuminate\Foundation\Http\FormRequest;

class UpdateMascotLoadoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'loadout' => ['required', 'array:'.implode(',', MascotWardrobeService::SLOTS)],
            'loadout.*' => ['nullable', 'string', 'max:80'],
        ];
    }
}
