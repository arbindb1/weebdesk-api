<?php

namespace App\Http\Requests\Arcade;

use App\Services\MalClashService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ArenaVoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'stat' => ['nullable', Rule::in(MalClashService::STATS)],
            'left_id' => ['required', 'integer', 'exists:anime,id'],
            'right_id' => ['required', 'integer', 'different:left_id', 'exists:anime,id'],
            'picked_id' => ['required', 'integer', Rule::in([$this->input('left_id'), $this->input('right_id')])],
        ];
    }
}
