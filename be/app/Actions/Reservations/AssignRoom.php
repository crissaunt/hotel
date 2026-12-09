<?php

namespace App\Actions\Reservations;

use App\Enums\ReservationChangeType;
use App\Exceptions\FrontOfficeRuleException;
use App\Models\Reservation;
use App\Models\Room;
use App\Services\ReservationChangeLog;
use App\Services\RoomAvailability;
use Illuminate\Support\Facades\DB;

class AssignRoom
{
    public function __construct(private RoomAvailability $availability, private ReservationChangeLog $log) {}

    /**
     * Puts a room on an arriving booking: able to take the party and free for every night (see RoomAvailability::claim).
     * A room of another type is an upgrade: it needs a reason, keeps the booked rate, and is noted on the booking.
     */
    public function handle(Reservation $reservation, Room $room, ?string $upgradeReason = null): Reservation
    {
        if (! $reservation->status->isArrivalPending()) {
            throw new FrontOfficeRuleException('Rooms are assigned before arrival. Use a room transfer for a guest who is already in house.');
        }

        return DB::transaction(function () use ($reservation, $room, $upgradeReason) {
            $reservationRoom = $reservation->reservationRooms()->with('room')->firstOrFail();
            $previous = $reservationRoom->room;

            $isUpgrade = $room->room_type_id !== $reservationRoom->room_type_id;
            $upgradeReason = trim((string) $upgradeReason);
            if ($isUpgrade && $upgradeReason === '') {
                throw new FrontOfficeRuleException("Room {$room->number} is a different room type from the one booked. Give a reason for the upgrade.");
            }

            $room = $this->availability->claim($room, $reservation->check_in, $reservation->check_out, $reservation->id, $reservation->adults + $reservation->children);

            if ($isUpgrade) {
                $room->loadMissing('roomType');
                $reservationRoom->loadMissing('roomType');
                $note = sprintf(
                    '%s: room type changed from %s to %s (room %s). Reason: %s. Rate kept at the booked rate.',
                    now()->format('d M Y'),
                    $reservationRoom->roomType?->name ?? 'booked type',
                    $room->roomType?->name ?? 'new type',
                    $room->number,
                    $upgradeReason,
                );
                $reservation->update([
                    'internal_notes' => trim(($reservation->internal_notes ? $reservation->internal_notes."\n" : '').$note),
                ]);
            }

            // The room type follows the room, so availability counts stay right after an upgrade.
            $reservationRoom->update([
                'room_id' => $room->id,
                'room_type_id' => $room->room_type_id,
                'assignment_method' => $isUpgrade ? 'Upgrade' : 'Manual',
            ]);

            // Putting the first room on a booking is not an amendment; swapping it for another one is.
            if ($previous && ! $previous->is($room)) {
                $this->log->record($reservation, ReservationChangeType::Room, "Room {$previous->number} → {$room->number}");
            }

            return $reservation->load('reservationRooms.room');
        });
    }
}
