<?php

namespace App\Http\Controllers\Api;

use App\Actions\Folios\UpdateRouting;
use App\Actions\Reservations\SetNightlyRates;
use App\Http\Controllers\Controller;
use App\Http\Requests\NightlyRatesRequest;
use App\Http\Requests\RoutingRequest;
use App\Http\Resources\ReservationResource;
use App\Models\Reservation;

class ReservationBillingController extends Controller
{
    public function nightlyRates(NightlyRatesRequest $request, Reservation $reservation, SetNightlyRates $setNightlyRates): ReservationResource
    {
        return new ReservationResource($setNightlyRates->handle($reservation, $request->validated('nights'))->load('leadGuest'));
    }

    public function routing(RoutingRequest $request, Reservation $reservation, UpdateRouting $updateRouting): ReservationResource
    {
        return new ReservationResource($updateRouting->handle($reservation, $request->validated('routing'))->load(['leadGuest', 'company']));
    }
}
