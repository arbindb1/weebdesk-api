<?php

namespace App\Http\Requests\Arcade;

use App\Models\KbcTrio;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class KeepBenchCutVoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $trioId = $this->input('trio_id');
        $members = is_numeric($trioId) ? KbcTrio::query()->find((int) $trioId)?->character_ids : null;
        $member = ['required', 'integer', Rule::in($members ?? [])];

        return [
            'trio_id' => ['required', 'integer', 'exists:kbc_trios,id'],
            'keep_id' => $member,
            'bench_id' => [...$member, 'different:keep_id'],
            'cut_id' => [...$member, 'different:keep_id', 'different:bench_id'],
        ];
    }
}
