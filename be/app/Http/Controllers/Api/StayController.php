<?php

namespace App\Http\Controllers\Api;

use App\Actions\FrontDesk\ArrangeLateCheckout;
use App\Actions\FrontDesk\ChangeDeparture;
use App\Actions\FrontDesk\CheckInGuest;
use App\Actions\FrontDesk\CheckOutGuest;
use App\Actions\FrontDesk\ExtendStay;
use App\Http\Controllers\Controller;
use App\Http\Requests\CheckInRequest;
use App\Http\Requests\CheckOutRequest;
use App\Http\Requests\ExtendStayRequest;
use App\Http\Resources\ReservationResource;
use App\Models\Reservation;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

class StayController extends Controller
{
    public function checkIn(CheckInRequest $request, Reservation $reservation, CheckInGuest $checkIn): ReservationResource
    {
        return new ReservationResource($checkIn->handle($reservation, $request->validated(), $request->user()));
    }

    public function checkOut(CheckOutRequest $request, Reservation $reservation, CheckOutGuest $checkOut): ReservationResource
    {
        return new ReservationResource($checkOut->handle($reservation, $request->user(), $request->validated('notes')));
    }

    public function extend(ExtendStayRequest $request, Reservation $reservation, ExtendStay $extendStay): ReservationResource
    {
        return new ReservationResource($extendStay->handle($reservation, $request->integer('nights'))->load('leadGuest'));
    }

    /** Moves an in-house guest's departure: a later date extends the stay, an earlier one shortens it. */
    public function departure(Request $request, Reservation $reservation, ChangeDeparture $changeDeparture): ReservationResource
    {
        $checkOut = $request->validate(['check_out' => ['required', 'date']])['check_out'];

        return new ReservationResource($changeDeparture->handle($reservation, CarbonImmutable::parse($checkOut))->load('leadGuest'));
    }

    /** Arranges a late check-out, posting any agreed fee. No time withdraws it. */
    public function lateCheckout(Request $request, Reservation $reservation, ArrangeLateCheckout $arrange): ReservationResource
    {
        $data = $request->validate([
            'time' => ['present', 'nullable', 'date_format:H:i'],
            'fee' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
        ]);
        $fee = isset($data['fee']) ? (string) $data['fee'] : null;

        return new ReservationResource($arrange->handle($reservation, $data['time'], $fee, $request->user())->load('leadGuest'));
    }
}
