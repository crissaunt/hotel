<?php

namespace App\Actions\Reservations;

use App\Enums\ReservationChangeType;
use App\Enums\ReservationStatus;
use App\Exceptions\FrontOfficeRuleException;
use App\Models\Reservation;
use App\Models\User;
use App\Services\BusinessDate;
use App\Services\ReservationChangeLog;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class MarkNoShow
{
    public function __construct(private PostPolicyFee $postFee, private BusinessDate $businessDate, private ReservationChangeLog $log) {}

    /** Marks a guest who never arrived. Guaranteed bookings are charged one night. Returns the fee in cents. */
    public function handle(Reservation $reservation, ?User $user): int
    {
        if (! $reservation->status->isArrivalPending()) {
            throw new FrontOfficeRuleException("Only pending or confirmed bookings can be marked no-show. This one is {$reservation->status->value}.");
        }
        if ($reservation->check_in->isAfter($this->businessDate->today())) {
            throw new FrontOfficeRuleException('The guest is not due yet. A booking can only be marked no-show on or after its arrival date.');
        }

        return DB::transaction(function () use ($reservation, $user) {
            $fee = $this->postFee->handle($reservation, 'No-show', $user);
            $reservation->update(['status' => ReservationStatus::NoShow]);
            $reservation->reservationRooms()->update(['status' => 'No show']);
            $this->log->record($reservation, ReservationChangeType::Others, $fee > 0 ? 'Marked no-show. No-show fee '.Money::format($fee).' posted.' : 'Marked no-show. No fee.');

            return $fee;
        });
    }
}
