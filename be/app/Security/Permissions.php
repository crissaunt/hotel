<?php

namespace App\Security;

use App\Enums\StaffRole;
use App\Models\User;

/**
 * Role-based access control: which staff roles may use each permission.
 *
 * This is the single list of who may do what. The API checks it on every route (`can:` middleware),
 * and the app receives each user's granted permissions at sign-in to decide which screens and menus to show.
 * Admins hold only what the admin portal's screens call; they cannot do department work. A role switched off in the admin portal grants nothing.
 */
final class Permissions
{
    private const FRONT_OFFICE = [StaffRole::FrontOffice];

    /** Each permission in plain words, as the admin portal's User roles page lists it. Same keys and order as map(). */
    public const LABELS = [
        'view-rooms' => 'View rooms',
        'view-reservations' => 'View reservations',
        'view-guests' => 'View guests',
        'view-folios' => 'View guest bills',
        'view-reports' => 'Reports',
        'manage-reservations' => 'Create and change reservations',
        'manage-guests' => 'Edit guest and company profiles',
        'restrict-guests' => 'Restrict guests and merge duplicates',
        'operate-front-desk' => 'Check-in, check-out and room moves',
        'update-room-status' => 'Update room status',
        'post-charges' => 'Post charges',
        'take-payments' => 'Payments and tills',
        'take-deposits' => 'Take deposits',
        'adjust-folios' => 'Void and move charges',
        'manage-city-ledger' => 'City ledger',
        'run-night-audit' => 'Night audit',
        'use-housekeeping' => 'Housekeeping',
        'report-maintenance' => 'Report and follow maintenance requests',
        'manage-maintenance' => 'Update maintenance requests',
        'manage-lost-and-found' => 'Lost and found',
        'use-restaurant' => 'Restaurant',
        'use-events' => 'Events',
        'use-traces' => 'Messages',
        'manage-settings' => 'Admin portal',
    ];

    /** What a role can do, in plain words: "View rooms, Take deposits, Admin portal". */
    public static function describe(StaffRole $role): string
    {
        $granted = array_keys(array_filter(self::map(), fn (array $roles) => in_array($role, $roles, true)));

        return implode(', ', array_map(fn (string $permission) => self::LABELS[$permission], $granted));
    }

    /** @return array<string, list<StaffRole>> */
    public static function map(): array
    {
        return [
            // Reading
            'view-rooms' => [StaffRole::FrontOffice, StaffRole::Housekeeping, StaffRole::Restaurant, StaffRole::Admin],
            'view-reservations' => [StaffRole::FrontOffice, StaffRole::Restaurant, StaffRole::Admin],
            'view-guests' => [StaffRole::FrontOffice, StaffRole::Admin],
            'view-folios' => [StaffRole::FrontOffice, StaffRole::Admin],
            // Reports & analysis belongs to Front Office Operations.
            'view-reports' => self::FRONT_OFFICE,

            // Front Office Operations: reservations, desk, cashiering, city ledger and night audit.
            'manage-reservations' => [StaffRole::FrontOffice, StaffRole::Admin],
            // Guest profiles: contact, ID, VIP, preferences, companies and travel agencies.
            'manage-guests' => [StaffRole::FrontOffice, StaffRole::Admin],
            // Do-not-rent and credit holds, and merging duplicate profiles, are recorded against the staff member.
            'restrict-guests' => [StaffRole::FrontOffice, StaffRole::Admin],
            'operate-front-desk' => self::FRONT_OFFICE,
            'update-room-status' => [StaffRole::FrontOffice, StaffRole::Housekeeping],
            'post-charges' => [StaffRole::FrontOffice, StaffRole::Restaurant],
            'take-payments' => self::FRONT_OFFICE,
            // A deposit or advance payment on one booking, without access to tills. Admins take these from the admin portal.
            'take-deposits' => [StaffRole::FrontOffice, StaffRole::Admin],
            'adjust-folios' => self::FRONT_OFFICE,
            'manage-city-ledger' => self::FRONT_OFFICE,
            'run-night-audit' => self::FRONT_OFFICE,

            // The other portals
            'use-housekeeping' => [StaffRole::Housekeeping],
            'report-maintenance' => [StaffRole::FrontOffice, StaffRole::Housekeeping],
            'manage-maintenance' => [StaffRole::Housekeeping],
            'manage-lost-and-found' => [StaffRole::FrontOffice, StaffRole::Housekeeping],
            'use-restaurant' => [StaffRole::Restaurant],
            'use-events' => [StaffRole::Events],

            // Messages (traces) between departments: every portal but admin can send and read its own.
            'use-traces' => [StaffRole::FrontOffice, StaffRole::Restaurant, StaffRole::Events, StaffRole::Housekeeping],

            // Admin portal: rooms, rates, charge codes, policies, roles and staff accounts.
            'manage-settings' => [StaffRole::Admin],
        ];
    }

    /**
     * Every permission the user holds through their active roles.
     *
     * @return list<string>
     */
    public static function grantedTo(User $user): array
    {
        return array_keys(array_filter(self::map(), fn (array $roles) => $user->hasRole(...$roles)));
    }
}
