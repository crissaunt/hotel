<?php

namespace App\Services;

use App\Enums\AssignmentMethod;
use App\Enums\ReservationKind;
use App\Models\Reservation;

/** Suggests how a booking's room should be chosen, from the kind of booking it is. */
class AssignmentRecommendation
{
    public function __construct(private BusinessDate $businessDate) {}

    public function kindOf(Reservation $reservation): ReservationKind
    {
        return match (true) {
            (bool) $reservation->is_vip => ReservationKind::Vip,
            $reservation->booking_source === 'Walk-in' => ReservationKind::WalkIn,
            $reservation->group_reservation_id !== null || $reservation->number_of_rooms > 1 => ReservationKind::Group,
            $reservation->check_in->isSameDay($this->businessDate->today()) => ReservationKind::SameDay,
            default => ReservationKind::Advance,
        };
    }

    public function recommendedFor(ReservationKind $kind): AssignmentMethod
    {
        return match ($kind) {
            ReservationKind::WalkIn, ReservationKind::SameDay, ReservationKind::Group => AssignmentMethod::Automatic,
            ReservationKind::Advance => AssignmentMethod::Unassigned,
            ReservationKind::Vip => AssignmentMethod::Manual,
        };
    }
}
