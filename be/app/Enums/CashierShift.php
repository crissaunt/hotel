<?php

namespace App\Enums;

/** Front desk shift a till session belongs to. */
enum CashierShift: string
{
    case Morning = 'Morning';
    case Afternoon = 'Afternoon';
    case Night = 'Night';
}
