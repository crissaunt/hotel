<?php

namespace App\Actions\Reservations;

use App\Enums\FolioEntryType;
use App\Enums\ReservationChangeType;
use App\Exceptions\FrontOfficeRuleException;
use App\Models\FolioEntry;
use App\Models\Reservation;
use App\Services\ReservationChangeLog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class SetNightlyRates
{
    public function __construct(private ReservationChangeLog $log) {}

    /**
     * Sets the price of individual nights. Nights already posted by night audit are locked.
     *
     * @param  list<array{date: string, amount: numeric-string|float}>  $nights
     */
    public function handle(Reservation $reservation, array $nights): Reservation
    {
        $stayNights = collect($reservation->stayNights())->map->toDateString();
        $posted = FolioEntry::query()
            ->whereIn('folio_id', $reservation->folios()->pluck('id'))
            ->where('entry_type', FolioEntryType::Room)
            ->pluck('entry_date')
            ->map->toDateString();

        foreach ($nights as $night) {
            $date = CarbonImmutable::parse($night['date'])->toDateString();
            if (! $stayNights->contains($date)) {
                throw new FrontOfficeRuleException("{$date} is not a night of this stay.");
            }
            if ($posted->contains($date)) {
                throw new FrontOfficeRuleException("The night of {$date} is already posted and can no longer be repriced.");
            }
        }

        DB::transaction(function () use ($reservation, $nights) {
            $reservationRoom = $reservation->reservationRooms()->with('nightlyRates')->firstOrFail();
            $changed = [];
            foreach ($nights as $night) {
                $date = CarbonImmutable::parse($night['date']);
                $was = (float) $reservationRoom->rateFor($date);
                if (abs($was - (float) $night['amount']) >= 0.005) {
                    $changed[] = sprintf('%s: %s → %s', ReservationChangeLog::day($date), number_format($was, 2), number_format((float) $night['amount'], 2));
                }
                $existing = $reservationRoom->nightlyRates()->whereDate('stay_date', $date)->first();
                $existing
                    ? $existing->update(['amount' => $night['amount']])
                    : $reservationRoom->nightlyRates()->create(['stay_date' => $date, 'amount' => $night['amount'], 'currency' => $reservation->currency]);
            }
            if ($changed !== []) {
                $this->log->record($reservation, ReservationChangeType::Rate, implode('; ', $changed));
            }
        });

        return $reservation->load('reservationRooms.nightlyRates');
    }
}
