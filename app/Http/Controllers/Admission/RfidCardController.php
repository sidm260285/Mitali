<?php

namespace App\Http\Controllers\Admission;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreRfidCardRequest;
use App\Models\RfidCard;
use App\Models\Session;
use App\Services\RfidCardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RfidCardController extends Controller
{
    public function __construct(
        private RfidCardService $rfidCards,
    ) {}

    public function index(Request $request): View
    {
        $query = RfidCard::query()
            ->with(['admission.session'])
            ->orderByDesc('id');

        if ($request->filled('card_number')) {
            $number = $request->string('card_number')->toString();
            $query->where('card_number', 'like', '%'.$number.'%');
        }

        if ($request->filled('status') && in_array($request->input('status'), RfidCard::statuses(), true)) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('session_id')) {
            $sessionId = $request->integer('session_id');
            $query->whereHas('admission', fn ($admission) => $admission->where('session_id', $sessionId));
        }

        return view('admission.rfid-cards.index', [
            'cards' => $query->paginate(25)->withQueryString(),
            'sessions' => Session::query()->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        return view('admission.rfid-cards.create');
    }

    public function store(StoreRfidCardRequest $request): RedirectResponse
    {
        $this->rfidCards->register($request->string('card_number')->toString(), $request->user());

        $prefix = $request->user()->isAdmin() ? 'admin' : 'executive';

        return redirect()
            ->route($prefix.'.admission.rfid-cards.create')
            ->with('success', 'Card registered.');
    }

    public function history(RfidCard $rfidCard): View
    {
        $rfidCard->load(['histories.user', 'histories.admission']);

        return view('admission.rfid-cards.history', [
            'card' => $rfidCard,
        ]);
    }

    public function markFree(Request $request, RfidCard $rfidCard): RedirectResponse
    {
        $this->rfidCards->markFree($rfidCard, $request->user());

        $prefix = $request->user()->isAdmin() ? 'admin' : 'executive';

        return redirect()
            ->route($prefix.'.admission.rfid-cards.index')
            ->with('success', 'Card marked free.');
    }

    public function lookup(Request $request): JsonResponse
    {
        $number = trim((string) $request->input('card_number', ''));

        if ($number === '') {
            return response()->json(['error' => 'Tap a card.']);
        }

        $result = $this->rfidCards->inspect($number);

        if ($result['error']) {
            return response()->json(['error' => $result['error']]);
        }

        return response()->json([
            'id' => $result['card']->id,
            'card_number' => $result['card']->card_number,
        ]);
    }
}
