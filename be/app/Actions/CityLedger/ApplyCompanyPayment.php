<?php

namespace App\Actions\CityLedger;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Exceptions\FrontOfficeRuleException;
use App\Models\Company;
use App\Models\Payment;
use App\Models\User;
use App\Services\CashDrawer;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ApplyCompanyPayment
{
    public function __construct(private CashDrawer $drawer) {}

    /**
     * Applies one company payment across its open invoices, oldest first, until the money runs out.
     *
     * @return Collection<int, Payment>
     */
    public function handle(Company $company, PaymentMethod $method, string $amount, ?string $reference, User $user): Collection
    {
        return DB::transaction(function () use ($company, $method, $amount, $reference, $user) {
            $invoices = $company->invoices()->open()->orderBy('issue_date')->orderBy('id')->lockForUpdate()->get();
            $outstanding = $invoices->sum(fn ($invoice) => Money::cents($invoice->balance()));
            $remaining = Money::cents($amount);
            if ($remaining <= 0 || $remaining > $outstanding) {
                throw new FrontOfficeRuleException('Enter a payment no greater than the '.Money::format($outstanding)." {$company->name} owes.");
            }

            $till = $this->drawer->tillForMovement($user, $method);
            $batch = 'CORP-'.Str::upper(Str::random(8));
            $payments = collect();

            foreach ($invoices as $invoice) {
                if ($remaining <= 0) {
                    break;
                }
                $applied = min($remaining, Money::cents($invoice->balance()));
                $payment = $invoice->payments()->create([
                    'reservation_id' => $invoice->reservation_id,
                    'folio_id' => $invoice->folio_id,
                    'till_session_id' => $till?->id,
                    'received_by' => $user->id,
                    'method' => $method,
                    'amount' => Money::format($applied),
                    'currency' => $invoice->currency,
                    'reference' => $reference,
                    'corporate_batch_reference' => $batch,
                    'received_at' => now(),
                    'status' => 'Posted',
                ]);
                $payment->update(['receipt_number' => 'RCT-'.str_pad((string) $payment->id, 6, '0', STR_PAD_LEFT)]);

                $paid = Money::cents($invoice->amount_paid) + $applied;
                $invoice->update([
                    'amount_paid' => Money::format($paid),
                    'status' => $paid >= Money::cents($invoice->total_amount) ? InvoiceStatus::Paid : InvoiceStatus::Open,
                ]);
                $remaining -= $applied;
                $payments->push($payment);
            }

            return $payments;
        });
    }
}
