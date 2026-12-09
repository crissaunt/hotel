<?php

namespace Database\Seeders;

use App\Enums\BillingType;
use App\Enums\ChargeCategory;
use App\Enums\ChargePricingBasis;
use App\Enums\FolioEntryStatus;
use App\Enums\FolioEntryType;
use App\Enums\FolioWindow;
use App\Enums\HousekeepingStatus;
use App\Enums\Occupancy;
use App\Enums\PaymentGuarantee;
use App\Enums\ReservationStatus;
use App\Models\Company;
use App\Models\Guest;
use App\Models\PropertySetting;
use App\Models\Reservation;
use App\Models\ReservationRoom;
use App\Models\Room;
use App\Models\RoomBlock;
use App\Models\RoomType;
use App\Models\ServiceChargeCode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Demo data for the front office training portal. Every record is keyed, so running it again updates
 * rather than duplicates. The data is set so Post & Close Day passes the checklist on the business date:
 * no arrival or departure is due today and unhandled, no till is open, and room occupancy matches the desk.
 */
class FrontOfficeDemoSeeder extends Seeder
{
    public function run(): void
    {
        $business = CarbonImmutable::parse(PropertySetting::current()->business_date)->startOfDay();

        $types = [
            'STD' => RoomType::query()->updateOrCreate(['code' => 'STD'], ['name' => 'Standard', 'max_occupancy' => 2, 'bed_setup' => 'Queen', 'is_active' => true]),
            'DLX' => RoomType::query()->updateOrCreate(['code' => 'DLX'], ['name' => 'Deluxe', 'max_occupancy' => 2, 'bed_setup' => 'King', 'is_active' => true]),
            'FAM' => RoomType::query()->updateOrCreate(['code' => 'FAM'], ['name' => 'Family', 'max_occupancy' => 4, 'bed_setup' => 'Two queens', 'is_active' => true]),
        ];

        $rooms = [];
        foreach ([
            ['101', 'STD', 1, 'Main Wing'],
            ['102', 'STD', 1, 'Main Wing'],
            ['103', 'STD', 1, 'Main Wing'],
            ['104', 'STD', 1, 'Main Wing'],
            ['201', 'DLX', 2, 'Main Wing'],
            ['202', 'DLX', 2, 'Main Wing'],
            ['401', 'FAM', 4, 'Garden Wing'],
        ] as [$number, $code, $floor, $building]) {
            $rooms[$number] = Room::query()->updateOrCreate(['number' => $number], [
                'room_type_id' => $types[$code]->id,
                'floor' => $floor,
                'building' => $building,
                'operational_status' => 'Ready',
                'housekeeping_status' => HousekeepingStatus::Clean,
                'housekeeping_occupancy' => Occupancy::Vacant,
                'is_out_of_service' => false,
            ]);
        }

        RoomBlock::query()->firstOrCreate(
            ['room_id' => $rooms['104']->id, 'reason' => 'Bathroom leak'],
            ['kind' => 'Out of service', 'starts_on' => $business, 'ends_on' => $business->addDays(7)],
        );

        // Ben's room was vacated yesterday and is waiting for housekeeping.
        $rooms['103']->update(['housekeeping_status' => HousekeepingStatus::Dirty]);

        $guests = [
            'maria' => Guest::query()->updateOrCreate(['email' => 'maria.santos@example.test'], ['first_name' => 'Maria', 'last_name' => 'Santos', 'phone' => '09170000001', 'nationality' => 'Filipino']),
            'kenji' => Guest::query()->updateOrCreate(['email' => 'kenji.sato@example.test'], ['first_name' => 'Kenji', 'last_name' => 'Sato', 'phone' => '09170000002', 'nationality' => 'Japanese']),
            'anna' => Guest::query()->updateOrCreate(['email' => 'anna.lee@example.test'], ['first_name' => 'Anna', 'last_name' => 'Lee', 'phone' => '09170000003', 'nationality' => 'American']),
            'kwame' => Guest::query()->updateOrCreate(['email' => 'kwame.mensah@example.test'], ['first_name' => 'Kwame', 'last_name' => 'Mensah', 'phone' => '09170000004', 'nationality' => 'Ghanaian']),
            'ben' => Guest::query()->updateOrCreate(['email' => 'ben.cruz@example.test'], ['first_name' => 'Ben', 'last_name' => 'Cruz', 'phone' => '09170000005', 'nationality' => null]),
        ];

        $acme = Company::query()->updateOrCreate(['name' => 'Acme Skills Corp'], [
            'registration_number' => 'REG-ACME-01', 'email' => 'billing@acme.example.test', 'billing_address' => 'Makati City',
            'billing_contact' => 'Accounts Payable', 'is_active' => true,
        ]);
        Company::query()->updateOrCreate(['name' => 'Northwind Travel'], [
            'registration_number' => 'REG-NW-01', 'email' => 'bookings@northwind.example.test', 'billing_address' => 'Pasay City',
            'billing_contact' => 'Reservations', 'is_active' => true,
        ]);

        // Service catalogue: the default prices the Charges page offers when posting a service.
        foreach ([
            ['DINNER', 'Dinner', 'Restaurant', '850.00', ChargePricingBasis::OneTime],
            ['BREAKFAST', 'Breakfast', 'Restaurant', '450.00', ChargePricingBasis::PerPersonNight],
            ['LAUNDRY', 'Laundry', 'Laundry', '300.00', ChargePricingBasis::OneTime],
            ['MINIBAR', 'Minibar', 'Minibar', '350.00', ChargePricingBasis::OneTime],
            ['EXTRABED', 'Extra bed', 'Rooms', '1200.00', ChargePricingBasis::PerRoomNight],
            ['LATECHECKOUT', 'Late checkout', 'Front office', '1000.00', ChargePricingBasis::OneTime],
        ] as [$code, $name, $department, $amount, $basis]) {
            ServiceChargeCode::query()->updateOrCreate(['code' => $code], [
                'name' => $name, 'department' => $department, 'default_amount' => $amount, 'pricing_basis' => $basis, 'currency' => 'PHP', 'is_active' => true,
            ]);
        }

        // In house: stays that checked in before today and continue tomorrow.
        $maria = $this->reserve('DEMO-001', $guests['maria'], ReservationStatus::InHouse, $business->subDays(1), $business->addDays(2), '2000.00');
        $this->assignRoom($maria, $rooms['101'], $types['STD'], '2000.00');
        $this->addCharge($maria, 'Minibar', ChargeCategory::Other, '350.00', $business);

        $acmeStay = $this->reserve('DEMO-002', $guests['anna'], ReservationStatus::InHouse, $business->subDays(2), $business->addDay(), '2500.00', $acme);
        $this->assignRoom($acmeStay, $rooms['201'], $types['DLX'], '2500.00');
        // Company pays the room; the guest pays for food, laundry and other services.
        $acmeStay->update(['routing' => ['Room' => 'B', 'Food & beverage' => 'A', 'Laundry' => 'A', 'Parking' => 'A', 'Other' => 'A']]);

        // In house: arrived today, continuing for three nights.
        $anna = $this->reserve('DEMO-003', $guests['anna'], ReservationStatus::InHouse, $business, $business->addDays(3), '2000.00');
        $this->assignRoom($anna, $rooms['102'], $types['STD'], '2000.00');

        $kwame = $this->reserve('DEMO-004', $guests['kwame'], ReservationStatus::InHouse, $business, $business->addDays(2), '4500.00');
        $this->assignRoom($kwame, $rooms['401'], $types['FAM'], '4500.00');

        // Arrivals tomorrow: no room until check-in, which is how the desk assigns rooms.
        $kenji = $this->reserve('DEMO-005', $guests['kenji'], ReservationStatus::Confirmed, $business->addDay(), $business->addDays(3), '2000.00');
        $this->assignRoom($kenji, null, $types['STD'], '2000.00');

        // A VIP arriving tomorrow: the desk gives VIPs a room by hand.
        $vip = $this->reserve('DEMO-010', $guests['ben'], ReservationStatus::Confirmed, $business->addDay(), $business->addDays(2), '3000.00');
        $vip->update(['is_vip' => true]);
        $this->assignRoom($vip, null, $types['DLX'], '3000.00');

        $pending = $this->reserve('DEMO-006', $guests['maria'], ReservationStatus::Pending, $business->addDay(), $business->addDays(2), '2500.00', $acme);
        $this->assignRoom($pending, null, $types['DLX'], '2500.00');

        // Already departed: shows on the reports and in guest history.
        $departed = $this->reserve('DEMO-007', $guests['ben'], ReservationStatus::CheckedOut, $business->subDays(3), $business->subDay(), '2000.00');
        $this->assignRoom($departed, $rooms['103'], $types['STD'], '2000.00');

        // Cancelled and no-show: the no-show is recorded by the night audit for today.
        $this->reserve('DEMO-008', $guests['ben'], ReservationStatus::Cancelled, $business->addDays(4), $business->addDays(6), '2000.00');
        $noShow = $this->reserve('DEMO-009', $guests['kenji'], ReservationStatus::NoShow, $business, $business->addDays(1), '2000.00');
        $this->assignRoom($noShow, null, $types['STD'], '2000.00');

        // Room occupancy: a room is occupied only when an in-house stay is in it.
        $occupiedRoomIds = ReservationRoom::query()
            ->whereHas('reservation', fn ($query) => $query->where('status', ReservationStatus::InHouse))
            ->pluck('room_id')
            ->all();
        foreach ($rooms as $room) {
            $room->update(['housekeeping_occupancy' => in_array($room->id, $occupiedRoomIds, true) ? Occupancy::Occupied : Occupancy::Vacant]);
        }
        $this->postClosedNights($business);
    }

