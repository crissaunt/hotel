<?php

namespace App\Services;

use App\Enums\FolioWindow;
use App\Enums\PaymentGuarantee;
use App\Models\Reservation;

/**
 * Decides whether a charge may be signed to a stay without paying on the spot.
 * The company's window is covered by its account. The guest's window needs a card or company guarantee,
 * or enough money already paid in (a deposit) to cover the charge including tax.
 */
class GuestCreditPolicy
{
    public function __construct(private FolioCalculator $calculator) {}

    public function canSign(Reservation $reservation, FolioWindow $window, int $chargeWithTaxInCents): bool
    {
        if ($window === FolioWindow::Company) {
            return true;
        }
        if (in_array($reservation->payment_guarantee, [PaymentGuarantee::CardPreAuthorized, PaymentGuarantee::CompanyAccount], true)) {
            return true;
        }

        return $this->calculator->windowCreditInCents($reservation, $window) >= $chargeWithTaxInCents;
    }
}
