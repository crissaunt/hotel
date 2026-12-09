<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\FrontOfficeRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreRoomBlockRequest;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomBlock;
use App\Services\BusinessDate;
use App\Services\RoomAvailability;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

class RoomBlockController extends Controller
{
    public function store(StoreRoomBlockRequest $request, Room $room, RoomAvailability $availability, BusinessDate $businessDate): JsonResponse
    {
        // A room with a guest in it cannot go out of order or out of service from today; move the guest first.
        $startsToday = ! CarbonImmutable::parse($request->validated('starts_on'))->isAfter($businessDate->today());
        if ($request->validated('kind') !== 'House use' && $startsToday && in_array($room->id, $availability->occupiedRoomIds(), true)) {
            throw new FrontOfficeRuleException("Room {$room->number} has a guest checked in. Move the guest to another room before taking it {$request->validated('kind')}.");
        }

        $block = $room->blocks()->create([
            ...$request->validated(),
            'created_by' => $request->user()->id,
        ]);

        $affected = Reservation::query()
            ->overlapping(CarbonImmutable::parse($block->starts_on), CarbonImmutable::parse($block->ends_on))
            ->whereHas('reservationRooms', fn ($query) => $query->where('room_id', $room->id))
            ->orderBy('check_in')
            ->pluck('confirmation_number')
            ->values()
            ->all();

        return response()->json(['data' => $this->present($block), 'affected_reservations' => $affected], 201);
    }

    public function release(RoomBlock $roomBlock): JsonResponse
    {
        if ($roomBlock->released_at === null) {
            $roomBlock->update(['released_at' => now()]);
        }

        return response()->json(['data' => $this->present($roomBlock)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(RoomBlock $block): array
    {
        return [
            'id' => $block->id,
            'room_id' => $block->room_id,
            'kind' => $block->kind,
            'starts_on' => $block->starts_on->toDateString(),
            'ends_on' => $block->ends_on->toDateString(),
            'reason' => $block->reason,
            'released_at' => $block->released_at?->toIso8601String(),
        ];
    }
}
