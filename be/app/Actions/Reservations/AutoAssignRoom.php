<?php

namespace App\Actions\Reservations;

use App\Enums\AssignmentMethod;
use App\Exceptions\FrontOfficeRuleException;
use App\Models\Reservation;
use App\Models\Room;
use App\Services\BusinessDate;
use App\Services\RoomAvailability;
use Illuminate\Support\Facades\DB;

class AutoAssignRoom
{
    public function __construct(private RoomAvailability $availability, private BusinessDate $businessDate) {}

    /**
     * Picks a room of the booked type for an arriving booking: ready rooms first for a same-day arrival,
     * then the requested building and floor, then room number. The upgrade path stays manual.
     */
    public function handle(Reservation $reservation): Reservation
    {
        if (! $reservation->status->isArrivalPending()) {
            throw new FrontOfficeRuleException('Rooms are assigned before arrival. Use a room transfer for a guest who is already in house.');
        }

        $guests = $reservation->adults + $reservation->children;

        return DB::transaction(function () use ($reservation, $guests) {
            $reservationRoom = $reservation->reservationRooms()->with('roomType')->firstOrFail();
            $type = $reservationRoom->roomType;

            if ($type->max_occupancy < $guests) {
                throw new FrontOfficeRuleException("{$type->name} rooms sleep {$type->max_occupancy}. This booking has {$guests} guests. Choose a larger room type.");
            }

            $candidates = $this->availability->freeRooms($reservation->check_in, $reservation->check_out, $type, $reservation->id);

            $arrivingToday = $reservation->check_in->lte($this->businessDate->today());
            $occupied = $this->availability->occupiedRoomIds();
            $maintenance = $this->availability->roomIdsUnderMaintenance();
            $ready = fn (Room $room): bool => $this->availability->statusCode($room, $occupied, $maintenance)->isSellable();

            $ranked = $candidates->sortBy([
                fn (Room $a, Room $b) => $arrivingToday ? (int) $ready($b) <=> (int) $ready($a) : 0,
                fn (Room $a, Room $b) => $this->preferenceScore($b, $reservation) <=> $this->preferenceScore($a, $reservation),
                fn (Room $a, Room $b) => strnatcmp($a->number, $b->number),
            ]);

            foreach ($ranked as $candidate) {
                try {
                    $room = $this->availability->claim($candidate, $reservation->check_in, $reservation->check_out, $reservation->id, $guests);
                } catch (FrontOfficeRuleException) {
                    // Taken or blocked since the list was read: try the next room. claim() throws before any write.
                    continue;
                }

                $hadRoom = $reservationRoom->room_id !== null;
                $reservationRoom->update(['room_id' => $room->id, 'assignment_method' => AssignmentMethod::Automatic->value]);
                if ($hadRoom) {
                    $reservation->update(['pre_arrival_room_blocked' => false]);
                }

                return $reservation->load('reservationRooms.room');
            }

            throw new FrontOfficeRuleException("No {$type->name} room is free for every night of this stay. Assign one manually or offer another room type.");
        });
    }

    /** Building match counts 2, floor match 1. */
    private function preferenceScore(Room $room, Reservation $reservation): int
    {
        $score = 0;
        if ($reservation->preferred_building !== null && $room->building === $reservation->preferred_building) {
            $score += 2;
        }
        if ($reservation->preferred_floor !== null && (int) $room->floor === (int) $reservation->preferred_floor) {
            $score += 1;
        }

        return $score;
    }
}
