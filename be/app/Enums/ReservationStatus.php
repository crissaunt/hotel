<?php

namespace App\Enums;

/** Where a booking is in its life. */
enum ReservationStatus: string
{
    case Pending = 'Pending';
    case Waitlisted = 'Waitlisted';
    case Refused = 'Refused';
    case Confirmed = 'Confirmed';
    case InHouse = 'In house';
    case CheckedOut = 'Checked out';
    case Cancelled = 'Cancelled';
    case NoShow = 'No show';

    /** Statuses that hold a room for their dates. */
    public static function holdingInventory(): array
    {
        return [self::Pending, self::Confirmed, self::InHouse];
    }

    public function isArrivalPending(): bool
    {
        return in_array($this, [self::Pending, self::Confirmed], true);
    }
}
