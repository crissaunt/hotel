<?php

namespace App\Actions\FrontDesk;

use App\Enums\BillingType;
use App\Enums\FolioWindow;
use App\Enums\Occupancy;
use App\Enums\PaymentGuarantee;
use App\Enums\ReservationStatus;
use App\Exceptions\FrontOfficeRuleException;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use App\Services\BusinessDate;
use App\Services\RoomAvailability;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class CheckInGuest
{
    public function __construct(private RoomAvailability $availability, private BusinessDate $businessDate) {}

    /**
     * Registers the guest in their room. Every check a desk clerk would make is enforced here:
     * arrival date reached, a vacant clean room, ID verified, a payment guarantee, and the key issued.
     *
     * @param  array{identity_type: string, identity_reference?: string|null, identity_verified: bool, key_issued: bool, payment_guarantee: string, guarantee_reference?: string|null, notes?: string|null}  $data
     */
    public function handle(Reservation $reservation, array $data, User $user): Reservation
    {
        if (! $reservation->status->isArrivalPending()) {
            throw new FrontOfficeRuleException("This booking is {$reservation->status->value} and cannot be checked in.");
        }
        if ($reservation->check_in->isAfter($this->businessDate->today())) {
            throw new FrontOfficeRuleException('The guest is arriving early: the booking starts after today’s business date. Change the dates first.');
        }
        if (! $data['identity_verified']) {
            throw new FrontOfficeRuleException('Verify the guest’s ID before check-in.');
        }
        if (! $data['key_issued']) {
            throw new FrontOfficeRuleException('Issue the room key before completing check-in.');
        }
        $guarantee = PaymentGuarantee::from($data['payment_guarantee']);
        if ($guarantee === PaymentGuarantee::CompanyAccount && ! $reservation->hasCompanyWindow()) {
            throw new FrontOfficeRuleException('Only a company-billed stay can be guaranteed by a company account.');
        }
        if (($reservation->payment_option ?? 'Pay at Hotel') === 'Company Billing' && $reservation->billing_type !== BillingType::Company) {
            throw new FrontOfficeRuleException('This rate requires an authorized company account before check-in.');
        }
        if ($guarantee === PaymentGuarantee::CardPreAuthorized && empty($data['guarantee_reference'])) {
            throw new FrontOfficeRuleException('Enter the card pre-authorisation reference.');
        }

        return DB::transaction(function () use ($reservation, $data, $user, $guarantee) {
            $terms = $reservation->payment_option ?? 'Pay at Hotel';
            $paymentDueAtCheckIn = ! in_array($terms, ['Pay at Check-out', 'Company Billing', 'No Payment Required'], true);
            if ($paymentDueAtCheckIn && (float) $reservation->estimated_total > 0) {
                // SQL returns a decimal sum, so compare via the shared cent-safe money helper.
                $paidCents = Money::cents((string) ($reservation->folios()
                    ->where('window', FolioWindow::Guest)
                    ->withSum(['payments as posted_payment_total' => fn ($query) => $query->where('status', 'Posted')], 'amount')
                    ->value('posted_payment_total') ?? '0'));
                $requiredCents = Money::cents((string) $reservation->estimated_total);
                if ($paidCents < $requiredCents) {
                    throw new FrontOfficeRuleException('Collect the remaining '.Money::format($requiredCents - $paidCents).' before check-in.');
                }
            }
            $reservationRoom = $reservation->reservationRooms()->firstOrFail();
            $room = $reservationRoom->room_id ? Room::query()->lockForUpdate()->find($reservationRoom->room_id) : null;
            if (! $room) {
                throw new FrontOfficeRuleException('Assign a room before check-in.');
            }
            if (! $this->availability->canReceiveGuest($room, $reservation)) {
                $status = $this->availability->statusCode($room)->label();
                throw new FrontOfficeRuleException("Room {$room->number} is {$status}. Only a vacant clean room can be given to an arriving guest.");
            }

            $reservation->update([
                'status' => ReservationStatus::InHouse,
                'payment_guarantee' => $guarantee,
                'guarantee_reference' => $data['guarantee_reference'] ?? $reservation->guarantee_reference,
            ]);
            $reservationRoom->update(['status' => 'In house']);
            $room->update(['housekeeping_occupancy' => Occupancy::Occupied]);
            $reservation->checkInRecord()->create([
                'guest_id' => $reservation->lead_guest_id,
                'room_id' => $room->id,
                'processed_by' => $user->id,
                'identity_type' => $data['identity_type'],
                'identity_reference' => $data['identity_reference'] ?? null,
                'identity_verified' => true,
                'key_issued' => true,
                'checked_in_at' => now(),
                'notes' => $data['notes'] ?? null,
            ]);

            $reservation->folioFor(FolioWindow::Guest);
            if ($reservation->hasCompanyWindow()) {
                $reservation->folioFor(FolioWindow::Company);
            }

            return $reservation->fresh(['leadGuest', 'reservationRooms.room', 'checkInRecord', 'folios']);
        });
    }
}
