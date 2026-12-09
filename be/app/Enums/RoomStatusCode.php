<?php

namespace App\Enums;

/** Combined room status as a property management system shows it: front desk occupancy plus housekeeping condition. */
enum RoomStatusCode: string
{
    case VacantInspected = 'VI';
    case VacantClean = 'VC';
    case VacantDirty = 'VD';
    case OccupiedInspected = 'OI';
    case OccupiedClean = 'OC';
    case OccupiedDirty = 'OD';
    case PickUp = 'PU';
    case OutOfService = 'OOS';
    case OutOfOrder = 'OOO';

    public function label(): string
    {
        return match ($this) {
            self::VacantInspected => 'Vacant inspected',
            self::VacantClean => 'Vacant clean',
            self::VacantDirty => 'Vacant dirty',
            self::OccupiedInspected => 'Occupied inspected',
            self::OccupiedClean => 'Occupied clean',
            self::OccupiedDirty => 'Occupied dirty',
            self::PickUp => 'Pick up',
            self::OutOfService => 'Out of service',
            self::OutOfOrder => 'Out of order',
        };
    }

    /** Only a vacant clean room (inspected or not yet) can be given to an arriving guest. */
    public function isSellable(): bool
    {
        return $this === self::VacantClean || $this === self::VacantInspected;
    }
}
