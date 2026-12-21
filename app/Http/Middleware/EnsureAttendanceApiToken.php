<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAttendanceApiToken
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $configured = (string) config('app.attendance.api_token', '');
        $urlToken = (string) $request->route('token', '');
        $headerToken = (string) $request->header('X-Attendance-Token', '');

        if ($configured === ''
            || ! hash_equals($configured, $urlToken)
            || ! hash_equals($configured, $headerToken)
        ) {
            return response()->json([
                'ok' => false,
                'code' => 'unauthorized',
                'message' => 'Unauthorized',
                'member_name' => null,
                'wait_seconds' => (int) config('app.attendance.fail_wait_seconds', 5),
            ], 401);
        }

        return $next($request);
    }
}
