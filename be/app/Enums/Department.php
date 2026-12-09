<?php

namespace App\Enums;

use App\Models\User;

/** A hotel department that can receive a message (trace) about a guest or a booking. */
enum Department: string
{
    case FrontOffice = 'front_office';
    case Housekeeping = 'housekeeping';
    case Restaurant = 'restaurant';
    case Cashier = 'cashier';
    case Management = 'management';

    /**
     * The departments whose messages this user works on.
     *
     * @return list<Department>
     */
    public static function inboxFor(User $user): array
    {
        // Front office also answers for the cashier and management desks.
        return array_values(array_filter([
            $user->hasRole(StaffRole::FrontOffice) ? self::FrontOffice : null,
            $user->hasRole(StaffRole::FrontOffice) ? self::Cashier : null,
            $user->hasRole(StaffRole::FrontOffice) ? self::Management : null,
            $user->hasRole(StaffRole::Housekeeping) ? self::Housekeeping : null,
            $user->hasRole(StaffRole::Restaurant) ? self::Restaurant : null,
        ]));
    }
}
