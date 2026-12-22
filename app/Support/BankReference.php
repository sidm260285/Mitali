<?php

namespace App\Support;

use App\Models\CashTransaction;
use Illuminate\Validation\Rule;

class BankReference
{
    /**
     * @return array<int, mixed>
     */
    public static function rules(mixed $paymentMode, mixed $bankId, bool $required = true): array
    {
        $rules = [
            $required ? 'required_if:payment_mode,'.CashTransaction::MODE_BANK : 'nullable',
            'nullable',
            'string',
            'max:100',
        ];

        if ($paymentMode === CashTransaction::MODE_BANK && filled($bankId)) {
            $rules[] = Rule::unique('cash_transactions', 'transaction_id')
                ->where('user_id', (int) $bankId);
        }

        return $rules;
    }

    public static function uniqueMessage(): string
    {
        return 'This transaction ID has already been used for this bank.';
    }
}
