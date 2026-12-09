<?php

namespace App\Http\Controllers\Api;

use App\Actions\Folios\PostCharge;
use App\Actions\Folios\RecordFolioPayment;
use App\Actions\Folios\RefundPayment;
use App\Enums\FolioWindow;
use App\Enums\PaymentMethod;
use App\Enums\ReservationStatus;
use App\Exceptions\FrontOfficeRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\PostChargeRequest;
use App\Http\Requests\RecordPaymentRequest;
use App\Http\Requests\ReservationPaymentRequest;
use App\Http\Resources\FolioEntryResource;
use App\Http\Resources\FolioResource;
use App\Http\Resources\PaymentResource;
use App\Models\Folio;
use App\Models\Reservation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class FolioController extends Controller
{
    /** Both billing windows of a stay, with every line, payment and the window totals. */
    public function index(Reservation $reservation): AnonymousResourceCollection
    {
        $folios = $reservation->folios()->with(['entries' => fn ($query) => $query->orderBy('entry_date')->orderBy('id'), 'payments', 'reservation'])->orderBy('window')->get();

        return FolioResource::collection($folios);
    }

    public function charge(PostChargeRequest $request, Reservation $reservation, PostCharge $postCharge): JsonResponse
    {
        $entry = $postCharge->handle($reservation, $request->validated(), $request->user());

        return (new FolioEntryResource($entry))->response()->setStatusCode(201);
    }

    /**
     * Takes a payment for a stay by billing window. Before check-in this is a deposit: the window's folio is opened for it.
     */
    public function reservationPayment(ReservationPaymentRequest $request, Reservation $reservation, RecordFolioPayment $recordPayment): JsonResponse
    {
        if (! in_array($reservation->status, [ReservationStatus::Pending, ReservationStatus::Confirmed, ReservationStatus::InHouse], true)) {
            throw new FrontOfficeRuleException("This booking is {$reservation->status->value}. Take payment for a closed stay on its company invoice.");
        }
        $window = FolioWindow::from($request->validated('window') ?? FolioWindow::Guest->value);
        if ($window === FolioWindow::Company && ! $reservation->hasCompanyWindow()) {
            throw new FrontOfficeRuleException('This stay has no company window.');
        }

        $payment = $recordPayment->handle(
            $reservation->folioFor($window),
            PaymentMethod::from($request->validated('method')),
            (string) $request->validated('amount'),
            $request->validated('reference'),
            $request->user(),
        );

        return (new PaymentResource($payment))->response()->setStatusCode(201);
    }

    public function payment(RecordPaymentRequest $request, Folio $folio, RecordFolioPayment $recordPayment): JsonResponse
    {
        $payment = $recordPayment->handle(
            $folio,
            PaymentMethod::from($request->validated('method')),
            (string) $request->validated('amount'),
            $request->validated('reference'),
            $request->user(),
        );

        return (new PaymentResource($payment))->response()->setStatusCode(201);
    }

    /** Pays money back out of a window: an overpayment, or a service the guest is no longer charged for. */
    public function refund(RecordPaymentRequest $request, Folio $folio, RefundPayment $refund): JsonResponse
    {
        $payment = $refund->handle(
            $folio,
            PaymentMethod::from($request->validated('method')),
            (string) $request->validated('amount'),
            (string) $request->validated('reference'),
            $request->user(),
        );

        return (new PaymentResource($payment))->response()->setStatusCode(201);
    }
}
