<?php

namespace App\Actions\FrontDesk;

use App\Enums\HousekeepingStatus;
use App\Enums\Occupancy;
use App\Enums\ReservationChangeType;
use App\Enums\ReservationStatus;
use App\Exceptions\FrontOfficeRuleException;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use App\Services\BusinessDate;
use App\Services\ReservationChangeLog;
use App\Services\RoomAvailability;
use Illuminate\Support\Facades\DB;

class TransferRoom
{
    public function __construct(private RoomAvailability $availability, private BusinessDate $businessDate, private ReservationChangeLog $log) {}

    /** Moves an in-house guest to another vacant clean room that is free for the rest of the stay. The old room goes to housekeeping. */
    public function handle(Reservation $reservation, Room $destination, string $reason, User $user): Reservation
    {
        if ($reservation->status !== ReservationStatus::InHouse) {
            throw new FrontOfficeRuleException('Only an in-house guest can be moved to another room.');
        }

        return DB::transaction(function () use ($reservation, $destination, $reason, $user) {
            $reservationRoom = $reservation->reservationRooms()->with('room')->firstOrFail();
            $origin = $reservationRoom->room;

            if ($origin && $origin->is($destination)) {
                throw new FrontOfficeRuleException('The guest is already in that room.');
            }
            $remainingFrom = $this->businessDate->today()->max($reservation->check_in);
            $destination = $this->availability->claim($destination, $remainingFrom, $reservation->check_out, $reservation->id, $reservation->adults + $reservation->children);
            if (! $this->availability->statusCode($destination)->isSellable()) {
                throw new FrontOfficeRuleException("Room {$destination->number} is not a vacant clean room free for the rest of this stay.");
            }

            $reservationRoom->update(['room_id' => $destination->id, 'room_type_id' => $destination->room_type_id]);
            $destination->update(['housekeeping_occupancy' => Occupancy::Occupied]);
            $origin?->update(['housekeeping_occupancy' => Occupancy::Vacant, 'housekeeping_status' => HousekeepingStatus::Dirty]);
            $reservation->roomTransfers()->create([
                'from_room_id' => $origin?->id,
                'to_room_id' => $destination->id,
                'transferred_by' => $user->id,
                'transferred_at' => now(),
                'reason' => $reason,
            ]);

            $this->log->record($reservation, ReservationChangeType::Room, sprintf('Room %s → %s (%s)', $origin?->number ?? 'none', $destination->number, $reason));

            return $reservation->fresh(['reservationRooms.room', 'roomTransfers']);
        });
    }
}
