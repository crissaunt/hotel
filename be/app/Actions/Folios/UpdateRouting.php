<?php

namespace App\Actions\Folios;

use App\Enums\ChargeCategory;
use App\Exceptions\FrontOfficeRuleException;
use App\Models\Reservation;

class UpdateRouting
{
    /**
     * Sets which billing window each charge category goes to, e.g. room to the company and food to the guest.
     * Only future postings follow the new rule; lines already posted stay where they are (move them if needed).
     *
     * @param  array<string, string>  $routing  category value => window value
     */
    public function handle(Reservation $reservation, array $routing): Reservation
    {
        if (! $reservation->hasCompanyWindow()) {
            throw new FrontOfficeRuleException('Routing needs a company or third-party payer on the booking.');
        }
        $known = array_map(fn (ChargeCategory $category) => $category->value, ChargeCategory::cases());
        $reservation->update(['routing' => array_intersect_key($routing, array_flip($known))]);

        return $reservation;
    }
}
