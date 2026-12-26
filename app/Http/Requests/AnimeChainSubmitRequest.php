<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AnimeChainSubmitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'anime_id' => ['nullable', 'integer', 'required_without:title'],
            'title' => ['nullable', 'string', 'max:200', 'required_without:anime_id'],
        ];
    }
}
