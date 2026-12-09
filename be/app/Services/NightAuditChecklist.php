<?php

namespace App\Services;

use App\Enums\FolioWindow;
use App\Enums\Occupancy;
use App\Enums\ReservationStatus;
use App\Enums\TillStatus;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\TillSession;
use App\Support\Money;

/**
 * What must be true before the business date can close. Blocking steps stop the audit; review steps only warn.
 */
class NightAuditChecklist
{
    public function __construct(
        private BusinessDate $businessDate,
        private RoomAvailability $availability,
        private FolioCalculator $calculator,
    ) {}

    /**
     * @return list<array{key: string, title: string, blocking: bool, done: bool, items: list<array<string, mixed>>}>
     */
    public function steps(): array
    {
        $today = $this->businessDate->today();

        return [
            $this->step('room_status', 'Room status matches housekeeping', true, $this->roomDiscrepancies()),
            $this->step('arrivals', 'Arrivals checked in, marked no-show, or cancelled', true, Reservation::query()
                ->with('leadGuest')
                ->whereIn('status', [ReservationStatus::Pending, ReservationStatus::Confirmed])
                ->whereDate('check_in', '<=', $today)
                ->orderBy('check_in')
                ->get()
                ->map(fn (Reservation $reservation) => [
                    'reservation_id' => $reservation->id,
                    'confirmation_number' => $reservation->confirmation_number,
                    'guest' => $reservation->guestName(),
                    'guaranteed' => $reservation->isGuaranteed(),
                ])->all()),
            $this->step('departures', 'Departures checked out or extended', true, Reservation::query()
                ->with('leadGuest')
                ->inHouse()
                ->whereDate('check_out', '<=', $today)
                ->get()
                ->map(fn (Reservation $reservation) => [
                    'reservation_id' => $reservation->id,
                    'confirmation_number' => $reservation->confirmation_number,
                    'guest' => $reservation->guestName(),
                ])->all()),
            $this->step('tills', 'All tills counted and closed', true, TillSession::query()
                ->with('openedBy')
                ->where('status', TillStatus::Open)
                ->get()
                ->map(fn (TillSession $till) => ['till_id' => $till->id, 'name' => $till->name, 'cashier' => $till->openedBy?->name])
                ->all()),
            $this->step('folios', 'Unguaranteed guests with a balance reviewed', false, $this->unguaranteedBalances()),
        ];
    }

    /**
     * @return list<array{key: string, title: string, blocking: bool, done: bool, items: list<array<string, mixed>>}>
     */
    public function blockingSteps(): array
    {
        return array_values(array_filter($this->steps(), fn (array $step) => $step['blocking'] && ! $step['done']));
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array{key: string, title: string, blocking: bool, done: bool, items: list<array<string, mixed>>}
     */
    private function step(string $key, string $title, bool $blocking, array $items): array
    {
        return ['key' => $key, 'title' => $title, 'blocking' => $blocking, 'done' => $items === [], 'items' => array_values($items)];
    }

    /**
     * A "skip" is a room the desk thinks is occupied but housekeeping found empty; a "sleeper" is the reverse.
     *
     * @return list<array<string, mixed>>
     */
    private function roomDiscrepancies(): array
    {
        $occupiedByDesk = $this->availability->occupiedRoomIds();

        return Room::query()->orderBy('number')->get()
            ->filter(fn (Room $room) => in_array($room->id, $occupiedByDesk, true) !== ($room->housekeeping_occupancy === Occupancy::Occupied))
            ->map(fn (Room $room) => [
                'room_id' => $room->id,
                'room' => $room->number,
                'type' => in_array($room->id, $occupiedByDesk, true) ? 'Skip' : 'Sleeper',
                'desk' => in_array($room->id, $occupiedByDesk, true) ? 'Occupied' : 'Vacant',
                'housekeeping' => $room->housekeeping_occupancy->value,
            ])->values()->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function unguaranteedBalances(): array
    {
        return Reservation::query()->with(['leadGuest', 'folios.entries', 'folios.payments', 'folios.reservation'])->inHouse()->get()
            ->reject(fn (Reservation $reservation) => $reservation->isGuaranteed())
            ->map(function (Reservation $reservation) {
                $folio = $reservation->folios->firstWhere('window', FolioWindow::Guest);

                return ['reservation' => $reservation, 'balance' => $folio ? $this->calculator->balanceInCents($folio) : 0];
            })
            ->filter(fn (array $row) => $row['balance'] > 0)
            ->map(fn (array $row) => [
                'reservation_id' => $row['reservation']->id,
                'guest' => $row['reservation']->guestName(),
                'balance' => Money::format($row['balance']),
            ])->values()->all();
    }
}
