<?php

namespace App\Support;

use App\Models\AccountHead;
use App\Models\CashTransaction;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

class BusinessReportQuery
{
    public const METHOD_ALL = 'all';

    public const METHOD_CASH = 'cash';

    public const METHOD_BANK = 'bank';

    /**
     * @return array{
     *     from_date: string,
     *     to_date: string,
     *     payment_method: string,
     *     user_id: int|null,
     *     bank_id: int|null
     * }
     */
    public static function filtersFrom(Request $request): array
    {
        $request->merge([
            'from_date' => $request->filled('from_date')
                ? $request->input('from_date')
                : now()->startOfMonth()->toDateString(),
            'to_date' => $request->filled('to_date')
                ? $request->input('to_date')
                : now()->toDateString(),
            'payment_method' => $request->filled('payment_method')
                ? $request->input('payment_method')
                : self::METHOD_ALL,
        ]);

        $validated = $request->validate([
            'from_date' => ['required', 'date'],
            'to_date' => ['required', 'date', 'after_or_equal:from_date'],
            'payment_method' => ['required', Rule::in([self::METHOD_ALL, self::METHOD_CASH, self::METHOD_BANK])],
            'user_id' => ['nullable', 'integer'],
            'bank_id' => ['nullable', 'integer'],
        ]);

        $paymentMethod = $validated['payment_method'];
        $userId = null;
        $bankId = null;

        if ($paymentMethod === self::METHOD_CASH && ! empty($validated['user_id'])) {
            $userId = (int) $validated['user_id'];
            $isCashUser = User::query()
                ->whereKey($userId)
                ->whereIn('role', [User::ROLE_ADMIN, User::ROLE_EXECUTIVE])
                ->exists();

            if (! $isCashUser) {
                $userId = null;
            }
        }

        if ($paymentMethod === self::METHOD_BANK && ! empty($validated['bank_id'])) {
            $bankId = (int) $validated['bank_id'];

            if (! User::banks()->whereKey($bankId)->exists()) {
                $bankId = null;
            }
        }

        return [
            'from_date' => $validated['from_date'],
            'to_date' => $validated['to_date'],
            'payment_method' => $paymentMethod,
            'user_id' => $userId,
            'bank_id' => $bankId,
        ];
    }

    /**
     * @param  array{from_date: string, to_date: string, payment_method: string, user_id: int|null, bank_id: int|null}  $filters
     * @return array{
     *     rows: Collection<int, array{name: string, credit: float, debit: float, net: float}>,
     *     totals: array{credit: float, debit: float, net: float}
     * }
     */
    public static function build(array $filters): array
    {
        $aggregates = self::transactionQuery($filters)
            ->selectRaw('account_head_id')
            ->selectRaw("SUM(CASE WHEN type = ? THEN amount ELSE 0 END) as credit_total", [CashTransaction::TYPE_CREDIT])
            ->selectRaw("SUM(CASE WHEN type = ? THEN amount ELSE 0 END) as debit_total", [CashTransaction::TYPE_DEBIT])
            ->groupBy('account_head_id')
            ->get()
            ->keyBy('account_head_id');

        $rows = AccountHead::query()
            ->orderBy('name')
            ->get()
            ->map(function (AccountHead $head) use ($aggregates) {
                $credit = self::money($aggregates->get($head->id)?->credit_total ?? 0);
                $debit = self::money($aggregates->get($head->id)?->debit_total ?? 0);

                return [
                    'name' => $head->name,
                    'credit' => $credit,
                    'debit' => $debit,
                    'net' => self::money($credit - $debit),
                ];
            })
            ->values();

        return [
            'rows' => $rows,
            'totals' => [
                'credit' => self::money($rows->sum('credit')),
                'debit' => self::money($rows->sum('debit')),
                'net' => self::money($rows->sum('net')),
            ],
        ];
    }

    /**
     * @return Collection<int, User>
     */
    public static function cashUsers(): Collection
    {
        return User::query()
            ->whereIn('role', [User::ROLE_ADMIN, User::ROLE_EXECUTIVE])
            ->orderBy('name')
            ->get();
    }

    /**
     * @return Collection<int, User>
     */
    public static function banks(): Collection
    {
        return User::banks()->orderBy('name')->get();
    }

    /**
     * @param  array{from_date: string, to_date: string, payment_method: string, user_id: int|null, bank_id: int|null}  $filters
     */
    private static function transactionQuery(array $filters)
    {
        $query = CashTransaction::query()
            ->whereDate('transaction_date', '>=', $filters['from_date'])
            ->whereDate('transaction_date', '<=', $filters['to_date']);

        if ($filters['payment_method'] === self::METHOD_CASH) {
            $query->where('mode', CashTransaction::MODE_CASH);

            if ($filters['user_id']) {
                $query->where('user_id', $filters['user_id']);
            }
        }

        if ($filters['payment_method'] === self::METHOD_BANK) {
            $query->where('mode', CashTransaction::MODE_BANK);

            if ($filters['bank_id']) {
                $query->where('user_id', $filters['bank_id']);
            }
        }

        return $query;
    }

    private static function money(mixed $value): float
    {
        return round((float) $value, 2);
    }
}
