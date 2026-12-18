<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Services\AttendanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AttendanceController extends Controller
{
    public function __construct(
        private AttendanceService $attendance,
    ) {}

    public function index(): View
    {
        return view('attendance.index', [
            'storeUrl' => route($this->routePrefix().'.attendance.store'),
            'failWaitSeconds' => (int) config('app.attendance.fail_wait_seconds', 5),
            'successWaitSeconds' => (int) config('app.attendance.success_wait_seconds', 2),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $cardNumber = trim((string) $request->input('rfid', $request->input('card_number', '')));

        return response()->json(
            $this->attendance->mark($cardNumber, $request->user(), Attendance::SOURCE_BROWSER)
        );
    }

    private function routePrefix(): string
    {
        return auth()->user()?->isAdmin() ? 'admin' : 'executive';
    }
}
