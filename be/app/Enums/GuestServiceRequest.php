<?php

namespace App\Enums;

/** What an in-house guest has asked housekeeping for, shown beside the room status code. */
enum GuestServiceRequest: string
{
    case DoNotDisturb = 'DND';
    case MakeUpRoom = 'MUR';

    public function label(): string
    {
        return match ($this) {
            self::DoNotDisturb => 'Do not disturb',
            self::MakeUpRoom => 'Make up room',
        };
    }
}
