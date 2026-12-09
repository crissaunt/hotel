<?php

namespace App\Actions\Reservations;

use App\Enums\ChargeCategory;
use App\Enums\FolioEntryStatus;
use App\Enums\FolioEntryType;
use App\Models\Reservation;
use App\Models\User;
use App\Services\BusinessDate;
use App\Services\CancellationPolicy;
use App\Support\Money;

/** Posts the one-night no-show or late-cancellation fee to the folio that pays for the room. */
class PostPolicyFee
{
    public function __construct(private CancellationPolicy $policy, private BusinessDate $businessDate) {}

    public function handle(Reservation $reservation, string $kind, ?User $user): int
    {
        $fee = $this->policy->feeInCents($reservation);
        if ($fee <= 0) {
            return 0;
        }

        $reservation->folioFor($reservation->windowFor(ChargeCategory::Room))->entries()->create([
            'entry_type' => FolioEntryType::Fee,
            'status' => FolioEntryStatus::Posted,
            'description' => "{$kind} fee · first night",
            'category' => ChargeCategory::Room,
            'reference' => $reservation->guarantee_reference ?? $reservation->payment_guarantee?->value,
            'amount' => Money::format($fee),
            'currency' => $reservation->currency,
            'entry_date' => $this->businessDate->today(),
            'posted_at' => now(),
            'posted_by' => $user?->id,
        ]);

        return $fee;
    }
}
