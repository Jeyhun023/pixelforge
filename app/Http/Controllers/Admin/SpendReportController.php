<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SpendReportRequest;
use App\Reports\SpendReport;
use Inertia\Inertia;
use Inertia\Response;

class SpendReportController extends Controller
{
    public function __invoke(SpendReportRequest $request, SpendReport $report): Response
    {
        [$from, $to] = $request->range();

        return Inertia::render('admin/SpendReport', [
            'filters' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
            ],
            'report' => $report->build($from, $to),
        ]);
    }
}
