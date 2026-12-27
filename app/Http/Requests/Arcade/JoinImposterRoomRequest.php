<?php

namespace App\Http\Requests\Arcade;

use Illuminate\Foundation\Http\FormRequest;

class JoinImposterRoomRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** Older app builds send nickname. */
    protected function prepareForValidation(): void
    {
        if (! $this->has('player_name') && $this->has('nickname')) {
            $this->merge(['player_name' => $this->input('nickname')]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['player_name' => ['required', 'string', 'min:1', 'max:24']];
    }
}
