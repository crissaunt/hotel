<?php

namespace App\Actions\Reservations;

use App\Enums\ReservationChangeType;
use App\Enums\ReservationStatus;
use App\Exceptions\FrontOfficeRuleException;
use App\Models\Reservation;
use App\Models\User;
use App\Services\CancellationPolicy;
use App\Services\ReservationChangeLog;
use Illuminate\Support\Facades\DB;

class CancelReservation
{
    public function __construct(private CancellationPolicy $policy, private PostPolicyFee $postFee, private ReservationChangeLog $log) {}

    /**
     * Cancels an arrival. A guaranteed booking cancelled inside the deadline is charged one night. Returns the fee in cents.
     * A waitlisted booking never held a room, so taking it off the waitlist is never charged.
     */
    public function handle(Reservation $reservation, ?string $reason, User $user): int
    {
        $waitlisted = $reservation->status === ReservationStatus::Waitlisted;
        if (! $reservation->status->isArrivalPending() && ! $waitlisted) {
            throw new FrontOfficeRuleException("Only pending, confirmed or waitlisted bookings can be cancelled. This one is {$reservation->status->value}.");
        }

        return DB::transaction(function () use ($reservation, $reason, $user, $waitlisted) {
            $now = now();
            $fee = ! $waitlisted && $this->policy->isLateCancellation($reservation, $now)
                ? $this->postFee->handle($reservation, 'Late cancellation', $user)
                : 0;

            $reservation->update([
                'status' => ReservationStatus::Cancelled,
                'cancelled_at' => $now,
                'cancellation_reason' => $reason,
            ]);
            $reservation->reservationRooms()->update(['status' => 'Cancelled']);
            $this->log->record($reservation, ReservationChangeType::Cancellation, trim((string) $reason) !== '' ? trim((string) $reason) : 'No reason given');

            return $fee;
        });
    }
}
