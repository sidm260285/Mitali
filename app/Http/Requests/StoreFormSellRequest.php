<?php

namespace App\Http\Requests;

use App\Models\CashTransaction;
use App\Models\Session;
use App\Models\User;
use App\Support\BankReference;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreFormSellRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && ($user->isAdmin() || $user->isExecutive());
    }

    public function rules(): array
    {
        return [
            'session_id' => ['required', 'integer', 'exists:training_sessions,id'],
            'buyer_name' => ['required', 'string', 'max:255'],
            'payment_mode' => ['required', Rule::in([CashTransaction::MODE_CASH, CashTransaction::MODE_BANK])],
            'bank_id' => [
                'required_if:payment_mode,bank',
                'nullable',
                'integer',
                Rule::exists('users', 'id')->where(fn ($query) => $query
                    ->where('role', User::ROLE_BANK)
                    ->where('is_active', true)),
            ],
            'transaction_id' => BankReference::rules($this->input('payment_mode'), $this->input('bank_id')),
        ];
    }

    public function messages(): array
    {
        return [
            'session_id.required' => 'Please select a session.',
            'buyer_name.required' => 'Buyer name is required.',
            'payment_mode.required' => 'Payment mode is required.',
            'bank_id.required_if' => 'Please select a bank for bank payment mode.',
            'bank_id.exists' => 'Please select an active bank.',
            'transaction_id.required_if' => 'Reference transaction ID is required for bank payment mode.',
            'transaction_id.unique' => BankReference::uniqueMessage(),
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->has('session_id')) {
                return;
            }

            $session = Session::query()->find($this->integer('session_id'));

            if (! $session) {
                return;
            }

            if (! in_array($session->status, [Session::STATUS_CURRENT, Session::STATUS_UPCOMING], true)) {
                $validator->errors()->add('session_id', 'A form can only be sold for a current or upcoming session.');
            }

            if ((int) $session->form_fee <= 0) {
                $validator->errors()->add('session_id', 'This session has no form fee.');
            }
        });
    }
}
