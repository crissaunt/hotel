<?php

namespace App\Actions\Reservations;

use App\Exceptions\FrontOfficeRuleException;
use App\Models\Reservation;
use App\Models\RoomType;
use App\Services\ReservationChangeLog;
use App\Services\RoomAvailability;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class ChangeStayDates
{
    public function __construct(private RoomAvailability $availability, private ReservationChangeLog $log) {}

    /** Moves an arriving booking to new dates when its room type (and assigned room, if any) is still free. */
    public function handle(Reservation $reservation, CarbonImmutable $checkIn, CarbonImmutable $checkOut): Reservation
    {
        if (! $reservation->status->isArrivalPending()) {
            throw new FrontOfficeRuleException('Only an arriving booking can change dates. Extend an in-house stay instead.');
        }
        if (! $checkOut->isAfter($checkIn)) {
            throw new FrontOfficeRuleException('Check-out must be after check-in.');
        }

        return DB::transaction(function () use ($reservation, $checkIn, $checkOut) {
            $reservationRoom = $reservation->reservationRooms()->with('room')->firstOrFail();
            $roomType = RoomType::query()->lockForUpdate()->findOrFail($reservationRoom->room_type_id);
            if ($this->availability->unsoldCount($roomType, $checkIn, $checkOut, $reservation->id) < 1) {
                throw new FrontOfficeRuleException("No {$roomType->name} rooms are left for the new dates.");
            }
            if ($reservationRoom->room) {
                $this->availability->claim($reservationRoom->room, $checkIn, $checkOut, $reservation->id, $reservation->adults + $reservation->children);
            }
            [$fromIn, $fromOut] = [$reservation->check_in, $reservation->check_out];
            $reservation->update(['check_in' => $checkIn, 'check_out' => $checkOut]);
            $this->log->recordDates($reservation, $fromIn, $fromOut, $checkIn, $checkOut);
            // Per-night prices outside the new stay no longer apply.
            $reservationRoom->nightlyRates()->where(fn ($query) => $query->whereDate('stay_date', '<', $checkIn)->orWhereDate('stay_date', '>=', $checkOut))->delete();

            return $reservation;
        });
    }
}
