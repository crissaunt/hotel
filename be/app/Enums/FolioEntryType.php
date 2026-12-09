<?php

namespace App\Enums;

/** Kind of line on a folio. */
enum FolioEntryType: string
{
    case Room = 'room';
    case Charge = 'charge';
    case Fee = 'fee';
    case Discount = 'discount';
}
