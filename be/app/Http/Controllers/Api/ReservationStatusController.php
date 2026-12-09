<?php

namespace App\Http\Controllers\Api;

use App\Actions\Reservations\CancelReservation;
use App\Actions\Reservations\MarkNoShow;
use App\Actions\Reservations\ReinstateReservation;
use App\Http\Controllers\Controller;
use App\Http\Requests\CancelReservationRequest;
use App\Http\Resources\ReservationResource;
use App\Models\Reservation;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReservationStatusController extends Controller
{
    public function cancel(CancelReservationRequest $request, Reservation $reservation, CancelReservation $cancel): JsonResponse
    {
        $fee = $cancel->handle($reservation, $request->validated('reason'), $request->user());

        return $this->respond($reservation, $fee);
    }

    public function noShow(Request $request, Reservation $reservation, MarkNoShow $markNoShow): JsonResponse
    {
        $fee = $markNoShow->handle($reservation, $request->user());

        return $this->respond($reservation, $fee);
    }

    /** Brings back a cancelled or no-show booking, or confirms one from the waitlist. */
    public function reinstate(Request $request, Reservation $reservation, ReinstateReservation $reinstate): JsonResponse
    {
        $reinstate->handle($reservation, $request->user());

        return $this->respond($reservation, 0);
    }

    private function respond(Reservation $reservation, int $fee): JsonResponse
    {
        return (new ReservationResource($reservation->fresh(['leadGuest', 'company', 'reservationRooms.room'])))
            ->additional(['policy_fee' => Money::format($fee)])
            ->response();
    }
}
