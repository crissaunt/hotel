<?php

namespace App\Actions\Folios;

use App\Enums\ChargeCategory;
use App\Enums\FolioEntryStatus;
use App\Enums\FolioEntryType;
use App\Enums\ReservationStatus;
use App\Exceptions\FrontOfficeRuleException;
use App\Models\FolioEntry;
use App\Models\Reservation;
use App\Models\User;
use App\Services\BusinessDate;
use App\Services\FolioCalculator;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class ApplyDiscount
{
    public function __construct(private FolioCalculator $calculator, private BusinessDate $businessDate) {}

    /**
     * Gives a stay one discount, posted as a negative line on the window that pays for the room.
     * A new discount replaces the previous one (the old line is voided, not deleted).
     */
    public function handle(Reservation $reservation, string $amount, string $reason, User $user): FolioEntry
    {
        if ($reservation->status !== ReservationStatus::InHouse) {
            throw new FrontOfficeRuleException('Discounts are applied to a guest who is in house.');
        }
        $cents = Money::cents($amount);

        return DB::transaction(function () use ($reservation, $cents, $reason, $user) {
            $this->voidExisting($reservation, 'Replaced by a new discount');
            $folio = $reservation->folioFor($reservation->windowFor(ChargeCategory::Room));
            $roomAndCharges = $folio->entries()->active()->get()->sum(fn ($entry) => Money::cents($entry->amount));
            if ($cents <= 0 || $cents > $roomAndCharges) {
                throw new FrontOfficeRuleException('A discount must be more than zero and no more than the '.Money::format($roomAndCharges).' posted on this bill.');
            }

            return $folio->entries()->create([
                'entry_type' => FolioEntryType::Discount,
                'status' => FolioEntryStatus::Posted,
                'description' => "Discount · {$reason}",
                'category' => ChargeCategory::Room,
                'amount' => Money::format(-$cents),
                'currency' => $reservation->currency,
                'entry_date' => $this->businessDate->today(),
                'posted_at' => now(),
                'posted_by' => $user->id,
                'void_reason' => null,
            ]);
        });
    }

    public function remove(Reservation $reservation): void
    {
        $this->voidExisting($reservation, 'Discount removed');
    }

    private function voidExisting(Reservation $reservation, string $reason): void
    {
        FolioEntry::query()
            ->whereIn('folio_id', $reservation->folios()->pluck('id'))
            ->where('entry_type', FolioEntryType::Discount)
            ->active()
            ->update(['status' => FolioEntryStatus::Voided, 'void_reason' => $reason, 'voided_at' => now()]);
    }
}
