<?php

namespace App\Enums;

/** How a booking's room was chosen. */
enum AssignmentMethod: string
{
    case Automatic = 'Automatic';
    case Manual = 'Manual';
    case Upgrade = 'Upgrade';
    case Unassigned = 'Unassigned';

    public function label(): string
    {
        return match ($this) {
            self::Unassigned => 'Assign later',
            default => $this->value,
        };
    }
}
