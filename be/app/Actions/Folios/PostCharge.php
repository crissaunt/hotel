<?php

namespace App\Actions\Folios;

use App\Enums\ChargeCategory;
use App\Enums\FolioEntryStatus;
use App\Enums\FolioEntryType;
use App\Enums\FolioWindow;
use App\Enums\ReservationStatus;
use App\Exceptions\FrontOfficeRuleException;
use App\Models\FolioEntry;
use App\Models\PropertySetting;
use App\Models\Reservation;
use App\Models\User;
use App\Services\BusinessDate;
use App\Services\GuestCreditPolicy;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class PostCharge
{
    public function __construct(private GuestCreditPolicy $credit, private BusinessDate $businessDate) {}

    /**
     * Posts a charge (restaurant, laundry, parking…) to an in-house stay. Routing picks the billing window
     * unless one is given, and the guest's window only accepts charges the guest is allowed to sign.
     *
     * @param  array{description: string, amount: numeric-string|float, category?: string|null, window?: string|null, reference?: string|null, outlet?: string|null}  $data
     */
    public function handle(Reservation $reservation, array $data, User $user): FolioEntry
    {
        if ($reservation->status !== ReservationStatus::InHouse) {
            throw new FrontOfficeRuleException('Charges can only be posted to a guest who is in house.');
        }

        $category = isset($data['category']) ? ChargeCategory::from($data['category']) : ChargeCategory::fromDescription($data['description']);
        $window = isset($data['window']) ? FolioWindow::from($data['window']) : $reservation->windowFor($category);
        if ($window === FolioWindow::Company && ! $reservation->hasCompanyWindow()) {
            throw new FrontOfficeRuleException('This stay has no company window. Post the charge to the guest.');
        }

        $amount = Money::cents($data['amount']);
        $withTax = $amount + ($reservation->is_tax_exempt ? 0 : Money::tax($amount, PropertySetting::current()->vat_rate));
        if (! $this->credit->canSign($reservation, $window, $withTax)) {
            throw new FrontOfficeRuleException(
                'This guest has no card or company guarantee and not enough deposit to sign '.Money::format($withTax).'. Take a deposit or ask the guest to pay now.',
                ['required' => Money::format($withTax)],
            );
        }

        return DB::transaction(fn () => $reservation->folioFor($window)->entries()->create([
            'entry_type' => FolioEntryType::Charge,
            'status' => FolioEntryStatus::Posted,
            'description' => $data['description'],
            'category' => $category,
            'outlet' => $data['outlet'] ?? null,
            'reference' => $data['reference'] ?? null,
            'amount' => Money::format($amount),
            'currency' => $reservation->currency,
            'entry_date' => $this->businessDate->today(),
            'posted_at' => now(),
            'posted_by' => $user->id,
        ]));
    }
}
