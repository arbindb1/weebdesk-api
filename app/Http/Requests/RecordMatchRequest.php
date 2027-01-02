<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RecordMatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'source' => ['required', Rule::in([
                'poster_snipe', 'anime_blitz', 'blind_rank', 'guild_gatekeeper', 'seal_clash',
                'would_you_rather', 'keep_bench_cut',
                'pass_the_bomb', 'forehead_charades', 'weeb_feud',
            ])],
            'won' => ['required', 'boolean'],
            'score' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'rounds_played' => ['nullable', 'integer', 'min:1', 'max:100'],
            'idempotency_key' => ['required', 'string', 'max:100'],
            'metadata' => ['nullable', 'array'],
        ];
    }
}
