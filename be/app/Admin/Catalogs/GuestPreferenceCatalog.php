<?php

namespace App\Admin\Catalogs;

use App\Models\Guest;
use App\Models\GuestPreference;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** @extends Catalog<GuestPreference> */
class GuestPreferenceCatalog extends Catalog
{
    protected function model(): string
    {
        return GuestPreference::class;
    }

    public function query(): Builder
    {
        return GuestPreference::query()->with('guest')->latest('id');
    }

    public function present(Model $record): array
    {
        return [
            'id' => $record->id,
            'guest' => $record->guest?->full_name,
            'category' => $record->category,
            'preference' => $record->preference,
            'scope' => $record->scope,
            'status' => $record->status,
        ];
    }

    public function rules(?Model $record): array
    {
        return [
            // A preference belongs to a guest profile, so the guest must already be in the guest directory.
            'guest' => ['required', 'string', 'max:200', function (string $attribute, mixed $value, Closure $fail) {
                if (self::guestNamed((string) $value) === null) {
                    $fail("No guest named \"{$value}\" was found. Add the guest under Clients first, then record the preference.");
                }
            }],
            'category' => ['required', 'in:Room setup,Dietary,Accessibility,Communication'],
            'preference' => ['required', 'string', 'max:500'],
            'scope' => ['nullable', 'in:All stays,Next stay only'],
            'status' => ['nullable', 'in:Active,Archived'],
        ];
    }

    protected function attributes(array $data, ?Model $record): array
    {
        return [
            'guest_id' => self::guestNamed($data['guest'])?->id,
            'category' => $data['category'],
            'preference' => $data['preference'],
            'scope' => $data['scope'] ?? 'All stays',
            'status' => $data['status'] ?? 'Active',
        ];
    }

    /** Finds a guest by full name ("first … last"), ignoring letter case and extra spaces. */
    private static function guestNamed(string $name): ?Guest
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        if (count($parts) < 2) {
            return null;
        }
        $last = mb_strtolower((string) array_pop($parts));
        $first = mb_strtolower(implode(' ', $parts));

        return Guest::query()->whereRaw('lower(first_name) = ?', [$first])->whereRaw('lower(last_name) = ?', [$last])->first();
    }
}
