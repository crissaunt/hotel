<?php

namespace App\Actions\Cashiering;

use App\Enums\CashierShift;
use App\Enums\TillStatus;
use App\Exceptions\FrontOfficeRuleException;
use App\Models\TillSession;
use App\Models\User;
use App\Services\BusinessDate;
use Illuminate\Support\Facades\DB;

class EnsureTillOpen
{
    private const DEFAULT_OPENING_AMOUNT = '2000.00';

    public function __construct(private BusinessDate $businessDate) {}

    public function handle(User $user): TillSession
    {
        return DB::transaction(function () use ($user) {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ($open = TillSession::query()->where('opened_by', $user->id)->where('status', TillStatus::Open)->first()) {
                return $open;
            }

            $hour = now()->hour;
            $shift = $hour < 14 ? CashierShift::Morning : ($hour < 22 ? CashierShift::Afternoon : CashierShift::Night);
            $businessDate = $this->businessDate->today();

            if (TillSession::query()->where('opened_by', $user->id)
                ->whereDate('business_date', $businessDate)
                ->where('shift', $shift->value)
                ->where('status', TillStatus::Closed)
                ->exists()) {
                throw new FrontOfficeRuleException('Your till for this shift is already counted and closed. A till will open automatically for your next shift.');
            }

            $suffix = 1;
            do {
                $name = "Front desk {$suffix}";
                $suffix++;
            } while (TillSession::query()->where('name', $name)->where('status', TillStatus::Open)->exists());

            return TillSession::query()->create([
                'name' => $name,
                'shift' => $shift,
                'business_date' => $businessDate,
                'opened_by' => $user->id,
                'opening_amount' => self::DEFAULT_OPENING_AMOUNT,
                'opening_notes' => 'Automatically opened for the cashier using the standard opening float.',
                'status' => TillStatus::Open,
                'opened_at' => now(),
            ]);
        });
    }
}
