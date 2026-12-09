<?php

namespace App\Services;

use App\Enums\ReservationChangeType;
use App\Models\Reservation;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Auth;

/** Writes the card's "Changes / amendments" lines, noted by the signed-in staff member. */
class ReservationChangeLog
{
    public function record(Reservation $reservation, ReservationChangeType $type, string $detail): void
    {
        $reservation->amendments()->create([
            'type' => $type,
            'detail' => mb_substr($detail, 0, 500),
            'noted_by' => Auth::id(),
            'noted_at' => now(),
        ]);
    }

    /** Logs a move of the stay's dates: a new arrival date, a later departure (extension), or anything else. */
    public function recordDates(Reservation $reservation, CarbonInterface $fromIn, CarbonInterface $fromOut, CarbonInterface $toIn, CarbonInterface $toOut): void
    {
        $arrivalMoved = ! $fromIn->isSameDay($toIn);
        $departureMoved = ! $fromOut->isSameDay($toOut);
        if (! $arrivalMoved && ! $departureMoved) {
            return;
        }

        if ($arrivalMoved) {
            $this->record($reservation, ReservationChangeType::ArrivalDate, sprintf(
                'Arrival %s → %s, departure %s → %s', self::day($fromIn), self::day($toIn), self::day($fromOut), self::day($toOut),
            ));

            return;
        }

        $detail = sprintf('Departure %s → %s', self::day($fromOut), self::day($toOut));
        $toOut->isAfter($fromOut)
            ? $this->record($reservation, ReservationChangeType::Extension, $detail)
            : $this->record($reservation, ReservationChangeType::Others, "Stay shortened. {$detail}");
    }

    public static function day(CarbonInterface $date): string
    {
        return $date->format('j M Y');
    }
}
