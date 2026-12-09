<?php

namespace App\Services;

use App\Enums\HousekeepingStatus;
use App\Enums\ReservationStatus;
use App\Enums\RoomStatusCode;
use App\Exceptions\FrontOfficeRuleException;
use App\Models\MaintenanceRequest;
use App\Models\Reservation;
use App\Models\ReservationRoom;
use App\Models\Room;
use App\Models\RoomBlock;
use App\Models\RoomType;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * The single source of truth for which rooms are free and what state they are in.
 * Assignment, transfers, check-in and the room board all ask this class.
 */
class RoomAvailability
{
    public function __construct(private BusinessDate $businessDate) {}

    public function isRoomFree(Room $room, CarbonInterface $checkIn, CarbonInterface $checkOut, ?int $ignoreReservationId = null): bool
    {
        return ! ReservationRoom::query()
            ->where('room_id', $room->id)
            ->whereHas('reservation', function ($query) use ($checkIn, $checkOut, $ignoreReservationId) {
                $query->overlapping($checkIn, $checkOut)
                    ->when($ignoreReservationId, fn ($inner) => $inner->whereKeyNot($ignoreReservationId));
            })
            ->exists();
    }

    /** The earliest-starting active block that touches the stay, if any. */
    public function blockFor(Room $room, CarbonInterface $checkIn, CarbonInterface $checkOut): ?RoomBlock
    {
        return RoomBlock::query()
            ->where('room_id', $room->id)
            ->active($checkIn, $checkOut)
            ->orderBy('starts_on')
            ->first();
    }

    /**
     * Locks the room row and checks it can take the stay. Call inside a DB transaction.
     * Returns the locked room; throws on the first rule that fails.
     */
    public function claim(Room $room, CarbonInterface $checkIn, CarbonInterface $checkOut, ?int $ignoreReservationId = null, int $guests = 0, bool $alreadyOccupied = false): Room
    {
        $room = Room::query()->lockForUpdate()->findOrFail($room->id);
        $room->loadMissing('roomType');

        if ($room->is_out_of_service) {
            throw new FrontOfficeRuleException("Room {$room->number} is out of order.");
        }

        $block = $this->blockFor($room, $checkIn, $checkOut);
        if ($block) {
            throw new FrontOfficeRuleException(sprintf(
                'Room %s is %s until %s.',
                $room->number,
                strtolower($block->kind),
                $block->ends_on->format('d M Y'),
            ));
        }

        // Maintenance and capacity are arrival rules: a guest already in the room keeps it.
        if (! $alreadyOccupied && $checkIn->lessThanOrEqualTo($this->businessDate->today()) && in_array($room->id, $this->roomIdsUnderMaintenance(), true)) {
            throw new FrontOfficeRuleException("Room {$room->number} has an open maintenance job. Choose another room or close the job first.");
        }

        $max = $room->roomType->max_occupancy;
        if (! $alreadyOccupied && $guests > 0 && $guests > $max) {
            throw new FrontOfficeRuleException("Room {$room->number} sleeps {$max}. This booking has {$guests} guests.");
        }

        if (! $this->isRoomFree($room, $checkIn, $checkOut, $ignoreReservationId)) {
            throw new FrontOfficeRuleException("Room {$room->number} is already booked for some of these nights.");
        }

        return $room;
    }

    /** Rooms of a type still unsold for every night of the stay. */
    public function unsoldCount(RoomType $roomType, CarbonInterface $checkIn, CarbonInterface $checkOut, ?int $ignoreReservationId = null): int
    {
        $sellable = $roomType->rooms()
            ->where('is_out_of_service', false)
            ->whereDoesntHave('blocks', fn ($query) => $query->active($checkIn, $checkOut))
            ->count();
        $booked = ReservationRoom::query()
            ->where('room_type_id', $roomType->id)
            ->whereHas('reservation', function ($query) use ($checkIn, $checkOut, $ignoreReservationId) {
                $query->overlapping($checkIn, $checkOut)
                    ->when($ignoreReservationId, fn ($inner) => $inner->whereKeyNot($ignoreReservationId));
            })
            ->count();

        return max(0, $sellable - $booked);
    }

