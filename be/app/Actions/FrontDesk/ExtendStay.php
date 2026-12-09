<?php

namespace App\Actions\FrontDesk;

use App\Enums\ReservationStatus;
use App\Exceptions\FrontOfficeRuleException;
use App\Models\Reservation;
use App\Services\ReservationChangeLog;
use App\Services\RoomAvailability;
use Illuminate\Support\Facades\DB;

class ExtendStay
{
    public function __construct(private RoomAvailability $availability, private ReservationChangeLog $log) {}

    /** Adds nights to an in-house stay when the same room is free for them. Night audit posts the extra nights. */
    public function handle(Reservation $reservation, int $nights): Reservation
    {
        if ($reservation->status !== ReservationStatus::InHouse) {
            throw new FrontOfficeRuleException('Only an in-house stay can be extended.');
        }

        return DB::transaction(function () use ($reservation, $nights) {
            $room = $reservation->reservationRooms()->with('room')->firstOrFail()->room;
            $newCheckOut = $reservation->check_out->addDays($nights);
            if ($room) {
                $this->availability->claim($room, $reservation->check_out, $newCheckOut, $reservation->id, $reservation->adults + $reservation->children, alreadyOccupied: true);
            }
            $fromOut = $reservation->check_out;
            $reservation->update(['check_out' => $newCheckOut]);
            $this->log->recordDates($reservation, $reservation->check_in, $fromOut, $reservation->check_in, $newCheckOut);

            return $reservation->fresh(['reservationRooms.room']);
        });
    }
}
