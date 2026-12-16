<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UnlockMascotItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'item_slug' => ['required', 'string', 'max:80'],
            'equip' => ['nullable', 'boolean'],
        ];
    }
}
