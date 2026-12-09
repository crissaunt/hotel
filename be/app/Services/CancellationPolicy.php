<?php

namespace App\Services;

use App\Models\PropertySetting;
use App\Models\Reservation;
use App\Support\Money;
use Carbon\CarbonInterface;

/**
 * Guaranteed bookings that cancel inside the deadline, or never arrive, are charged one night at the first night's rate.
 * Bookings with no guarantee are never charged, because there is nothing to charge against.
 */
class CancellationPolicy
{
    public function feeInCents(Reservation $reservation): int
    {
        if (! $reservation->isGuaranteed()) {
            return 0;
        }
        $room = $reservation->reservationRooms()->with('nightlyRates')->first();
        $rate = $room ? $room->rateFor($reservation->check_in) : $reservation->nightly_rate;

        return Money::cents($rate);
    }

    public function isLateCancellation(Reservation $reservation, CarbonInterface $at): bool
    {
        $settings = PropertySetting::current();
        $arrival = $reservation->check_in->setTimeFromTimeString((string) $settings->check_in_time);

        return $at->diffInHours($arrival, false) < $settings->cancellation_deadline_hours;
    }
}
