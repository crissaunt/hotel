<?php

namespace App\Actions\FrontDesk;

use App\Actions\Folios\PostCharge;
use App\Enums\ChargeCategory;
use App\Enums\ReservationChangeType;
use App\Enums\ReservationStatus;
use App\Exceptions\FrontOfficeRuleException;
use App\Models\PropertySetting;
use App\Models\Reservation;
use App\Models\User;
use App\Services\ReservationChangeLog;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class ArrangeLateCheckout
{
    public function __construct(private PostCharge $postCharge, private ReservationChangeLog $log) {}

    /**
     * Lets an in-house guest keep the room past the standard check-out time on their departure day,
     * posting the agreed fee (if any) to the folio. A null time withdraws the arrangement; fees already posted stay.
     */
    public function handle(Reservation $reservation, ?string $time, ?string $fee, User $user): Reservation
    {
        if ($reservation->status !== ReservationStatus::InHouse) {
            throw new FrontOfficeRuleException('A late check-out can only be arranged for a guest who is in house.');
        }
        $standard = substr((string) PropertySetting::current()->check_out_time, 0, 5);
        if ($time !== null && $time <= $standard) {
            throw new FrontOfficeRuleException("Standard check-out is {$standard}. Choose a later time.");
        }

        return DB::transaction(function () use ($reservation, $time, $fee, $user) {
            $feeCents = $time === null ? 0 : Money::cents($fee);
            if ($feeCents > 0) {
                $this->postCharge->handle($reservation, [
                    'description' => "Late check-out until {$time}",
                    'amount' => Money::format($feeCents),
                    'category' => ChargeCategory::Room->value,
                ], $user);
            }
            $reservation->update(['late_checkout_time' => $time]);
            $this->log->record($reservation, ReservationChangeType::Others, $time === null
                ? 'Late check-out withdrawn.'
                : "Late check-out until {$time} on ".ReservationChangeLog::day($reservation->check_out).($feeCents > 0 ? '. Fee '.Money::format($feeCents).' posted.' : '. No fee.'));

            return $reservation;
        });
    }
}
