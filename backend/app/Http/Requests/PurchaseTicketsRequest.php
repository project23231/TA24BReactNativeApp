<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PurchaseTicketsRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:254'],
            'seat_ids' => ['required', 'array', 'list', 'min:1'],
            'seat_ids.*' => ['required', 'integer', 'min:1', 'max:2147483647', 'distinct'],
            'price_cents' => ['required', 'integer', 'min:1', 'max:9999999999'],
        ];
    }
}
