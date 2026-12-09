<?php

namespace App\Enums;

/** Whether a room has someone in it. */
enum Occupancy: string
{
    case Vacant = 'Vacant';
    case Occupied = 'Occupied';
}
