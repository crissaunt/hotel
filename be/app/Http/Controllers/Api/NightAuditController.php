<?php

namespace App\Http\Controllers\Api;

use App\Actions\NightAudit\ProcessNightAuditNoShows;
use App\Actions\NightAudit\RunNightAudit;
use App\Http\Controllers\Controller;
use App\Http\Resources\NightAuditRunResource;
use App\Models\NightAuditRun;
use App\Services\BusinessDate;
use App\Services\NightAuditChecklist;
use App\Services\NightAuditSummary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class NightAuditController extends Controller
{
    /** What still stands between the desk and closing today's business date. */
    public function checklist(NightAuditChecklist $checklist, BusinessDate $businessDate): JsonResponse
    {
        $steps = $checklist->steps();
        $date = $businessDate->today()->toDateString();
        $today = now()->toDateString();
        // A business date later than the calendar date has not happened yet, so it cannot be closed.
        $aheadOfToday = $date > $today;

        return response()->json([
            'business_date' => $date,
            'today' => $today,
            'ahead_of_today' => $aheadOfToday,
            'can_close' => ! $aheadOfToday && collect($steps)->every(fn (array $step) => ! $step['blocking'] || $step['done']),
            'steps' => $steps,
        ]);
    }

    /** Live revenue, tax, cashier, and folio reconciliation for the current business date. */
    public function summary(NightAuditSummary $summary): JsonResponse
    {
        return response()->json(['data' => $summary->forCurrentDate()]);
    }

    /** Batch-marks due pending/confirmed arrivals as no-show during night audit. */
    public function processNoShows(Request $request, ProcessNightAuditNoShows $processNoShows): JsonResponse
    {
        $validated = $request->validate([
            'reservation_ids' => ['nullable', 'array'],
            'reservation_ids.*' => ['integer'],
        ]);

        $processed = $processNoShows->handle($validated['reservation_ids'] ?? null, $request->user());

        return response()->json(['data' => $processed]);
    }

    public function run(Request $request, RunNightAudit $runNightAudit): JsonResponse
    {
        $run = $runNightAudit->handle($request->user());

        return (new NightAuditRunResource($run->load('completedBy')))->response()->setStatusCode(201);
    }

    public function index(): AnonymousResourceCollection
    {
        return NightAuditRunResource::collection(NightAuditRun::query()->with(['completedBy', 'noShows'])->latest('business_date')->paginate(30));
    }
}
