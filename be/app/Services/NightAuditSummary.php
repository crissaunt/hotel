<?php

namespace App\Services;

use App\Enums\ChargeCategory;
use App\Enums\FolioEntryType;
use App\Enums\FolioWindow;
use App\Enums\ReservationStatus;
use App\Enums\TillStatus;
use App\Models\FolioEntry;
use App\Models\Invoice;
use App\Models\NightAuditRun;
use App\Models\Payment;
use App\Models\PettyExpense;
use App\Models\PropertySetting;
use App\Models\Reservation;
use App\Models\TillSession;
use App\Support\Money;

/**
 * Live end-of-day reconciliation snapshot for the current business date before closing.
 * Uses the exact same folio grouping and tax rules as RunNightAudit so pre-close numbers match posted totals.
 */
class NightAuditSummary
{
    public function __construct(
        private BusinessDate $businessDate,
        private FolioCalculator $calculator,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function forCurrentDate(): array
    {
        $settings = PropertySetting::current();
        $date = $this->businessDate->today();
        $dateString = $date->toDateString();

        // 1. Existing active folio entries on this business date
        $dayEntries = FolioEntry::query()
            ->with('folio.reservation')
            ->active()
            ->whereDate('entry_date', $date)
            ->get();

        $postedRoomCents = $dayEntries->where('entry_type', FolioEntryType::Room)->sum(fn (FolioEntry $entry) => Money::cents($entry->amount));
        $otherEntries = $dayEntries->where('entry_type', FolioEntryType::Charge);
        $otherCents = $otherEntries->sum(fn (FolioEntry $entry) => Money::cents($entry->amount));
        $discountCents = $dayEntries->where('entry_type', FolioEntryType::Discount)->sum(fn (FolioEntry $entry) => Money::cents($entry->amount));
        $feeCents = $dayEntries->where('entry_type', FolioEntryType::Fee)->sum(fn (FolioEntry $entry) => Money::cents($entry->amount));

        $chargesByCategory = $otherEntries
            ->groupBy(fn (FolioEntry $entry) => ($entry->category ?? ChargeCategory::Other)->value)
            ->map(fn ($group) => Money::format($group->sum(fn (FolioEntry $entry) => Money::cents($entry->amount))))
            ->all();

        // 2. Pending room charges that RunNightAudit will post when closing today
        $pendingRoomNights = [];
        $pendingByFolio = [];
        $pendingRoomCents = 0;

        $stays = Reservation::query()
            ->inHouse()
            ->whereDate('check_out', '>', $date)
            ->with(['leadGuest', 'reservationRooms.room', 'reservationRooms.nightlyRates', 'folios'])
            ->get();

        foreach ($stays as $stay) {
            foreach ($stay->reservationRooms as $reservationRoom) {
                $reference = "NA-{$dateString}-{$reservationRoom->id}";
                $folio = $stay->folioFor($stay->windowFor(ChargeCategory::Room));
                if ($folio->entries()->where('reference', $reference)->exists()) {
                    continue;
                }
                $amountCents = Money::cents($reservationRoom->rateFor($date));
                $pendingRoomCents += $amountCents;
                $pendingByFolio[$folio->id] = ($pendingByFolio[$folio->id] ?? 0) + $amountCents;

                $estimatedTaxCents = $stay->is_tax_exempt ? 0 : Money::tax($amountCents, $settings->vat_rate);
                $pendingRoomNights[] = [
                    'reservation_id' => $stay->id,
                    'confirmation_number' => $stay->confirmation_number,
                    'guest' => $stay->guestName(),
                    'room' => $reservationRoom->room?->number ?? 'Unassigned',
                    'check_out' => $stay->check_out->toDateString(),
                    'amount' => Money::format($amountCents),
                    'estimated_tax' => Money::format($estimatedTaxCents),
                    'tax_exempt' => (bool) $stay->is_tax_exempt,
                ];
            }
        }

        // 3. Projected tax across every folio with entries today or pending room nights
        $existingByFolio = $dayEntries->groupBy('folio_id');
        $folioIds = $existingByFolio->keys()->merge(array_keys($pendingByFolio))->unique();
        $projectedTaxCents = 0;
        $existingTaxCents = 0;

        foreach ($folioIds as $folioId) {
            $entries = $existingByFolio->get($folioId, collect());
            $firstReservation = $entries->first()?->folio?->reservation;
            if (! $firstReservation) {
                $firstReservation = $stays->first(fn (Reservation $stay) => $stay->folios->contains('id', (int) $folioId));
            }
            $taxExempt = (bool) ($firstReservation?->is_tax_exempt ?? false);
            $existingSum = $entries->sum(fn (FolioEntry $entry) => Money::cents($entry->amount));
            $pendingSum = $pendingByFolio[$folioId] ?? 0;

            if (! $taxExempt) {
                $existingTaxCents += Money::tax($existingSum, $settings->vat_rate);
                $projectedTaxCents += Money::tax($existingSum + $pendingSum, $settings->vat_rate);
            }
        }

        // 4. Payments received since the previous close (same window RunNightAudit uses)
        $previousClose = NightAuditRun::query()->latest('completed_at')->value('completed_at');
        $payments = Payment::query()
            ->posted()
            ->with(['receivedBy', 'folio.reservation', 'reservation.leadGuest', 'tillSession'])
            ->when($previousClose, fn ($query) => $query->where('received_at', '>', $previousClose))
            ->latest('received_at')
            ->get();

        $paymentCents = $payments->sum(fn (Payment $payment) => Money::cents($payment->amount));
        $paymentsByMethod = $payments
            ->groupBy(fn (Payment $payment) => $payment->method->value)
            ->map(fn ($group, $method) => [
                'method' => $method,
                'count' => $group->count(),
                'total' => Money::format($group->sum(fn (Payment $payment) => Money::cents($payment->amount))),
            ])
            ->values()
            ->all();

        $paymentTransactions = $payments->map(function (Payment $payment) {
            $reservation = $payment->folio?->reservation ?? $payment->reservation;

            return [
                'id' => $payment->id,
                'receipt_number' => $payment->receipt_number,
                'method' => $payment->method->value,
                'amount' => $payment->amount,
                'received_at' => $payment->received_at,
                'cashier' => $payment->receivedBy?->name,
                'till_session_id' => $payment->till_session_id,
                'till_name' => $payment->tillSession?->name,
                'confirmation_number' => $reservation?->confirmation_number,
                'guest' => $reservation?->guestName(),
                'window' => $payment->folio?->window?->value,
            ];
        })->values()->all();

        // 5. Till sessions & petty expenses for this business date (preserve blind count while open)
        $tills = TillSession::query()
            ->with(['openedBy', 'closedBy', 'payments', 'pettyExpenses'])
            ->where(fn ($query) => $query->whereDate('business_date', $date)->orWhere('status', TillStatus::Open))
            ->orderBy('opened_at')
            ->get()
            ->map(function (TillSession $till) {
                $closed = $till->status === TillStatus::Closed;
                $postedPayments = $till->payments->where('status', 'Posted');
                $recordedExpenses = $till->pettyExpenses->where('status', 'Recorded');

                return [
                    'id' => $till->id,
                    'business_date' => $till->business_date->toDateString(),
                    'name' => $till->name,
                    'shift' => $till->shift?->value,
                    'status' => $till->status->value,
                    'opened_by' => $till->openedBy?->name,
                    'opened_at' => $till->opened_at,
                    'closed_by' => $till->closedBy?->name,
                    'closed_at' => $till->closed_at,
                    'opening_amount' => $till->opening_amount,
                    'closing_amount' => $till->closing_amount,
                    'expected_amount' => $closed ? $till->expected_amount : null,
                    'variance' => $closed ? $till->variance : null,
                    'variance_note' => $till->variance_note,
                    'payment_count' => $postedPayments->count(),
                    'takings' => Money::format($postedPayments->sum(fn (Payment $payment) => Money::cents($payment->amount))),
                    'petty_outflow' => Money::format($recordedExpenses->sum(fn (PettyExpense $expense) => Money::cents($expense->amount))),
                ];
            })
            ->values()
            ->all();

        $pettyExpenses = PettyExpense::query()
            ->with(['cashier', 'tillSession'])
            ->whereDate('expense_date', $date)
            ->where('status', 'Recorded')
            ->latest('recorded_at')
            ->get();

        $pettyOutflowCents = $pettyExpenses->sum(fn (PettyExpense $expense) => Money::cents($expense->amount));

        // 6. No-shows recorded for this business date
        $noShows = Reservation::query()
            ->with(['leadGuest', 'folios.entries'])
            ->where('status', ReservationStatus::NoShow)
            ->whereDate('check_in', $date)
            ->get()
            ->map(function (Reservation $reservation) {
                $feeCents = $reservation->folios
                    ->flatMap->entries
                    ->filter(fn (FolioEntry $entry) => $entry->status->isActive() && $entry->entry_type === FolioEntryType::Fee)
                    ->sum(fn (FolioEntry $entry) => Money::cents($entry->amount));

                return [
                    'reservation_id' => $reservation->id,
                    'confirmation_number' => $reservation->confirmation_number,
                    'guest' => $reservation->guestName(),
                    'guaranteed' => $reservation->isGuaranteed(),
                    'fee_posted' => Money::format($feeCents),
                ];
            })
            ->values()
            ->all();

        // 7. In-house folio balances and ledgers
        $inHouseStays = Reservation::query()
            ->inHouse()
            ->with(['leadGuest', 'company', 'reservationRooms.room', 'folios.entries', 'folios.payments', 'folios.reservation'])
            ->orderBy('check_out')
            ->get();

        $guestLedgerCents = 0;
        $windowBLedgerCents = 0;
        $folioBalances = [];

        foreach ($inHouseStays as $stay) {
            $folioA = $stay->folios->firstWhere('window', FolioWindow::Guest);
            $folioB = $stay->folios->firstWhere('window', FolioWindow::Company);
            $balanceA = $folioA ? $this->calculator->balanceInCents($folioA) : 0;
            $balanceB = $folioB ? $this->calculator->balanceInCents($folioB) : 0;
            $creditA = $folioA ? $this->calculator->creditInCents($folioA) : 0;
            $guestLedgerCents += $balanceA;
            $windowBLedgerCents += $balanceB;

            $roomNumber = $stay->reservationRooms->first()?->room?->number ?? 'Unassigned';

            $folioBalances[] = [
                'reservation_id' => $stay->id,
                'confirmation_number' => $stay->confirmation_number,
                'guest' => $stay->guestName(),
                'room' => $roomNumber,
                'check_out' => $stay->check_out->toDateString(),
                'billing_type' => $stay->billing_type->value,
                'guarantee' => $stay->payment_guarantee?->value,
                'guaranteed' => $stay->isGuaranteed(),
                'window_a_balance' => Money::format($balanceA),
                'window_b_balance' => Money::format($balanceB),
                'total_balance' => Money::format($balanceA + $balanceB),
                'credit' => Money::format($creditA),
            ];
        }

        $cityLedgerCents = Invoice::query()
            ->open()
            ->get()
            ->sum(fn (Invoice $invoice) => Money::cents($invoice->balance()));

        $projectedTotalChargesCents = $postedRoomCents + $pendingRoomCents + $otherCents + $discountCents + $feeCents + $projectedTaxCents;
        $netDayCents = $projectedTotalChargesCents - $paymentCents;

        return [
            'business_date' => $dateString,
            'currency' => $settings->currency,
            'vat_rate' => (float) $settings->vat_rate,
            'previous_close_at' => $previousClose?->toIso8601String(),
            'revenue' => [
                'posted_room_charges' => Money::format($postedRoomCents),
                'pending_room_charges' => Money::format($pendingRoomCents),
                'pending_room_count' => count($pendingRoomNights),
                'total_room_charges' => Money::format($postedRoomCents + $pendingRoomCents),
                'other_charges' => Money::format($otherCents + $discountCents),
                'charges_by_category' => $chargesByCategory,
                'discounts' => Money::format($discountCents),
                'policy_fees' => Money::format($feeCents),
                'existing_tax' => Money::format($existingTaxCents),
                'pending_room_tax' => Money::format($projectedTaxCents - $existingTaxCents),
                'projected_tax' => Money::format($projectedTaxCents),
                'projected_total_charges' => Money::format($projectedTotalChargesCents),
                'payments_received' => Money::format($paymentCents),
                'net_for_day' => Money::format($netDayCents),
            ],
            'pending_room_nights' => $pendingRoomNights,
            'no_shows' => $noShows,
            'cashier' => [
                'tills' => $tills,
                'payments_by_method' => $paymentsByMethod,
                'transactions' => $paymentTransactions,
                'payments_total' => Money::format($paymentCents),
                'petty_expenses' => $pettyExpenses->map(fn (PettyExpense $expense) => [
                    'id' => $expense->id,
                    'reference' => $expense->reference,
                    'category' => $expense->category,
                    'description' => $expense->description,
                    'payee' => $expense->payee,
                    'method' => $expense->method->value,
                    'amount' => $expense->amount,
                    'cashier' => $expense->cashier?->name,
                    'till_name' => $expense->tillSession?->name,
                    'recorded_at' => $expense->recorded_at,
                ])->values()->all(),
                'petty_expenses_total' => Money::format($pettyOutflowCents),
            ],
            'folios' => [
                'guest_ledger' => Money::format($guestLedgerCents),
                'in_house_company_ledger' => Money::format($windowBLedgerCents),
                'city_ledger' => Money::format($cityLedgerCents),
                'items' => $folioBalances,
            ],
        ];
    }
}
