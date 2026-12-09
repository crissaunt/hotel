<?php

namespace App\Enums;

/** What secures a booking against no-show and late cancellation. */
enum PaymentGuarantee: string
{
    case DepositReceived = 'Deposit received';
    case CardPreAuthorized = 'Card pre-authorized';
    case CompanyAccount = 'Company account';
    case NotRequired = 'Not required';

    /** Guaranteed bookings can be charged the no-show and late-cancellation fee. */
    public function isGuaranteed(): bool
    {
        return $this !== self::NotRequired;
    }
}
