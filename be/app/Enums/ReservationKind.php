<?php

namespace App\Enums;

/** The kind of booking, which decides how rooms are prioritised. */
enum ReservationKind: string
{
    case WalkIn = 'Walk-in';
    case SameDay = 'Same-day arrival';
    case Advance = 'Advance reservation';
    case Group = 'Group reservation';
    case Vip = 'VIP reservation';
}
