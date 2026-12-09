<?php

namespace App\Services;

use App\Enums\ReservationStatus;
use App\Models\Guest;
use App\Models\Reservation;
use App\Support\Money;
use Illuminate\Support\Str;

/**
 * Guest profiles for the returning-guest check: who the guest is, how often they have stayed, what they prefer,
 * and anything the desk must know before giving them a room (notes, unpaid balances).
 */
class GuestProfiles
{
    public function __construct(private FolioCalculator $folios) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function lookup(?string $name, ?string $contact, ?int $guestId = null): array
    {
        $fullName = Str::of((string) $name)->squish()->lower()->toString();
        $guests = Guest::query()
            ->when($guestId, fn ($query) => $query->whereKey($guestId))
            ->when(! $guestId, fn ($query) => $query->whereRaw("lower(trim(first_name) || ' ' || trim(last_name)) = ?", [$fullName]))
            ->with(['preferences' => fn ($query) => $query->where('status', 'Active')->orderBy('category')])
            ->with(['reservations' => fn ($query) => $query->with(['reservationRooms.roomType', 'folios'])->orderByDesc('check_in')])
            ->orderBy('id')
            ->limit(20)
            ->get();

        $profiles = $guests->map(fn (Guest $guest) => $this->profile($guest, $contact))->all();
        // A guest whose phone or email matches comes first: that is almost certainly the person at the desk.
        usort($profiles, fn ($a, $b) => (int) $b['contact_match'] <=> (int) $a['contact_match']);

        return $profiles;
    }

    /**
     * @return array<string, mixed>
     */
    private function profile(Guest $guest, ?string $contact): array
    {
        $stays = $guest->reservations->map(function (Reservation $reservation) {
            $room = $reservation->reservationRooms->first();
            $balance = $reservation->folios->sum(fn ($folio) => $this->folios->balanceInCents($folio));

            return [
                'id' => $reservation->id,
                'confirmation_number' => $reservation->confirmation_number,
                'status' => $reservation->status->value,
                'check_in' => $reservation->check_in->toDateString(),
                'check_out' => $reservation->check_out->toDateString(),
                'nights' => count($reservation->stayNights()),
                'room_type' => $room?->roomType?->name,
                'nightly_rate' => $room?->nightly_rate !== null ? (string) $room->nightly_rate : null,
                'balance' => Money::format($balance),
                'balance_cents' => $balance,
            ];
        });
        $completed = $stays->where('status', ReservationStatus::CheckedOut->value);
        $unpaidCents = $completed->sum('balance_cents');

        return [
            'id' => $guest->id,
            'first_name' => $guest->first_name,
            'last_name' => $guest->last_name,
            'full_name' => $guest->full_name,
            'email' => $guest->email,
            'phone' => $guest->phone,
            'nationality' => $guest->nationality,
            'date_of_birth' => $guest->date_of_birth?->toDateString(),
            'notes' => $guest->notes,
            'vip_level' => $guest->vip_level,
            'restriction' => $guest->restriction ? ['kind' => $guest->restriction, 'reason' => $guest->restriction_reason] : null,
            'contact_match' => $this->contactMatches($guest, $contact),
            'preferences' => $guest->preferences->map(fn ($preference) => [
                'category' => $preference->category, 'preference' => $preference->preference, 'scope' => $preference->scope,
            ])->values()->all(),
            'visits' => $completed->count(),
            'unpaid_balance' => Money::format($unpaidCents),
            'stays' => $stays->map(fn ($stay) => collect($stay)->except('balance_cents')->all())->values()->all(),
        ];
    }

    /** True when the phone (digits only) or the email matches what the guest gave at the desk. */
    private function contactMatches(Guest $guest, ?string $contact): bool
    {
        $contact = trim((string) $contact);
        if ($contact === '') {
            return false;
        }
        if (str_contains($contact, '@')) {
            return $guest->email !== null && Str::lower($guest->email) === Str::lower($contact);
        }
        $digits = preg_replace('/\D+/', '', $contact);
        $phone = preg_replace('/\D+/', '', (string) $guest->phone);

        // Ignore a leading country code or trunk zero: compare the last 10 digits.
        return strlen($digits) >= 7 && $phone !== '' && substr($phone, -10) === substr($digits, -10);
    }
}
