<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreRfidCardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    public function rules(): array
    {
        return [
            'card_number' => ['required', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'card_number.required' => 'Tap a card to read its number.',
        ];
    }
}
