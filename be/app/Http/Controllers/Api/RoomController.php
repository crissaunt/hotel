<?php

namespace App\Http\Controllers\Api;

use App\Enums\RoomStatusCode;
use App\Exceptions\FrontOfficeRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateRoomRequest;
use App\Http\Resources\RoomResource;
use App\Models\Room;
use App\Models\RoomType;
use App\Services\BusinessDate;
use App\Services\RoomAvailability;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class RoomController extends Controller
{
    /** Room types with their room count and tonight's best available rate. */
    public function types(BusinessDate $businessDate): JsonResponse
    {
        $today = $businessDate->today();

        return response()->json(['data' => RoomType::query()->where('is_active', true)->withCount('rooms')->orderBy('name')->get()
            ->map(fn (RoomType $type) => [
                'id' => $type->id,
                'name' => $type->name,
                'code' => $type->code,
                'max_occupancy' => $type->max_occupancy,
                'bed_setup' => $type->bed_setup,
                'description' => $type->description,
                'rooms_count' => $type->rooms_count,
                'rate' => $type->bestAvailableRate($today),
                'rate_plans' => $type->ratePlanOptions($today),
            ])]);
    }

    /** The room board: every room with its combined status code (VC, VD, OC, OD, OOS, OOO). */
    public function index(Request $request, RoomAvailability $availability, BusinessDate $businessDate): AnonymousResourceCollection
    {
        $request->validate(['status' => ['nullable', Rule::enum(RoomStatusCode::class)], 'floor' => ['nullable', 'integer']]);
        $occupied = $availability->occupiedRoomIds();
        $maintenance = $availability->roomIdsUnderMaintenance();

        $today = $businessDate->today();

        $rooms = Room::query()->with(['roomType', 'blocks' => fn ($query) => $query->whereNull('released_at')->whereDate('ends_on', '>', $today)->orderBy('starts_on')])
            ->when($request->integer('floor'), fn ($query, int $floor) => $query->where('floor', $floor))
            ->orderBy('number')
            ->get()
            ->each(fn (Room $room) => $room->setAttribute('status_code', $availability->statusCode($room, $occupied, $maintenance)))
            ->when($request->filled('status'), fn ($rooms) => $rooms->filter(fn (Room $room) => $room->status_code->value === $request->string('status')->toString())->values());

        return RoomResource::collection($rooms);
    }

    /** Housekeeping updates: condition, what they saw in the room, and out-of-order flag. */
    public function update(UpdateRoomRequest $request, Room $room, RoomAvailability $availability): RoomResource
    {
        // A room with a guest checked in cannot be taken out of order; move the guest first.
        if ($request->boolean('is_out_of_service') && ! $room->is_out_of_service
            && in_array($room->id, $availability->occupiedRoomIds(), true)) {
            throw new FrontOfficeRuleException("Room {$room->number} has a guest checked in. Move the guest to another room before taking it out of order.");
        }

        $room->update($request->validated());
        $room->load('roomType')->setAttribute('status_code', $availability->statusCode($room));

        return new RoomResource($room);
    }
}
