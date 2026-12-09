<?php

namespace App\Enums;

/** How money was paid. */
enum PaymentMethod: string
{
    case Cash = 'Cash';
    case Card = 'Card';
    case MobileMoney = 'Mobile money';
    case BankTransfer = 'Bank transfer';

    /** Cash goes through a till drawer, so it can only be taken by a cashier with an open till. */
    public function needsTill(): bool
    {
        return $this === self::Cash;
    }
}
