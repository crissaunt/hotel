<?php

namespace App\Http\Controllers\Api;

use App\Actions\Reservations\CreateReservation;
use App\Enums\ReservationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\AvailabilityRequest;
use App\Http\Requests\PublicReservationRequest;
use App\Models\PropertySetting;
use App\Models\RoomType;
use App\Services\RoomAvailability;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

/**
 * The guest-facing booking website. No login: it only shows what is bookable and creates confirmed, unguaranteed bookings.
 */
class PublicBookingController extends Controller
{
    public function availability(AvailabilityRequest $request, RoomAvailability $availability): JsonResponse
    {
        $checkIn = CarbonImmutable::parse($request->validated('check_in'));
        $checkOut = CarbonImmutable::parse($request->validated('check_out'));
        $nights = (int) $checkIn->diffInDays($checkOut);
        $vat = PropertySetting::current()->vat_rate;

        $types = RoomType::query()->where('is_active', true)->orderBy('name')->get()
            ->map(function (RoomType $type) use ($availability, $checkIn, $checkOut, $nights, $vat) {
                $rate = $type->bestAvailableRate($checkIn);
                $subtotal = Money::cents($rate) * $nights;

                return [
                    'room_type_id' => $type->id,
                    'room_type' => $type->name,
                    'description' => $type->description,
                    'bed_setup' => $type->bed_setup,
                    'max_occupancy' => $type->max_occupancy,
                    'available' => $availability->unsoldCount($type, $checkIn, $checkOut),
                    'nightly_rate' => $rate,
                    'nights' => $nights,
                    'total_with_tax' => Money::format($subtotal + Money::tax($subtotal, $vat)),
                    // Every meal plan on sale for this room, priced for the whole stay.
                    'rate_plans' => collect($type->ratePlanOptions($checkIn))->map(function (array $plan) use ($nights, $vat) {
                        $planSubtotal = Money::cents($plan['rate']) * $nights;

                        return [...$plan, 'total_with_tax' => Money::format($planSubtotal + Money::tax($planSubtotal, $vat))];
                    })->all(),
                ];
            })
            ->filter(fn (array $type) => $type['nightly_rate'] !== null && $type['available'] > 0)
            ->values();

        return response()->json(['data' => $types]);
    }

    public function store(PublicReservationRequest $request, CreateReservation $createReservation): JsonResponse
    {
        $type = RoomType::query()->findOrFail($request->validated('room_type_id'));
        $guests = (int) $request->validated('adults') + (int) $request->validated('children', 0);
        if ($type->max_occupancy && $guests > $type->max_occupancy) {
            return response()->json(['message' => "{$type->name} rooms sleep up to {$type->max_occupancy} guests."], 422);
        }

        $reservation = $createReservation->handle([
            'guest' => $request->validated('guest'),
            'room_type_id' => $type->id,
            'check_in' => $request->validated('check_in'),
            'check_out' => $request->validated('check_out'),
            'adults' => $request->validated('adults'),
            'children' => $request->validated('children', 0),
            'rate_plan_code' => $request->validated('rate_plan_code'),
            'status' => ReservationStatus::Confirmed->value,
            'booking_source' => 'Website',
            'purpose' => 'Leisure',
            'special_requests' => $request->validated('note'),
        ]);

        return response()->json(['data' => [
            'confirmation_number' => $reservation->confirmation_number,
            'room_type' => $type->name,
            'check_in' => $reservation->check_in->toDateString(),
            'check_out' => $reservation->check_out->toDateString(),
            'nightly_rate' => $reservation->nightly_rate,
            'meal_plan' => $reservation->meal_plan?->value,
            'meal_plan_label' => $reservation->meal_plan?->label(),
            'included_meals' => $reservation->included_meals ?? [],
            'guest' => $reservation->leadGuest->full_name,
            'email' => $reservation->leadGuest->email,
        ]], 201);
    }
}
