<?php

namespace App\Http\Controllers\Api;

use App\Enums\AssignmentMethod;
use App\Enums\ReservationChangeType;
use App\Enums\ReservationStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\ReservationResource;
use App\Models\Reservation;
use App\Services\ReservationChangeLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ReservationChartController extends Controller
{
    public function decide(Request $request, Reservation $reservation, ReservationChangeLog $log): JsonResponse
    {
        $decision = $request->validate(['decision' => ['required', Rule::in(['Accept', 'Waitlist', 'Refuse'])]])['decision'];

        if ($reservation->status !== ReservationStatus::Pending) {
            return response()->json(['message' => 'Only tentative bookings can be accepted, waitlisted, or refused.'], 422);
        }
        if ($decision === 'Accept' && (float) $reservation->deposit_required > 0) {
            return response()->json(['message' => 'Record the required deposit before confirming this booking.'], 422);
        }

        $reservation = DB::transaction(function () use ($reservation, $decision, $request, $log) {
            $locked = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);
            if ($locked->status !== ReservationStatus::Pending) {
                abort(422, 'This tentative booking has already been updated. Refresh the chart and try again.');
            }

            $status = match ($decision) {
                'Accept' => ReservationStatus::Confirmed,
                'Waitlist' => ReservationStatus::Waitlisted,
                'Refuse' => ReservationStatus::Refused,
            };

            if ($status !== ReservationStatus::Confirmed) {
                $locked->reservationRooms()->update([
                    'room_id' => null,
                    'assignment_method' => AssignmentMethod::Unassigned->value,
                ]);
                $locked->pre_arrival_room_blocked = false;
            } else {
                $locked->approved_by = $request->user()->id;
                $locked->approved_at = now();
            }

            $locked->status = $status;
            $locked->save();
            $log->record($locked, ReservationChangeType::Others, match ($decision) {
                'Accept' => 'Tentative booking accepted and confirmed from the reservations chart.',
                'Waitlist' => 'Tentative booking moved to the waitlist from the reservations chart.',
                'Refuse' => 'Tentative booking refused from the reservations chart.',
            });

            return $locked->load(['leadGuest', 'company', 'reservationRooms.room', 'reservationRooms.roomType', 'reservationRooms.nightlyRates', 'enteredBy', 'approvedBy', 'amendments.notedBy']);
        });

        return response()->json(['data' => (new ReservationResource($reservation))->resolve($request)]);
    }
}
