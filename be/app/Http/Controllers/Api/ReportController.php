<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\BusinessDate;
use App\Services\Reports\FlashReport;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    /** Manager's flash report for a date (default: the last closed business date). */
    public function flash(Request $request, FlashReport $report, BusinessDate $businessDate): JsonResponse
    {
        $request->validate(['date' => ['nullable', 'date']]);
        $date = $request->filled('date') ? CarbonImmutable::parse($request->string('date')->toString()) : $businessDate->today()->subDay();

        return response()->json(['data' => $report->forDate($date)]);
    }
}
