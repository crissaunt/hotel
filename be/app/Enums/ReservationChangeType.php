<?php

namespace App\Enums;

/** The boxes of the card's "Changes / amendments" section. */
enum ReservationChangeType: string
{
    case ArrivalDate = 'Change of arrival date';
    case Extension = 'Extension';
    case Rate = 'Change of rate';
    case Room = 'Change of room';
    case Cancellation = 'Cancellation';
    case Others = 'Others';
}
