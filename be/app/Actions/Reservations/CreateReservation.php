<?php

namespace App\Actions\Reservations;

use App\Enums\AssignmentMethod;
use App\Enums\BillingType;
use App\Enums\PaymentGuarantee;
use App\Enums\ReservationStatus;
use App\Exceptions\FrontOfficeRuleException;
use App\Models\Guest;
use App\Models\PropertySetting;
use App\Models\RatePlan;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Services\BusinessDate;
use App\Services\GuestMatcher;
use App\Services\RoomAvailability;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class CreateReservation
{
    public function __construct(private RoomAvailability $availability, private BusinessDate $businessDate, private AutoAssignRoom $autoAssign, private GuestMatcher $guests) {}

    /**
     * @param  array<string, mixed>  $data  validated StoreReservationRequest data
     */
    public function handle(array $data): Reservation
    {
        return DB::transaction(function () use ($data) {
            $checkIn = CarbonImmutable::parse($data['check_in']);
            $checkOut = CarbonImmutable::parse($data['check_out']);

            $method = match ($data['assignment_method'] ?? null) {
                'Automatic' => AssignmentMethod::Automatic,
                'Manual' => AssignmentMethod::Manual,
                'Later' => AssignmentMethod::Unassigned,
                default => isset($data['room_id']) ? AssignmentMethod::Manual : AssignmentMethod::Unassigned,
            };

            if ($method === AssignmentMethod::Manual && ! isset($data['room_id'])) {
                throw new FrontOfficeRuleException('Choose a room for manual assignment.');
            }
            if (($data['booking_source'] ?? null) === 'Walk-in' && $method === AssignmentMethod::Unassigned) {
                throw new FrontOfficeRuleException('A walk-in needs a room now. Choose Automatic or Manual.');
            }
            // A room is chosen at check-in, so only a stay that starts on the business date can name or auto-pick one.
            $choosesRoom = isset($data['room_id']) || in_array($method, [AssignmentMethod::Automatic, AssignmentMethod::Manual], true);
            if ($choosesRoom && ! $checkIn->isSameDay($this->businessDate->today())) {
                throw new FrontOfficeRuleException('Rooms are chosen at check-in. Book the stay without a room.');
            }
            $roomType = RoomType::query()->lockForUpdate()->findOrFail($data['room_type_id']);

            // A waitlisted request holds no room, so it does not need a free one.
            $waitlisted = ($data['status'] ?? null) === ReservationStatus::Waitlisted->value;
            if (! $waitlisted && $this->availability->unsoldCount($roomType, $checkIn, $checkOut) < 1) {
                throw new FrontOfficeRuleException("No {$roomType->name} rooms are left for those dates.");
            }

            $room = $method === AssignmentMethod::Manual ? Room::query()->findOrFail($data['room_id']) : null;
            if ($room && $room->room_type_id !== $roomType->id) {
                throw new FrontOfficeRuleException("Room {$room->number} is not a free {$roomType->name} room for those dates.");
            }
            if ($room) {
                $room = $this->availability->claim($room, $checkIn, $checkOut, null, ($data['adults'] ?? 1) + ($data['children'] ?? 0));
            }

            $ratePlan = RatePlan::query()->where('code', $data['rate_plan_code'] ?? RatePlan::BEST_AVAILABLE)->where('is_active', true)->first();
            if (isset($data['rate_plan_code']) && ! $ratePlan) {
                throw new FrontOfficeRuleException('That rate plan is not on sale.');
            }

            $guest = isset($data['guest_id'])
                ? Guest::query()->findOrFail($data['guest_id'])
                : $this->guests->findOrCreate($data['guest']);
            // A do-not-rent profile cannot be booked. The reason stays on the profile; the message never repeats it.
            if ($guest->isBlockedFromBooking()) {
                throw new FrontOfficeRuleException('This guest’s profile is restricted (do not rent). A supervisor must review the profile before a booking can be made.');
            }
            $billingType = BillingType::from($data['billing_type'] ?? BillingType::Guest->value);
            $nightlyRate = (string) ($data['nightly_rate'] ?? $this->quotedRate($roomType, $checkIn, $ratePlan));
            $roomSubtotalCents = Money::cents($nightlyRate) * $checkIn->diffInDays($checkOut);
            $vatRate = ($data['is_tax_exempt'] ?? false) ? 0 : (float) PropertySetting::current()->vat_rate;
            $estimatedRoomTotalCents = $roomSubtotalCents + (int) round($roomSubtotalCents * $vatRate);
            $estimatedRoomTotal = Money::format($estimatedRoomTotalCents);
            $paymentTerms = $ratePlan?->normalizedPaymentTerms() ?? 'Pay at Hotel';
            $depositRequiredCents = match ($paymentTerms) {
                'Full Prepayment' => $estimatedRoomTotalCents,
                '50% Deposit' => (int) round($estimatedRoomTotalCents / 2),
                '25% Deposit' => (int) round($estimatedRoomTotalCents / 4),
                'First Night Deposit' => min($estimatedRoomTotalCents, Money::cents($nightlyRate) + (int) round(Money::cents($nightlyRate) * $vatRate)),
                default => 0,
            };

            $status = ReservationStatus::from($data['status'] ?? ReservationStatus::Confirmed->value);
            $reservation = Reservation::query()->create([
                'confirmation_number' => $this->nextConfirmationNumber(),
                'lead_guest_id' => $guest->id,
                'company_id' => $data['company_id'] ?? null,
                'billing_type' => $billingType,
                'billing_name' => $data['billing_name'] ?? ($billingType === BillingType::Guest ? $guest->full_name : null),
                'status' => $status,
                'purpose' => $data['purpose'] ?? null,
                'booking_source' => $data['booking_source'] ?? 'Direct',
                'booking_date' => $this->businessDate->today(),
                'check_in' => $checkIn,
                'check_out' => $checkOut,
                'arrival_time' => $data['arrival_time'] ?? null,
                'adults' => $data['adults'] ?? 1,
                'children' => $data['children'] ?? 0,
                'nightly_rate' => $nightlyRate,
                'estimated_total' => $estimatedRoomTotal,
                'payment_option' => $paymentTerms,
                'deposit_required' => Money::format($depositRequiredCents),
                'payment_status' => ($roomSubtotalCents <= 0 && ($ratePlan?->normalizedPaymentTerms() ?? 'Pay at Hotel') === 'No Payment Required') ? 'Paid' : 'Unpaid',
                'rate_plan_name' => $ratePlan?->name,
                'meal_plan' => $ratePlan?->meal_plan?->value ?? 'RO',
                'included_meals' => $ratePlan?->meals() ?? [],
                'is_tax_exempt' => $data['is_tax_exempt'] ?? false,
                'tax_exemption_reference' => $data['tax_exemption_reference'] ?? null,
                'currency' => PropertySetting::current()->currency,
                'payment_guarantee' => $data['payment_guarantee'] ?? PaymentGuarantee::NotRequired->value,
                'guarantee_reference' => $data['guarantee_reference'] ?? null,
                'routing' => $data['routing'] ?? null,
                'internal_notes' => $data['internal_notes'] ?? null,
                'special_requests' => $data['special_requests'] ?? null,
                'is_vip' => $data['is_vip'] ?? false,
                'preferred_floor' => $data['preferred_floor'] ?? null,
                'preferred_building' => $data['preferred_building'] ?? null,
                'guest_type' => $data['guest_type'] ?? null,
                'booker_name' => $data['booker_name'] ?? Auth::user()?->name,
                'booker_phone' => $data['booker_phone'] ?? null,
                'flight_number' => $data['flight_number'] ?? null,
                'flight_origin' => $data['flight_origin'] ?? null,
                'transport_mode' => $data['transport_mode'] ?? null,
                'transport_details' => $data['transport_details'] ?? null,
                'upgraded_from_room_type_id' => $data['upgraded_from_room_type_id'] ?? null,
                'upgrade_charged' => isset($data['upgraded_from_room_type_id']) ? (bool) ($data['upgrade_charged'] ?? false) : null,
                'group_reference' => $data['group_reference'] ?? null,
                'guaranteed_by' => $data['guaranteed_by'] ?? null,
                'guarantee_account_number' => $data['guarantee_account_number'] ?? null,
                'discount_type' => $data['discount_type'] ?? null,
                'discount_value' => $data['discount_value'] ?? null,
                'discount_amount' => $data['discount_amount'] ?? 0,
                'discount_reason' => $data['discount_reason'] ?? null,
                // Online bookings have no signed-in staff member, so these stay empty for them.
                'entered_by' => Auth::id(),
                'approved_by' => $status === ReservationStatus::Confirmed ? Auth::id() : null,
                'approved_at' => $status === ReservationStatus::Confirmed && Auth::check() ? now() : null,
            ]);
            $reservation->guests()->attach($guest->id, ['is_primary' => true]);

            $reservationRoom = $reservation->reservationRooms()->create([
                'room_id' => $room?->id,
                'room_type_id' => $roomType->id,
                'assignment_method' => $room ? AssignmentMethod::Manual->value : AssignmentMethod::Unassigned->value,
                'nightly_rate' => $reservation->nightly_rate,
            ]);
            foreach ($data['nightly_rates'] ?? [] as $night) {
                $reservationRoom->nightlyRates()->create(['stay_date' => $night['date'], 'amount' => $night['amount']]);
            }

            if ($method === AssignmentMethod::Automatic) {
                $this->autoAssign->handle($reservation);
            }

            return $reservation->load(['leadGuest', 'company', 'reservationRooms.room', 'reservationRooms.nightlyRates']);
        });
    }

    /** The rate plan's price for the arrival night (best available when no plan is named); bookings without a quoted rate get this price. */
    private function quotedRate(RoomType $roomType, CarbonImmutable $date, ?RatePlan $ratePlan): string
    {
        $code = $ratePlan->code ?? RatePlan::BEST_AVAILABLE;

        return $roomType->rateFor($date, $code)
            ?? throw new FrontOfficeRuleException("No {$code} rate is set up for {$roomType->name}. Add one first.");
    }

    private function nextConfirmationNumber(): string
    {
        // Continue the hotel's own numbering (RES-0915, RES-0916, …), whatever the database ids are.
        $last = Reservation::withTrashed()->pluck('confirmation_number')
            ->map(fn (string $number) => (int) preg_replace('/\D/', '', $number))
            ->max() ?? 0;

        return 'RES-'.str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
    }
}
