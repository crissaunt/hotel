<?php

namespace App\Actions\Reservations;

use App\Enums\AssignmentMethod;
use App\Exceptions\FrontOfficeRuleException;
use App\Models\Reservation;
use Illuminate\Support\Facades\DB;

class UnassignRoom
{
    /** Takes the room off a booking that has not arrived, so it goes back to Assign later. */
    public function handle(Reservation $reservation): Reservation
    {
        if (! $reservation->status->isArrivalPending()) {
            throw new FrontOfficeRuleException('Only a booking that has not arrived can go back to Assign later.');
        }

        return DB::transaction(function () use ($reservation) {
            $reservation->reservationRooms()->firstOrFail()->update([
                'room_id' => null,
                'assignment_method' => AssignmentMethod::Unassigned->value,
            ]);
            $reservation->update(['pre_arrival_room_blocked' => false]);

            return $reservation->load('reservationRooms.room');
        });
    }
}
