<?php

namespace App\Services;

use App\Enums\FolioWindow;
use App\Models\Folio;
use App\Models\PropertySetting;
use App\Models\Reservation;
use App\Support\Money;

/**
 * The one place bill totals are calculated. The desk, folios, checkout and night audit all use it,
 * so tax is always charged the same way: on the window's whole subtotal.
 */
class FolioCalculator
{
    /**
     * @return array{window: string, payer: string|null, subtotal: string, tax: string, total: string, paid: string, balance: string, credit: string}
     */
    public function summarize(Folio $folio): array
    {
        $cents = $this->summarizeInCents($folio);

        return [
            'window' => $folio->window->value,
            'payer' => $folio->name,
            'subtotal' => Money::format($cents['subtotal']),
            'tax' => Money::format($cents['tax']),
            'total' => Money::format($cents['total']),
            'paid' => Money::format($cents['paid']),
            'balance' => Money::format($cents['balance']),
            // Paid in beyond the charges: a deposit the guest can sign charges against, or a refund due.
            'credit' => Money::format(max(0, $cents['paid'] - $cents['total'])),
        ];
    }

    /**
     * @return array{subtotal: int, tax: int, total: int, paid: int, balance: int}
     */
    public function summarizeInCents(Folio $folio): array
    {
        $folio->loadMissing(['entries', 'payments', 'reservation']);

        $subtotal = $folio->entries
            ->filter(fn ($entry) => $entry->status->isActive())
            ->sum(fn ($entry) => Money::cents($entry->amount));
        $subtotal = max(0, $subtotal);

        $rate = $folio->reservation->is_tax_exempt ? 0 : PropertySetting::current()->vat_rate;
        $tax = Money::tax($subtotal, $rate);
        $paid = $folio->payments->where('status', 'Posted')->sum(fn ($payment) => Money::cents($payment->amount));

        return [
            'subtotal' => $subtotal,
            'tax' => $tax,
            'total' => $subtotal + $tax,
            'paid' => $paid,
            'balance' => max(0, $subtotal + $tax - $paid),
        ];
    }

    public function balanceInCents(Folio $folio): int
    {
        return $this->summarizeInCents($folio)['balance'];
    }

    /** Payments on a folio beyond what it has been charged. */
    public function creditInCents(Folio $folio): int
    {
        $summary = $this->summarizeInCents($folio);

        return max(0, $summary['paid'] - $summary['total']);
    }

    /** What is still owed on one window of a stay; zero when the window has never been opened. */
    public function windowBalanceInCents(Reservation $reservation, FolioWindow $window): int
    {
        $folio = $reservation->folios()->where('window', $window)->first();

        return $folio ? $this->balanceInCents($folio) : 0;
    }

    /** Payments on a window beyond what it has been charged: credit available for new charges. */
    public function windowCreditInCents(Reservation $reservation, FolioWindow $window): int
    {
        $folio = $reservation->folios()->where('window', $window)->first();
        if (! $folio) {
            return 0;
        }
        $summary = $this->summarizeInCents($folio);

        return max(0, $summary['paid'] - $summary['total']);
    }
}