    private function reserve(string $confirmation, Guest $guest, ReservationStatus $status, CarbonImmutable $checkIn, CarbonImmutable $checkOut, string $rate, ?Company $company = null): Reservation
    {
        return Reservation::query()->updateOrCreate(['confirmation_number' => $confirmation], [
            'lead_guest_id' => $guest->id,
            'billing_type' => $company ? BillingType::Company : BillingType::Guest,
            'company_id' => $company?->id,
            'payment_guarantee' => $company ? PaymentGuarantee::CompanyAccount : null,
            'balance_on_account_approved' => $company !== null,
            'status' => $status,
            'check_in' => $checkIn,
            'check_out' => $checkOut,
            'nightly_rate' => $rate,
            'currency' => 'PHP',
            'adults' => 1,
        ]);
    }

    private function assignRoom(Reservation $reservation, ?Room $room, RoomType $type, string $rate): void
    {
        ReservationRoom::query()->updateOrCreate(['reservation_id' => $reservation->id], [
            'room_id' => $room?->id,
            'room_type_id' => $type->id,
            'status' => $reservation->status->value,
            'nightly_rate' => $rate,
        ]);
    }

    /** Room nights before the business date are already closed: post them the way night audit does (same reference, so the audit never posts them twice). */
    private function postClosedNights(CarbonImmutable $business): void
    {
        $stays = Reservation::query()->inHouse()->with('reservationRooms')->get();
        foreach ($stays as $stay) {
            $window = $stay->windowFor(ChargeCategory::Room);
            foreach ($stay->reservationRooms as $reservationRoom) {
                $night = CarbonImmutable::make($stay->check_in)->startOfDay();
                $end = CarbonImmutable::make($stay->check_out)->startOfDay();
                for (; $night->lt($business) && $night->lt($end); $night = $night->addDay()) {
                    $reference = "NA-{$night->toDateString()}-{$reservationRoom->id}";
                    $stay->folioFor($window)->entries()->firstOrCreate(
                        ['reference' => $reference],
                        [
                            'entry_type' => FolioEntryType::Room,
                            'status' => FolioEntryStatus::Posted,
                            'description' => 'Room charge · night of '.$night->format('d M Y'),
                            'category' => ChargeCategory::Room,
                            'amount' => $reservationRoom->nightly_rate,
                            'currency' => 'PHP',
                            'entry_date' => $night,
                            'posted_at' => now(),
                        ],
                    );
                }
            }
        }
    }

    private function addCharge(Reservation $reservation, string $description, ChargeCategory $category, string $amount, CarbonImmutable $date): void
    {
        $reservation->folioFor(FolioWindow::Guest)->entries()->firstOrCreate(
            ['description' => $description],
            [
                'entry_type' => FolioEntryType::Charge,
                'status' => FolioEntryStatus::Posted,
                'category' => $category,
                'amount' => $amount,
                'currency' => 'PHP',
                'entry_date' => $date,
                'posted_at' => now(),
            ],
        );
    }
}
