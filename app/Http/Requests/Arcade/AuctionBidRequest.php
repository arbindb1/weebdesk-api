<?php

namespace App\Http\Requests\Arcade;

use App\Models\AuctionMatch;
use Illuminate\Foundation\Http\FormRequest;

class AuctionBidRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        // The remaining-budget ceiling is checked against the locked match row in the service.
        return [
            'amount' => ['required', 'integer', 'min:0', 'max:'.AuctionMatch::STARTING_BUDGET],
        ];
    }
}
