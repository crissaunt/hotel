<?php

namespace App\Actions\Cashiering;

use App\Enums\CashierShift;
use App\Enums\TillStatus;
use App\Exceptions\FrontOfficeRuleException;
use App\Models\TillSession;
use App\Models\User;
use App\Services\BusinessDate;
use App\Services\CashDrawer;
use Illuminate\Support\Facades\DB;

class OpenTill
{
    public function __construct(private CashDrawer $drawer, private BusinessDate $businessDate) {}

    /** Opens a drawer for a cashier's shift with a counted float. One open till per cashier, one cashier per drawer. */
    public function handle(User $user, string $name, CashierShift $shift, string $openingAmount, ?string $notes): TillSession
    {
        return DB::transaction(function () use ($user, $name, $shift, $openingAmount, $notes) {
            if ($open = $this->drawer->openTillFor($user)) {
                throw new FrontOfficeRuleException("You already have {$open->name} open. Close it before opening another till.");
            }
            if (TillSession::query()->where('name', $name)->where('status', TillStatus::Open)->lockForUpdate()->exists()) {
                throw new FrontOfficeRuleException("{$name} is already open by another cashier.");
            }

            return TillSession::query()->create([
                'name' => $name,
                'shift' => $shift,
                'business_date' => $this->businessDate->today(),
                'opened_by' => $user->id,
                'opening_amount' => $openingAmount,
                'opening_notes' => $notes,
                'status' => TillStatus::Open,
                'opened_at' => now(),
            ]);
        });
    }
}
