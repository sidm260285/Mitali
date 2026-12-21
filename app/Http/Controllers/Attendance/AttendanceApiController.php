<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\User;
use App\Services\AttendanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AttendanceApiController extends Controller
{
    public function __construct(
        private AttendanceService $attendance,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $admin = $this->adminRecorder();

        if (! $admin) {
            return response()->json([
                'ok' => false,
                'code' => 'server_unavailable',
                'message' => 'Attendance server is not reachable.',
                'member_name' => null,
                'wait_seconds' => (int) config('app.attendance.fail_wait_seconds', 5),
            ], 503);
        }

        $cardNumber = trim((string) $request->input('rfid', $request->input('card_number', '')));

        return response()->json(
            $this->attendance->mark($cardNumber, $admin, Attendance::SOURCE_API)
        );
    }

    private function adminRecorder(): ?User
    {
        return User::query()
            ->where('role', User::ROLE_ADMIN)
            ->where('is_active', true)
            ->orderByRaw("CASE WHEN username = 'admin' THEN 0 ELSE 1 END")
            ->orderBy('id')
            ->first();
    }
}
