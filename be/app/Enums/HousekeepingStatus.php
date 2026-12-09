<?php

namespace App\Enums;

/** Room condition as reported by housekeeping. */
enum HousekeepingStatus: string
{
    case Clean = 'Clean';
    case Dirty = 'Dirty';
    case Cleaning = 'Cleaning';
    case Inspection = 'Inspection';
    // Room is nearly ready and needs only a quick touch-up before it can be sold.
    case PickUp = 'Pick up';
}
