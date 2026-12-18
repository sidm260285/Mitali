<?php

namespace App\Http\Controllers\Admission;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreFormSellRequest;
use App\Models\Session;
use App\Models\User;
use App\Services\AdmissionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class FormSellController extends Controller
{
    public function __construct(
        private AdmissionService $admissionService,
    ) {}

    public function create(): View
    {
        $sessions = Session::query()
            ->whereIn('status', [Session::STATUS_CURRENT, Session::STATUS_UPCOMING])
            ->where('form_fee', '>', 0)
            ->orderByRaw("FIELD(status, 'current', 'upcoming')")
            ->orderBy('name')
            ->get();

        return view('admission.form-sell', [
            'sessions' => $sessions,
            'banks' => User::banks()->active()->orderBy('name')->get(),
        ]);
    }

    public function store(StoreFormSellRequest $request): RedirectResponse
    {
        $session = Session::query()->findOrFail($request->integer('session_id'));

        $this->admissionService->sellForm(
            $session,
            $request->string('buyer_name')->toString(),
            $request->safe()->only(['payment_mode', 'bank_id', 'transaction_id']),
            $request->user(),
        );

        $prefix = $request->user()->isAdmin() ? 'admin' : 'executive';

        return redirect()
            ->route($prefix.'.admission.form-sell')
            ->with('success', 'Form sold successfully.');
    }
}
