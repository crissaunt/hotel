<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AvailabilityRequest;
use App\Models\RoomType;
use App\Services\RoomAvailability;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

class AvailabilityController extends Controller
{
    /** How many rooms of each type are left for a stay, and which specific rooms are free. */
    public function __invoke(AvailabilityRequest $request, RoomAvailability $availability): JsonResponse
    {
        $checkIn = CarbonImmutable::parse($request->validated('check_in'));
        $checkOut = CarbonImmutable::parse($request->validated('check_out'));

        $types = RoomType::query()->where('is_active', true)
            ->when($request->validated('room_type_id'), fn ($query, $id) => $query->whereKey($id))
            ->orderBy('name')
            ->get()
            ->map(fn (RoomType $type) => [
                'room_type_id' => $type->id,
                'room_type' => $type->name,
                'unsold' => $availability->unsoldCount($type, $checkIn, $checkOut),
                'free_rooms' => $availability->freeRooms($checkIn, $checkOut, $type)->pluck('number'),
            ]);

        return response()->json(['data' => $types]);
    }
}
