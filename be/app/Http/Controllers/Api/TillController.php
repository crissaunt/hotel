<?php

namespace App\Http\Controllers\Api;

use App\Actions\Cashiering\CloseTill;
use App\Actions\Cashiering\EnsureTillOpen;
use App\Actions\Cashiering\OpenTill;
use App\Enums\CashierShift;
use App\Enums\TillStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\CloseTillRequest;
use App\Http\Requests\OpenTillRequest;
use App\Http\Resources\PaymentResource;
use App\Http\Resources\PettyExpenseResource;
use App\Http\Resources\TillSessionResource;
use App\Models\TillSession;
use App\Services\CashDrawer;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TillController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate(['business_date' => ['nullable', 'date']]);

        return TillSessionResource::collection(TillSession::query()
            ->with(['openedBy', 'closedBy'])
            ->when($request->date('business_date'), fn ($query, $date) => $query->whereDate('business_date', $date))
            ->latest('opened_at')->latest('id')
            ->paginate(50));
    }

    public function store(OpenTillRequest $request, OpenTill $openTill): JsonResponse
    {
        $till = $openTill->handle(
            $request->user(),
            $request->validated('name'),
            CashierShift::from($request->validated('shift')),
            (string) $request->validated('opening_amount'),
            $request->validated('opening_notes'),
        );

        return (new TillSessionResource($till->load('openedBy')))->response()->setStatusCode(201);
    }

    public function ensureOpen(Request $request, EnsureTillOpen $ensureTillOpen): TillSessionResource
    {
        return new TillSessionResource($ensureTillOpen->handle($request->user())->load('openedBy'));
    }

    /** The shift report: every payment and petty expense that went through this till. */
    public function show(TillSession $till, CashDrawer $drawer): JsonResponse
    {
        $till->load(['openedBy', 'closedBy', 'payments.receivedBy', 'pettyExpenses.cashier']);

        return response()->json([
            'data' => (new TillSessionResource($till))->resolve(),
            'payments' => PaymentResource::collection($till->payments)->resolve(),
            'petty_expenses' => PettyExpenseResource::collection($till->pettyExpenses)->resolve(),
            'taken' => Money::format($till->payments->where('status', 'Posted')->sum(fn ($payment) => Money::cents($payment->amount))),
            'expected_cash' => $till->status === TillStatus::Closed ? $till->expected_amount : null,
        ]);
    }

    public function close(CloseTillRequest $request, TillSession $till, CloseTill $closeTill): TillSessionResource
    {
        return new TillSessionResource($closeTill->handle(
            $till,
            (string) $request->validated('counted_amount'),
            $request->validated('variance_note'),
            $request->user(),
        )->load(['openedBy', 'closedBy']));
    }
}
