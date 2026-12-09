<?php

namespace App\Actions\Folios;

use App\Enums\PaymentMethod;
use App\Exceptions\FrontOfficeRuleException;
use App\Models\Folio;
use App\Models\Payment;
use App\Models\User;
use App\Services\CashDrawer;
use App\Services\FolioCalculator;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class RefundPayment
{
    public function __construct(private FolioCalculator $calculator, private CashDrawer $drawer) {}

    /**
     * Pays money back out of a billing window, for example an overpayment or a cancelled service. It is recorded
     * as a negative payment, stamped to the cashier's till (a cash refund leaves the drawer), and can never be more
     * than the window has actually taken.
     */
    public function handle(Folio $folio, PaymentMethod $method, string $amount, string $reason, User $user): Payment
    {
        $cents = Money::cents($amount);
        if ($cents <= 0) {
            throw new FrontOfficeRuleException('Enter a refund amount greater than zero.');
        }
        if (trim($reason) === '') {
            throw new FrontOfficeRuleException('Give a reason for the refund.');
        }

        return DB::transaction(function () use ($folio, $method, $cents, $reason, $user) {
            // Lock the folio so a refund and a payment cannot race on the same balance.
            $folio = Folio::query()->with('reservation')->lockForUpdate()->findOrFail($folio->id);
            if ($folio->status === 'Closed') {
                throw new FrontOfficeRuleException('This folio is closed. A refund after checkout is made against the company invoice.');
            }
            $paid = $this->calculator->summarizeInCents($folio)['paid'];
            if ($cents > $paid) {
                throw new FrontOfficeRuleException('A refund cannot be more than the '.Money::format($paid).' this window has taken.');
            }
            $till = $this->drawer->tillForMovement($user, $method);
            $refund = $folio->payments()->create([
                'reservation_id' => $folio->reservation_id,
                'till_session_id' => $till?->id,
                'received_by' => $user->id,
                'method' => $method,
                'amount' => Money::format(-$cents),
                'currency' => $folio->currency,
                'reference' => $reason,
                'received_at' => now(),
                'status' => 'Posted',
            ]);
            $refund->update(['receipt_number' => 'RFD-'.str_pad((string) $refund->id, 6, '0', STR_PAD_LEFT)]);

            return $refund;
        });
    }
}
