<?php

namespace App\Actions\Reservations;

use App\Enums\AssignmentMethod;
use App\Enums\ReservationChangeType;
use App\Enums\ReservationStatus;
use App\Exceptions\FrontOfficeRuleException;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\RoomType;
use App\Models\User;
use App\Services\BusinessDate;
use App\Services\ReservationChangeLog;
use App\Services\RoomAvailability;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class ReinstateReservation
{
    public function __construct(private RoomAvailability $availability, private BusinessDate $businessDate, private ReservationChangeLog $log) {}

    /**
     * Puts a cancelled, no-show or waitlisted booking back on the books when its room type is still free.
     * It comes back Pending while a required deposit is unpaid, otherwise Confirmed. Fees already posted stay.
     */
    public function handle(Reservation $reservation, User $user): Reservation
    {
        $previous = $reservation->status;
        if (! in_array($previous, [ReservationStatus::Cancelled, ReservationStatus::NoShow, ReservationStatus::Waitlisted], true)) {
            throw new FrontOfficeRuleException("Only cancelled, no-show or waitlisted bookings can be put back. This one is {$previous->value}.");
        }
        if (! $reservation->check_out->isAfter($this->businessDate->today())) {
            throw new FrontOfficeRuleException('The stay dates have already passed. Make a new reservation instead.');
        }

        return DB::transaction(function () use ($reservation, $user, $previous) {
            $reservationRoom = $reservation->reservationRooms()->with('room')->firstOrFail();
            $roomType = RoomType::query()->lockForUpdate()->findOrFail($reservationRoom->room_type_id);
            if ($this->availability->unsoldCount($roomType, $reservation->check_in, $reservation->check_out, $reservation->id) < 1) {
                throw new FrontOfficeRuleException("No {$roomType->name} rooms are free for these dates. Change the dates or keep the booking on the waitlist.");
            }
            // The room it held may have been sold since; the booking then waits for a new assignment.
            $keepsRoom = $reservationRoom->room && $this->availability->isRoomFree($reservationRoom->room, $reservation->check_in, $reservation->check_out, $reservation->id);
            $reservationRoom->update([
                'status' => 'Reserved',
                ...($keepsRoom ? [] : ['room_id' => null, 'assignment_method' => AssignmentMethod::Unassigned->value]),
            ]);

            $status = $this->depositOutstanding($reservation) ? ReservationStatus::Pending : ReservationStatus::Confirmed;
            $reason = $reservation->cancellation_reason;
            $reservation->update([
                'status' => $status,
                'cancelled_at' => null,
                'cancellation_reason' => null,
                ...($status === ReservationStatus::Confirmed ? ['approved_by' => $user->id, 'approved_at' => now()] : []),
            ]);
            $this->log->record($reservation, ReservationChangeType::Others, match ($previous) {
                ReservationStatus::Waitlisted => "Confirmed from the waitlist as {$status->value}.",
                ReservationStatus::Cancelled => "Reinstated as {$status->value} after cancellation".($reason ? " ({$reason})." : '.'),
                default => "Reinstated as {$status->value} after no-show.",
            });

            return $reservation;
        });
    }

    private function depositOutstanding(Reservation $reservation): bool
    {
        $required = Money::cents((string) $reservation->deposit_required);
        $paid = Money::cents((string) Payment::query()->where('reservation_id', $reservation->id)->where('status', 'Posted')->sum('amount'));

        return $required > 0 && $paid < $required;
    }
}
