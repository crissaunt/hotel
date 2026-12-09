<?php

namespace App\Http\Controllers\Api;

use App\Actions\FrontDesk\TransferRoom;
use App\Actions\Reservations\AssignRoom;
use App\Actions\Reservations\AutoAssignRoom;
use App\Actions\Reservations\UnassignRoom;
use App\Http\Controllers\Controller;
use App\Http\Requests\AssignRoomRequest;
use App\Http\Requests\RoomTransferRequest;
use App\Http\Resources\ReservationResource;
use App\Models\Reservation;
use App\Models\Room;

class ReservationRoomController extends Controller
{
    /** Pre-assigns a room to a booking before arrival. */
    public function assign(AssignRoomRequest $request, Reservation $reservation, AssignRoom $assignRoom): ReservationResource
    {
        $room = Room::query()->findOrFail($request->validated('room_id'));

        return new ReservationResource($assignRoom->handle($reservation, $room, $request->validated('upgrade_reason'))->load('leadGuest'));
    }

    /** Picks the best free room of the booked type for a booking before arrival. */
    public function autoAssign(Reservation $reservation, AutoAssignRoom $autoAssignRoom): ReservationResource
    {
        return new ReservationResource($autoAssignRoom->handle($reservation)->load('leadGuest'));
    }

    /** Puts a booking back to Assign later, freeing its room. */
    public function unassign(Reservation $reservation, UnassignRoom $unassignRoom): ReservationResource
    {
        return new ReservationResource($unassignRoom->handle($reservation)->load('leadGuest'));
    }

    /** Moves an in-house guest to another room. */
    public function transfer(RoomTransferRequest $request, Reservation $reservation, TransferRoom $transferRoom): ReservationResource
    {
        $room = Room::query()->findOrFail($request->validated('room_id'));

        return new ReservationResource($transferRoom->handle($reservation, $room, $request->validated('reason'), $request->user())->load('leadGuest'));
    }
}
