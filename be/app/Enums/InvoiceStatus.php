<?php

namespace App\Enums;

/** State of a company invoice on the city ledger. */
enum InvoiceStatus: string
{
    case Open = 'Open';
    case Paid = 'Paid';
    case Void = 'Void';
}
