<?php

namespace App\Services;

use App\Enums\ReservationStatus;
use App\Models\Guest;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Finds guest profiles that are probably the same person: the same full name, email or phone number.
 * The desk reviews each group and merges the ones that really are duplicates.
 */
class GuestDuplicates
{
    /**
     * @return list<array{key: string, reasons: list<string>, guests: list<array<string, mixed>>}>
     */
    public function groups(): array
    {
        $guests = Guest::query()
            ->withCount(['reservations as visits' => fn ($query) => $query->where('status', ReservationStatus::CheckedOut)])
            ->withMax('reservations as last_stay', 'check_out')
            ->orderBy('id')
            ->get();

        // Union-find over the three keys, so A~B by name and B~C by phone land in one group.
        $parent = $guests->pluck('id', 'id')->all();
        $find = function (int $id) use (&$parent, &$find): int {
            return $parent[$id] === $id ? $id : ($parent[$id] = $find($parent[$id]));
        };
        $reasons = [];
        foreach (['name' => fn (Guest $guest) => Str::of($guest->first_name.' '.$guest->last_name)->squish()->lower()->toString(),
            'email' => fn (Guest $guest) => $guest->email ? Str::lower(trim($guest->email)) : null,
            'phone' => fn (Guest $guest) => self::phoneKey($guest->phone)] as $reason => $key) {
            $guests->groupBy($key)->each(function (Collection $same, $value) use ($reason, &$parent, $find, &$reasons) {
                if ($value === '' || $same->count() < 2) {
                    return;
                }
                $root = $find($same->first()->id);
                foreach ($same->skip(1) as $guest) {
                    $parent[$find($guest->id)] = $root;
                }
                foreach ($same as $guest) {
                    $reasons[$guest->id][$reason] = true;
                }
            });
        }

        return $guests->groupBy(fn (Guest $guest) => $find($guest->id))
            ->filter(fn (Collection $group) => $group->count() > 1)
            ->map(fn (Collection $group, int $root) => [
                'key' => (string) $root,
                'reasons' => collect(['name' => 'Same name', 'email' => 'Same email', 'phone' => 'Same phone'])
                    ->filter(fn ($label, $reason) => $group->contains(fn (Guest $guest) => isset($reasons[$guest->id][$reason])))
                    ->values()->all(),
                'guests' => $group->map(fn (Guest $guest) => [
                    'id' => $guest->id,
                    'full_name' => $guest->full_name,
                    'email' => $guest->email,
                    'phone' => $guest->phone,
                    'nationality' => $guest->nationality,
                    'date_of_birth' => $guest->date_of_birth?->toDateString(),
                    'visits' => (int) $guest->visits,
                    'last_stay' => $guest->last_stay ? substr((string) $guest->last_stay, 0, 10) : null,
                    'restriction' => $guest->restriction,
                    'created_at' => $guest->created_at?->toDateString(),
                ])->values()->all(),
            ])
            ->values()->all();
    }

    /** The last ten digits, so +63 917 … and 0917 … match. Short numbers are ignored. */
    public static function phoneKey(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);

        return strlen($digits) >= 7 ? substr($digits, -10) : null;
    }
}
