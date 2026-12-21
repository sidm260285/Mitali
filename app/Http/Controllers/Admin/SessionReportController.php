<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\SessionReportQuery;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SessionReportController extends Controller
{
    public function index(Request $request): View
    {
        $sessions = SessionReportQuery::sessions();
        $session = SessionReportQuery::selectedSession($request, $sessions);
        $report = $session ? SessionReportQuery::build($session) : null;

        return view('admin.report.session', [
            'sessions' => $sessions,
            'session' => $session,
            'report' => $report,
        ]);
    }
}
