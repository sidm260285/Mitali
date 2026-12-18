<?php

namespace App\Http\Requests;

use App\Models\RfidCard;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReleaseAdmissionCardRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && ($user->isAdmin() || $user->isExecutive());
    }

    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in([RfidCard::STATUS_FREE, RfidCard::STATUS_LOST_OR_DAMAGED])],
        ];
    }

    public function messages(): array
    {
        return [
            'status.required' => 'Choose Return or Lost or damaged.',
            'status.in' => 'Choose Return or Lost or damaged.',
        ];
    }
}
