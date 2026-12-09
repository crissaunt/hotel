<?php

namespace App\Actions\Folios;

use App\Enums\PaymentMethod;
use App\Enums\ReservationStatus;
use App\Exceptions\FrontOfficeRuleException;
use App\Models\Folio;
use App\Models\Payment;
use App\Models\User;
use App\Services\CashDrawer;
use App\Services\FolioCalculator;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class RecordFolioPayment
{
    public function __construct(private FolioCalculator $calculator, private CashDrawer $drawer) {}

    /**
     * Takes a payment against one billing window. It is stamped with the cashier and their open till,
     * which starts automatically when needed for cash. Guests without a guarantee may pay in advance as a deposit; guaranteed bills cannot be overpaid.
     */
    public function handle(Folio $folio, PaymentMethod $method, string $amount, ?string $reference, User $user): Payment
    {
        $cents = Money::cents($amount);

        return DB::transaction(function () use ($folio, $method, $cents, $reference, $user) {
            // Lock the folio so two cashiers cannot both settle the same balance.
            $folio = Folio::query()->with('reservation')->lockForUpdate()->findOrFail($folio->id);
            if ($folio->status === 'Closed') {
                throw new FrontOfficeRuleException('This folio is closed.');
            }
            $summary = $this->calculator->summarizeInCents($folio);
            // An unguaranteed guest may pay in advance (a deposit to sign charges against); otherwise no overpaying.
            $mayPrepay = $summary['total'] === 0 || ! $folio->reservation->isGuaranteed();
            if (! $mayPrepay && $cents > $summary['balance']) {
                throw new FrontOfficeRuleException('Payment is more than the '.Money::format($summary['balance']).' owed on this window.');
            }

            $till = $this->drawer->tillForMovement($user, $method);
            $payment = $folio->payments()->create([
                'reservation_id' => $folio->reservation_id,
                'till_session_id' => $till?->id,
                'received_by' => $user->id,
                'method' => $method,
                'amount' => Money::format($cents),
                'currency' => $folio->currency,
                'reference' => $reference,
                'received_at' => now(),
                'status' => 'Posted',
            ]);
            $payment->update(['receipt_number' => 'RCT-'.str_pad((string) $payment->id, 6, '0', STR_PAD_LEFT)]);

            $reservation = $folio->reservation;
            $totalPaidCents = Money::cents((string) Payment::query()->where('reservation_id', $reservation->id)->where('status', 'Posted')->sum('amount'));
            $estimatedCents = Money::cents((string) $reservation->estimated_total);
            $noRoomPayment = $reservation->payment_option === 'No Payment Required';
            $reservation->update(['payment_status' => ($noRoomPayment && $estimatedCents <= 0) || ($estimatedCents > 0 && $totalPaidCents >= $estimatedCents) ? 'Paid' : ($totalPaidCents <= 0 ? 'Unpaid' : 'Partially paid')]);
            $requiredDeposit = Money::cents((string) $reservation->deposit_required);
            if ($reservation->status->value === 'Pending' && $requiredDeposit > 0) {
                $paidCents = Money::cents((string) ($reservation->folios()
                    ->withSum(['payments as posted_payment_total' => fn ($query) => $query->where('status', 'Posted')], 'amount')
                    ->get()
                    ->sum('posted_payment_total')));
                if ($paidCents >= $requiredDeposit) {
                    // The deposit confirms the booking; the cashier who took it is the card's "approved by".
                    $reservation->update(['status' => ReservationStatus::Confirmed, 'approved_by' => $user->id, 'approved_at' => now()]);
                }
            }

            return $payment;
        });
    }
}
