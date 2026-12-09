<?php

namespace Database\Factories;

use App\Enums\BillingType;
use App\Enums\PaymentGuarantee;
use App\Enums\ReservationStatus;
use App\Models\Company;
use App\Models\Guest;
use App\Models\PropertySetting;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Reservations are created with one reservation room. Use forRoom() to put the booking in a specific room.
 *
 * @extends Factory<Reservation>
 */
class ReservationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $checkIn = PropertySetting::query()->first()?->business_date ?? now()->toImmutable()->startOfDay();

        return [
            'confirmation_number' => fake()->unique()->bothify('RES-#####'),
            'lead_guest_id' => Guest::factory(),
            'billing_type' => BillingType::Guest,
            'status' => ReservationStatus::Confirmed,
            'check_in' => $checkIn,
            'check_out' => $checkIn->addDays(2),
            'arrival_time' => '14:00',
            'nightly_rate' => '242.00',
            'currency' => 'PHP',
        ];
    }

    public function inHouse(): static
    {
        return $this->state(['status' => ReservationStatus::InHouse, 'payment_guarantee' => PaymentGuarantee::CardPreAuthorized, 'guarantee_reference' => 'AUTH-1']);
    }

    public function guaranteedByCard(): static
    {
        return $this->state(['payment_guarantee' => PaymentGuarantee::CardPreAuthorized, 'guarantee_reference' => 'AUTH-1']);
    }

    /** Billed to a company: room to the company, everything else to the guest. */
    public function billedToCompany(?Company $company = null): static
    {
        return $this->state(fn () => [
            'billing_type' => BillingType::Company,
            'company_id' => $company?->id ?? Company::factory(),
            'payment_guarantee' => PaymentGuarantee::CompanyAccount,
            'routing' => ['Room' => 'B', 'Food & beverage' => 'A', 'Laundry' => 'A', 'Parking' => 'A', 'Other' => 'A'],
        ]);
    }

    public function forRoom(Room $room): static
    {
        return $this->afterCreating(fn (Reservation $reservation) => $reservation->reservationRooms()->create([
            'room_id' => $room->id,
            'room_type_id' => $room->room_type_id,
            'status' => $reservation->status->value,
            'nightly_rate' => $reservation->nightly_rate,
        ]));
    }

    /** A booking for a room type with no room assigned yet (Assign later). */
    public function forRoomType(RoomType $type): static
    {
        return $this->afterCreating(fn (Reservation $reservation) => $reservation->reservationRooms()->create([
            'room_id' => null,
            'room_type_id' => $type->id,
            'assignment_method' => 'Unassigned',
            'status' => $reservation->status->value,
            'nightly_rate' => $reservation->nightly_rate,
        ]));
    }
}
