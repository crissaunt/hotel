<?php

namespace App\Enums;

/** Titles printed before a guest's name on the reservation card. */
enum GuestTitle: string
{
    case Mr = 'Mr.';
    case Ms = 'Ms.';
    case Mrs = 'Mrs.';
    case Dr = 'Dr.';
    case Engr = 'Engr.';
    case Atty = 'Atty.';
}
