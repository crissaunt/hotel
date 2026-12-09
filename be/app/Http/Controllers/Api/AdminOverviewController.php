<?php

namespace App\Http\Controllers\Api;

use App\Enums\ReservationStatus;
use App\Enums\RoomStatusCode;
use App\Http\Controllers\Controller;
use App\Models\Amenity;
use App\Models\Guest;
use App\Models\GuestPreference;
use App\Models\HotelPolicy;
use App\Models\RatePlan;
use App\Models\Reservation;
use App\Models\Role;
use App\Models\Room;
use App\Models\RoomRate;
use App\Models\RoomType;
use App\Models\ServiceChargeCode;
use App\Models\User;
use App\Services\BusinessDate;
use App\Services\RoomAvailability;
use Illuminate\Http\JsonResponse;

/** The admin portal's front page: how much is set up, and how the hotel stands today. */
class AdminOverviewController extends Controller
{
    public function __invoke(RoomAvailability $availability, BusinessDate $businessDate): JsonResponse
    {
        $occupied = $availability->occupiedRoomIds();
        $maintenance = $availability->roomIdsUnderMaintenance();
        $codes = Room::query()->get()->map(fn (Room $room) => $availability->statusCode($room, $occupied, $maintenance));
        $count = fn (RoomStatusCode ...$wanted) => $codes->filter(fn (RoomStatusCode $code) => in_array($code, $wanted, true))->count();
        $today = $businessDate->today();
        $open = [ReservationStatus::Pending, ReservationStatus::Confirmed, ReservationStatus::InHouse];

        return response()->json(['data' => [
            'business_date' => $today->toDateString(),
            'rooms' => [
                'total' => $codes->count(),
                'ready' => $count(RoomStatusCode::VacantInspected, RoomStatusCode::VacantClean),
                'occupied' => $count(RoomStatusCode::OccupiedInspected, RoomStatusCode::OccupiedClean, RoomStatusCode::OccupiedDirty),
                'needs_cleaning' => $count(RoomStatusCode::VacantDirty, RoomStatusCode::PickUp),
                'out_of_order' => $count(RoomStatusCode::OutOfService, RoomStatusCode::OutOfOrder),
            ],
            'room_types' => RoomType::query()->count(),
            'amenities' => Amenity::query()->count(),
            'rate_types' => RatePlan::query()->where('is_active', true)->count(),
            'room_rates' => RoomRate::query()->where('is_active', true)->count(),
            'reservations' => [
                'total' => Reservation::query()->count(),
                'active' => Reservation::query()->whereIn('status', $open)->count(),
                'in_house' => Reservation::query()->where('status', ReservationStatus::InHouse)->count(),
                'arrivals_today' => Reservation::query()->whereIn('status', [ReservationStatus::Pending, ReservationStatus::Confirmed])->whereDate('check_in', $today)->count(),
            ],
            'guests' => Guest::query()->count(),
            'preferences' => GuestPreference::query()->where('status', 'Active')->count(),
            'service_charges' => ServiceChargeCode::query()->where('is_active', true)->count(),
            'policies' => HotelPolicy::query()->where('status', 'Published')->count(),
            'user_roles' => Role::query()->where('is_active', true)->count(),
            'staff' => User::query()->count(),
        ]]);
    }
}
