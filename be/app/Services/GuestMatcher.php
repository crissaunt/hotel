<?php

namespace App\Services;

use App\Models\Guest;

/**
 * Finds the guest record a booking or client form refers to, so a returning guest is reused instead of duplicated.
 *
 * A record matches only when the first and last name agree AND the email or phone agrees. A name alone never
 * matches (two guests can share a name), and an email or phone alone never matches (a family can share one).
 * On a match, only blank fields are filled in; existing contact details are never overwritten.
 */
class GuestMatcher
{
    /**
     * @param  array<string, mixed>  $data  first_name, last_name and optionally email, phone, nationality, date_of_birth, notes
     */
    public function findOrCreate(array $data): Guest
    {
        $firstName = trim((string) ($data['first_name'] ?? ''));
        $lastName = trim((string) ($data['last_name'] ?? ''));
        $email = $this->clean($data['email'] ?? null);
        $phone = $this->clean($data['phone'] ?? null);

        $guest = $this->match($firstName, $lastName, $email, $phone);

        if (! $guest) {
            return Guest::query()->create($data);
        }

        $fill = collect(['email' => $email, 'phone' => $phone, 'nationality' => $this->clean($data['nationality'] ?? null), 'address' => $this->clean($data['address'] ?? null), 'title' => $this->clean($data['title'] ?? null), 'landline' => $this->clean($data['landline'] ?? null), 'is_foreign' => (bool) ($data['is_foreign'] ?? false), 'country_of_origin' => $this->clean($data['country_of_origin'] ?? null), 'passport_number' => $this->clean($data['passport_number'] ?? null), 'passport_issued_at' => $data['passport_issued_at'] ?? null, 'next_destination' => $this->clean($data['next_destination'] ?? null), 'middle_name' => $this->clean($data['middle_name'] ?? null), 'date_of_birth' => $data['date_of_birth'] ?? null, 'notes' => $this->clean($data['notes'] ?? null)])
            ->filter(fn ($value, $field) => $value !== null && blank($guest->getAttribute($field)))
            ->all();

        if ($fill !== []) {
            $guest->update($fill);
        }

        return $guest;
    }

    private function match(string $firstName, string $lastName, ?string $email, ?string $phone): ?Guest
    {
        if ($firstName === '' || $lastName === '' || ($email === null && $phone === null)) {
            return null;
        }

        return Guest::query()
            ->whereRaw('lower(first_name) = ?', [mb_strtolower($firstName)])
            ->whereRaw('lower(last_name) = ?', [mb_strtolower($lastName)])
            ->where(function ($query) use ($email, $phone) {
                if ($email !== null) {
                    $query->orWhereRaw('lower(email) = ?', [mb_strtolower($email)]);
                }
                if ($phone !== null) {
                    $query->orWhere('phone', $phone);
                }
            })
            ->orderBy('id')
            ->first();
    }

    private function clean(mixed $value): ?string
    {
        $text = is_string($value) ? trim($value) : '';

        return $text === '' ? null : $text;
    }
}
