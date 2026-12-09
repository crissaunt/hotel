<?php

namespace App\Actions\NightAudit;

use App\Actions\Reservations\MarkNoShow;
use App\Enums\ReservationStatus;
use App\Exceptions\FrontOfficeRuleException;
use App\Models\Reservation;
use App\Models\User;
use App\Services\BusinessDate;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class ProcessNightAuditNoShows
{
    public function __construct(
        private BusinessDate $businessDate,
        private MarkNoShow $markNoShow,
    ) {}

    /**
     * Marks pending/confirmed arrivals due on or before the business date as no-shows inside one transaction.
     *
     * @param  list<int>|null  $reservationIds
     * @return list<array{reservation_id: int, confirmation_number: string, guest: string, policy_fee: string}>
     */
    public function handle(?array $reservationIds, User $user): array
    {
        $today = $this->businessDate->today();

        return DB::transaction(function () use ($reservationIds, $user, $today) {
            $query = Reservation::query()
                ->with('leadGuest')
                ->whereIn('status', [ReservationStatus::Pending, ReservationStatus::Confirmed])
                ->whereDate('check_in', '<=', $today)
                ->orderBy('check_in')
                ->lockForUpdate();

            if ($reservationIds !== null && $reservationIds !== []) {
                $query->whereIn('id', $reservationIds);
            }

            $arrivals = $query->get();
            if ($arrivals->isEmpty()) {
                throw new FrontOfficeRuleException('There are no due arrivals left to mark as no-show.');
            }

            $processed = [];
            foreach ($arrivals as $reservation) {
                $fee = $this->markNoShow->handle($reservation, $user);
                $processed[] = [
                    'reservation_id' => $reservation->id,
                    'confirmation_number' => $reservation->confirmation_number,
                    'guest' => $reservation->guestName(),
                    'policy_fee' => Money::format($fee),
                ];
            }

            return $processed;
        });
    }
}
