<?php

namespace App\Actions\Cashiering;

use App\Enums\TillStatus;
use App\Exceptions\FrontOfficeRuleException;
use App\Models\TillSession;
use App\Models\User;
use App\Services\CashDrawer;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class CloseTill
{
    public function __construct(private CashDrawer $drawer) {}

    /**
     * Blind close: the cashier submits what they counted without seeing what the system expects.
     * If the count is over or short, it must be explained before the till closes.
     */
    public function handle(TillSession $till, string $countedAmount, ?string $varianceNote, User $user): TillSession
    {
        if ($till->status !== TillStatus::Open) {
            throw new FrontOfficeRuleException('This till is already closed.');
        }
        if ($till->opened_by !== $user->id) {
            throw new FrontOfficeRuleException('Only the cashier who opened a till can count and close it.');
        }

        return DB::transaction(function () use ($till, $countedAmount, $varianceNote, $user) {
            $expected = $this->drawer->expectedCashInCents($till);
            $counted = Money::cents($countedAmount);
            $variance = $counted - $expected;

            if ($variance !== 0 && blank($varianceNote)) {
                throw new FrontOfficeRuleException(
                    'Your count is '.($variance > 0 ? 'over' : 'short').' by '.Money::format(abs($variance)).'. Recount, or explain the difference to close.',
                    ['variance' => Money::format($variance)],
                );
            }

            $till->update([
                'closing_amount' => Money::format($counted),
                'expected_amount' => Money::format($expected),
                'variance' => Money::format($variance),
                'variance_note' => $varianceNote,
                'status' => TillStatus::Closed,
                'closed_by' => $user->id,
                'closed_at' => now(),
            ]);

            return $till;
        });
    }
}
