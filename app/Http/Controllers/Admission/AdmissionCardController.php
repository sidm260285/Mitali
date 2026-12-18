<?php

namespace App\Http\Controllers\Admission;

use App\Http\Controllers\Controller;
use App\Http\Requests\AssignAdmissionCardRequest;
use App\Http\Requests\ReleaseAdmissionCardRequest;
use App\Models\Admission;
use App\Services\RfidCardService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

class AdmissionCardController extends Controller
{
    public function __construct(
        private RfidCardService $rfidCards,
    ) {}

    public function release(ReleaseAdmissionCardRequest $request, Admission $admission): RedirectResponse
    {
        $this->rfidCards->release($admission, $request->string('status')->toString(), $request->user());

        return $this->backToList($request->user()->isAdmin(), $admission, 'Card updated.');
    }

    public function assign(AssignAdmissionCardRequest $request, Admission $admission): RedirectResponse
    {
        $result = $this->rfidCards->inspect($request->string('card_number')->toString());

        if ($result['error'] || ! $result['card']) {
            throw ValidationException::withMessages([
                'card_number' => $result['error'] ?? 'This card is not registered.',
            ]);
        }

        $this->rfidCards->assign($result['card'], $admission, $request->user(), 'card_number');

        return $this->backToList($request->user()->isAdmin(), $admission, 'Card assigned.');
    }

    private function backToList(bool $isAdmin, Admission $admission, string $message): RedirectResponse
    {
        $prefix = $isAdmin ? 'admin' : 'executive';

        return redirect()
            ->route($prefix.'.admission.list', ['session_id' => $admission->session_id])
            ->with('success', $message);
    }
}