    /**
     * Rooms that are free for the dates, optionally of one type, numbered in order.
     *
     * @return Collection<int, Room>
     */
    public function freeRooms(CarbonInterface $checkIn, CarbonInterface $checkOut, ?RoomType $roomType = null, ?int $ignoreReservationId = null): Collection
    {
        return Room::query()
            ->with('roomType')
            ->where('is_out_of_service', false)
            ->whereDoesntHave('blocks', fn ($query) => $query->active($checkIn, $checkOut))
            ->when($roomType, fn ($query) => $query->where('room_type_id', $roomType->id))
            ->whereDoesntHave('reservationRooms', function ($query) use ($checkIn, $checkOut, $ignoreReservationId) {
                $query->whereHas('reservation', function ($inner) use ($checkIn, $checkOut, $ignoreReservationId) {
                    $inner->overlapping($checkIn, $checkOut)
                        ->when($ignoreReservationId, fn ($q) => $q->whereKeyNot($ignoreReservationId));
                });
            })
            ->orderBy('number')
            ->get();
    }

    /**
     * Room ids with a guest checked in right now.
     *
     * @return array<int, int>
     */
    public function occupiedRoomIds(): array
    {
        return ReservationRoom::query()
            ->whereNotNull('room_id')
            ->whereHas('reservation', fn ($query) => $query->where('status', ReservationStatus::InHouse))
            ->pluck('room_id')
            ->all();
    }

    /**
     * Room ids with an open maintenance job.
     *
     * @return array<int, int>
     */
    public function roomIdsUnderMaintenance(): array
    {
        return MaintenanceRequest::query()->open()->where('blocks_room', true)->whereNotNull('room_id')->pluck('room_id')->all();
    }

    /**
     * Combined status: occupancy from the desk plus condition from housekeeping.
     *
     * @param  array<int, int>|null  $occupiedRoomIds  pass when listing many rooms, to avoid a query per room
     * @param  array<int, int>|null  $maintenanceRoomIds
     */
    public function statusCode(Room $room, ?array $occupiedRoomIds = null, ?array $maintenanceRoomIds = null): RoomStatusCode
    {
        $occupiedRoomIds ??= $this->occupiedRoomIds();
        $maintenanceRoomIds ??= $this->roomIdsUnderMaintenance();

        // A dated Out of order or Out of service block in force today counts the same as the flag or an open job.
        $blockKind = $this->blockToday($room)?->kind;
        if ($room->is_out_of_service || $blockKind === 'Out of order') {
            return RoomStatusCode::OutOfOrder;
        }
        if (in_array($room->id, $maintenanceRoomIds, true) || $blockKind === 'Out of service') {
            return RoomStatusCode::OutOfService;
        }

        $occupied = in_array($room->id, $occupiedRoomIds, true);
        $clean = $room->housekeeping_status === HousekeepingStatus::Clean;
        // Inspected = cleaned and then passed a supervisor's inspection.
        $inspected = $clean && $room->inspected_at !== null;

        return match (true) {
            $occupied && $inspected => RoomStatusCode::OccupiedInspected,
            $occupied && $clean => RoomStatusCode::OccupiedClean,
            $occupied => RoomStatusCode::OccupiedDirty,
            $inspected => RoomStatusCode::VacantInspected,
            $clean => RoomStatusCode::VacantClean,
            $room->housekeeping_status === HousekeepingStatus::PickUp => RoomStatusCode::PickUp,
            default => RoomStatusCode::VacantDirty,
        };
    }

    /** The Out of order or Out of service block covering tonight, if any. Uses the loaded blocks when the board already has them. */
    public function blockToday(Room $room): ?RoomBlock
    {
        $today = $this->businessDate->today();
        $blocks = $room->relationLoaded('blocks') ? $room->blocks : $room->blocks()->whereNull('released_at')->get();

        return $blocks->first(fn (RoomBlock $block) => $block->released_at === null
            && in_array($block->kind, ['Out of order', 'Out of service'], true)
            && ! $block->starts_on->isAfter($today) && $block->ends_on->isAfter($today));
    }

    /** A guest may only be put in a vacant clean room that no other booking holds for their dates. */
    public function canReceiveGuest(Room $room, Reservation $reservation): bool
    {
        return $this->statusCode($room)->isSellable()
            && $this->isRoomFree($room, $reservation->check_in, $reservation->check_out, $reservation->id);
    }
}
