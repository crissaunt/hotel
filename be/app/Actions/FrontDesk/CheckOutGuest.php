<?php

namespace App\Actions\FrontDesk;

use App\Enums\ChargeCategory;
use App\Enums\FolioEntryStatus;
use App\Enums\FolioEntryType;
use App\Enums\FolioWindow;
use App\Enums\HousekeepingStatus;
use App\Enums\InvoiceStatus;
use App\Enums\Occupancy;
use App\Enums\PaymentGuarantee;
use App\Enums\PaymentMethod;
use App\Enums\ReservationChangeType;
use App\Enums\ReservationStatus;
use App\Exceptions\FrontOfficeRuleException;
use App\Models\Folio;
use App\Models\Invoice;
use App\Models\PropertySetting;
use App\Models\Reservation;
use App\Models\User;
use App\Services\BusinessDate;
use App\Services\CashDrawer;
use App\Services\FolioCalculator;
use App\Services\ReservationChangeLog;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class CheckOutGuest
{
    public function __construct(private FolioCalculator $calculator, private BusinessDate $businessDate, private CashDrawer $drawer, private ReservationChangeLog $log) {}

    /**
     * Closes the stay. The guest must settle window A. Window B may stay unpaid only on an approved company account:
     * its balance becomes a company invoice on the city ledger, due in the property's payment terms.
     */
    public function handle(Reservation $reservation, User $user, ?string $notes = null): Reservation
    {
        if ($reservation->status !== ReservationStatus::InHouse) {
            throw new FrontOfficeRuleException('Only a guest who is in house can be checked out.');
        }

        return DB::transaction(function () use ($reservation, $user, $notes) {
            // Night audit posts room nights only when it closes a day. Bill the nights it has not reached yet first,
            // so the balance below includes the room and an unused deposit is not refunded in its place.
            $today = $this->businessDate->today();
            $departure = $reservation->check_out->lessThan($today) ? $reservation->check_out : $today;
            $this->postUnauditedRoomNights($reservation, $departure, $user);

            $reservation->load('folios.entries', 'folios.payments');
            $guestFolio = $reservation->folioFor(FolioWindow::Guest);
            $guestBalance = $this->calculator->balanceInCents($guestFolio);
            if ($guestBalance > 0) {
                throw new FrontOfficeRuleException('The guest still owes '.Money::format($guestBalance).' on window A. Take payment before checkout.', ['window' => 'A', 'balance' => Money::format($guestBalance)]);
            }

            $companyFolio = $reservation->hasCompanyWindow() ? $reservation->folioFor(FolioWindow::Company) : null;
            $companyBalance = $companyFolio ? $this->calculator->balanceInCents($companyFolio) : 0;
            $mayBillCompany = $reservation->company_id
                && $reservation->payment_guarantee === PaymentGuarantee::CompanyAccount
                && $reservation->balance_on_account_approved;
            if ($companyBalance > 0 && ! $mayBillCompany) {
                throw new FrontOfficeRuleException('Window B has '.Money::format($companyBalance).' outstanding. Collect it, or approve it on the company account, before checkout.', ['window' => 'B', 'balance' => Money::format($companyBalance)]);
            }

            $this->refundUnusedDeposit($guestFolio, $user);

            $settings = PropertySetting::current();
            $totals = collect([$guestFolio, $companyFolio])->filter()->map(fn ($folio) => $this->calculator->summarizeInCents($folio));
            $reservation->checkOutRecord()->create([
                'processed_by' => $user->id,
                'checked_out_at' => now(),
                'subtotal' => Money::format($totals->sum('subtotal')),
                'tax_rate' => $reservation->is_tax_exempt ? 0 : $settings->vat_rate,
                'tax_amount' => Money::format($totals->sum('tax')),
                'total_amount' => Money::format($totals->sum('total')),
                'notes' => $notes,
            ]);

            if ($companyFolio && $companyBalance > 0) {
                $this->raiseCityLedgerInvoice($reservation, $companyFolio->id, $user, $settings);
            }

            // Leaving before the booked date is an early departure: the stay ends today and the unused nights go back on sale.
            $today = $this->businessDate->today();
            if ($reservation->check_out->greaterThan($today)) {
                $this->log->record($reservation, ReservationChangeType::Others, sprintf('Early check-out. Departure %s → %s', ReservationChangeLog::day($reservation->check_out), ReservationChangeLog::day($today)));
            }
            $reservation->update([
                'status' => ReservationStatus::CheckedOut,
                'check_out' => $reservation->check_out->greaterThan($today) ? $today : $reservation->check_out,
            ]);
            $reservation->folios()->update(['status' => 'Closed']);
            $reservationRoom = $reservation->reservationRooms()->with('room')->firstOrFail();
            $reservationRoom->update(['status' => 'Checked out']);
            $reservationRoom->room?->update([
                'housekeeping_status' => HousekeepingStatus::Dirty,
                'housekeeping_occupancy' => Occupancy::Vacant,
            ]);

            return $reservation->fresh(['leadGuest', 'folios', 'checkOutRecord', 'reservationRooms.room']);
        });
    }

    /**
     * Posts each stay night before the departure date that has no room line yet, at that night's rate,
     * to the same window night audit uses. Nights audit already posted are left alone.
     */
    private function postUnauditedRoomNights(Reservation $reservation, CarbonInterface $departure, User $user): void
    {
        $folio = $reservation->folioFor($reservation->windowFor(ChargeCategory::Room));
        $reservationRooms = $reservation->reservationRooms()->with('nightlyRates')->get();

        foreach ($reservation->stayNights() as $night) {
            if ($night->greaterThanOrEqualTo($departure)) {
                continue;
            }
            foreach ($reservationRooms as $reservationRoom) {
                $date = $night->toDateString();
                $references = ["NA-{$date}-{$reservationRoom->id}", "CO-{$date}-{$reservationRoom->id}"];
                if ($folio->entries()->whereIn('reference', $references)->exists()) {
                    continue;
                }
                $folio->entries()->create([
                    'entry_type' => FolioEntryType::Room,
                    'status' => FolioEntryStatus::Posted,
                    'description' => 'Room charge · night of '.$night->format('d M Y'),
                    'category' => ChargeCategory::Room,
                    'reference' => $references[1],
                    'amount' => Money::format(Money::cents($reservationRoom->rateFor($night))),
                    'currency' => $reservation->currency,
                    'entry_date' => $night,
                    'posted_at' => now(),
                    'posted_by' => $user->id,
                ]);
            }
        }
    }

    /**
     * A deposit the guest did not use is paid back at checkout, the same way it came in:
     * a card deposit goes back to the card, cash comes out of the cashier's open till.
     */
    private function refundUnusedDeposit(Folio $folio, User $user): void
    {
        $credit = $this->calculator->creditInCents($folio);
        if ($credit <= 0) {
            return;
        }
        $lastPayment = $folio->payments->where('status', 'Posted')->where('amount', '>', 0)->sortByDesc('received_at')->first();
        $method = $lastPayment?->method ?? PaymentMethod::Cash;
        $till = $this->drawer->tillForMovement($user, $method);

        $refund = $folio->payments()->create([
            'reservation_id' => $folio->reservation_id,
            'till_session_id' => $till?->id,
            'received_by' => $user->id,
            'method' => $method,
            'amount' => Money::format(-$credit),
            'currency' => $folio->currency,
            'reference' => 'Refund of unused deposit',
            'received_at' => now(),
            'status' => 'Posted',
        ]);
        $refund->update(['receipt_number' => 'RFD-'.str_pad((string) $refund->id, 6, '0', STR_PAD_LEFT)]);
    }

    private function raiseCityLedgerInvoice(Reservation $reservation, int $folioId, User $user, PropertySetting $settings): Invoice
    {
        $folio = $reservation->folios()->findOrFail($folioId);
        $summary = $this->calculator->summarizeInCents($folio);
        $today = $this->businessDate->today();

        return Invoice::query()->create([
            'invoice_number' => 'INV-'.$reservation->confirmation_number,
            'reservation_id' => $reservation->id,
            'folio_id' => $folio->id,
            'company_id' => $reservation->company_id,
            'issued_by' => $user->id,
            'status' => InvoiceStatus::Open,
            'issue_date' => $today,
            'due_date' => $today->addDays($settings->city_ledger_payment_days),
            'bill_to_name' => $reservation->company?->name ?? (string) $reservation->billing_name,
            'bill_to_address' => $reservation->company?->billing_address,
            'subtotal' => Money::format($summary['subtotal']),
            'tax_rate' => $reservation->is_tax_exempt ? 0 : $settings->vat_rate,
            'tax_amount' => Money::format($summary['tax']),
            // Only what the company still owes goes to the ledger; anything it already paid stays on the folio.
            'total_amount' => Money::format($summary['balance']),
            'amount_paid' => '0.00',
            'currency' => $reservation->currency,
        ]);
    }
}
