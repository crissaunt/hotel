<?php

namespace App\Enums;

/** State of a cashier's till session. */
enum TillStatus: string
{
    case Open = 'Open';
    case Closed = 'Closed';
}
