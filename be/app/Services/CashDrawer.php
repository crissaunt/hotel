<?php

namespace App\Services;

use App\Actions\Cashiering\EnsureTillOpen;
use App\Enums\PaymentMethod;
use App\Enums\TillStatus;
use App\Models\TillSession;
use App\Models\User;
use App\Support\Money;

/**
 * Links money to the till it went through. A cashier works one open till at a time,
 * and cash can only be taken or paid out from an open till.
 */
class CashDrawer
{
    public function __construct(private EnsureTillOpen $ensureTillOpen) {}

    public function openTillFor(User $user): ?TillSession
    {
        return TillSession::query()->where('opened_by', $user->id)->where('status', TillStatus::Open)->first();
    }

    /** The till a movement should be booked to. Cashier tills open automatically when cash is handled. */
    public function tillForMovement(User $user, PaymentMethod $method): ?TillSession
    {
        $till = $this->openTillFor($user);
        if ($method->needsTill() && ! $till) {
            return $this->ensureTillOpen->handle($user);
        }

        return $till;
    }

    /** Opening float plus cash taken, minus cash paid out, through this till only. */
    public function expectedCashInCents(TillSession $till): int
    {
        $cashIn = $till->payments()->posted()->where('method', PaymentMethod::Cash)->get()->sum(fn ($payment) => Money::cents($payment->amount));
        $cashOut = $till->pettyExpenses()->where('status', 'Recorded')->where('method', PaymentMethod::Cash)->get()->sum(fn ($expense) => Money::cents($expense->amount));

        return Money::cents($till->opening_amount) + $cashIn - $cashOut;
    }
}
