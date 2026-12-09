<?php

namespace App\Services\Reports;

use App\Enums\ChargeCategory;
use App\Enums\FolioEntryType;
use App\Enums\FolioWindow;
use App\Enums\ReservationStatus;
use App\Models\FolioEntry;
use App\Models\Invoice;
use App\Models\Reservation;
use App\Models\Room;
use App\Services\FolioCalculator;
use App\Support\Money;
use Carbon\CarbonImmutable;

/**
 * The manager's morning report. Room figures come from room nights posted by night audit,
 * so a stay counts for exactly the nights that fall inside the period.
 */
class FlashReport
{
    public function __construct(private FolioCalculator $calculator) {}

    /**
     * @return array<string, mixed>
     */
    public function forDate(CarbonImmutable $date): array
    {
        return [
            'date' => $date->toDateString(),
            'day' => $this->period($date, $date),
            'month_to_date' => $this->period($date->startOfMonth(), $date),
            'guest_ledger' => Money::format($this->guestLedgerInCents()),
            'city_ledger' => Money::format(Invoice::query()->open()->get()->sum(fn (Invoice $invoice) => Money::cents($invoice->balance()))),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function period(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $days = (int) $from->diffInDays($to) + 1;
        $roomsToSell = Room::query()->where('is_out_of_service', false)->count() * $days;
        $entries = FolioEntry::query()->active()->whereDate('entry_date', '>=', $from)->whereDate('entry_date', '<=', $to)->get();

        $roomNights = $entries->where('entry_type', FolioEntryType::Room);
        $occupied = $roomNights->count();
        $roomRevenue = $roomNights->sum(fn ($entry) => Money::cents($entry->amount));
        $byCategory = $entries->where('entry_type', FolioEntryType::Charge)
            ->groupBy(fn ($entry) => ($entry->category ?? ChargeCategory::Other)->value)
            ->map(fn ($group) => Money::format($group->sum(fn ($entry) => Money::cents($entry->amount))));

        $count = fn (ReservationStatus $status, string $column) => Reservation::query()->where('status', $status)
            ->whereDate($column, '>=', $from)->whereDate($column, '<=', $to)->count();

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'rooms_available' => $roomsToSell,
            'rooms_occupied' => $occupied,
            'occupancy_percent' => $roomsToSell ? round($occupied / $roomsToSell * 100, 1) : 0.0,
            'room_revenue' => Money::format($roomRevenue),
            'adr' => Money::format($occupied ? intdiv($roomRevenue, $occupied) : 0),
            'revpar' => Money::format($roomsToSell ? intdiv($roomRevenue, $roomsToSell) : 0),
            'revenue_by_category' => $byCategory,
            'policy_fees' => Money::format($entries->where('entry_type', FolioEntryType::Fee)->sum(fn ($entry) => Money::cents($entry->amount))),
            'no_shows' => $count(ReservationStatus::NoShow, 'check_in'),
            'cancellations' => $count(ReservationStatus::Cancelled, 'cancelled_at'),
            'departures' => $count(ReservationStatus::CheckedOut, 'check_out'),
        ];
    }

    /** What guests who are still in house owe on their own window. */
    private function guestLedgerInCents(): int
    {
        return Reservation::query()->inHouse()->with(['folios.entries', 'folios.payments', 'folios.reservation'])->get()
            ->sum(function (Reservation $reservation) {
                $folio = $reservation->folios->firstWhere('window', FolioWindow::Guest);

                return $folio ? $this->calculator->balanceInCents($folio) : 0;
            });
    }
}
