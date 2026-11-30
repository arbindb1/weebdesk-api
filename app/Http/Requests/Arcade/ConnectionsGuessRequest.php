<?php

namespace App\Http\Requests\Arcade;

use Illuminate\Foundation\Http\FormRequest;

class ConnectionsGuessRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'list', 'size:4'],
            'items.*' => ['required', 'string', 'max:100', 'distinct:ignore_case'],
        ];
    }
}
