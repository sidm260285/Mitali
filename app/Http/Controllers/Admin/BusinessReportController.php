<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\BusinessReportQuery;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BusinessReportController extends Controller
{
    public function index(Request $request): View
    {
        $filters = BusinessReportQuery::filtersFrom($request);
        $report = BusinessReportQuery::build($filters);

        return view('admin.report.business', [
            'filters' => $filters,
            'rows' => $report['rows'],
            'totals' => $report['totals'],
            'cashUsers' => BusinessReportQuery::cashUsers(),
            'banks' => BusinessReportQuery::banks(),
        ]);
    }
}
