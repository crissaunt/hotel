<?php

namespace App\Enums;

/**
 * The five staff roles, one per portal. Stored as the user_roles.code value.
 * What each role may do is listed in App\Security\Permissions.
 */
enum StaffRole: string
{
    case Admin = 'admin';
    case FrontOffice = 'front_office';
    case Restaurant = 'restaurant';
    case Events = 'events';
    case Housekeeping = 'housekeeping';

    /** The role's name, which is also the name of the portal it opens. */
    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrator',
            self::FrontOffice => 'Front Office Operations',
            self::Restaurant => 'Restaurant and Bar',
            self::Events => 'Events and Convention',
            self::Housekeeping => 'Housekeeping',
        };
    }
}
