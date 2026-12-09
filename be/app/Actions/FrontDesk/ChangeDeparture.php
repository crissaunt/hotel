<?php

namespace App\Actions\FrontDesk;

use App\Enums\ReservationStatus;
use App\Exceptions\FrontOfficeRuleException;
use App\Models\Reservation;
use App\Services\BusinessDate;
use App\Services\ReservationChangeLog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class ChangeDeparture
{
    public function __construct(private ExtendStay $extendStay, private BusinessDate $businessDate, private ReservationChangeLog $log) {}

    /**
     * Moves an in-house guest's departure date. A later date extends the stay in the same room; an earlier one
     * (still after today) shortens it and puts the released nights back on sale. Leaving today is a check-out.
     */
    public function handle(Reservation $reservation, CarbonImmutable $checkOut): Reservation
    {
        if ($reservation->status !== ReservationStatus::InHouse) {
            throw new FrontOfficeRuleException('Only an in-house stay can change its departure. Modify the booking instead.');
        }
        if ($checkOut->isSameDay($reservation->check_out)) {
            throw new FrontOfficeRuleException('The guest is already due to leave on that date.');
        }
        if ($checkOut->isAfter($reservation->check_out)) {
            return $this->extendStay->handle($reservation, (int) $reservation->check_out->diffInDays($checkOut));
        }
        if (! $checkOut->isAfter($this->businessDate->today())) {
            throw new FrontOfficeRuleException('To leave today, check the guest out. A shortened stay must end after today.');
        }

        return DB::transaction(function () use ($reservation, $checkOut) {
            $fromOut = $reservation->check_out;
            // A late check-out was agreed for the old departure day, so it no longer applies.
            $reservation->update(['check_out' => $checkOut, 'late_checkout_time' => null]);
            foreach ($reservation->reservationRooms as $reservationRoom) {
                $reservationRoom->nightlyRates()->whereDate('stay_date', '>=', $checkOut)->delete();
            }
            $this->log->recordDates($reservation, $reservation->check_in, $fromOut, $reservation->check_in, $checkOut);

            return $reservation->fresh(['reservationRooms.room']);
        });
    }
}
