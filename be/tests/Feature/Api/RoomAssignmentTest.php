<?php

use App\Enums\AssignmentMethod;
use App\Enums\HousekeepingStatus;
use App\Enums\StaffRole;
use App\Exceptions\FrontOfficeRuleException;
use App\Models\MaintenanceRequest;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomBlock;
use App\Models\RoomType;
use App\Services\RoomAvailability;
use Carbon\CarbonImmutable;
use Database\Seeders\FrontOfficeDemoSeeder;
use Illuminate\Support\Facades\DB;

test('a released or non-overlapping block does not count as active', function () {
    property();
    $room = cleanRoom('104');
    RoomBlock::query()->create(['room_id' => $room->id, 'kind' => 'Out of service', 'starts_on' => '2026-11-20', 'ends_on' => '2026-11-23', 'reason' => 'Leak']);
    RoomBlock::query()->create(['room_id' => $room->id, 'kind' => 'Out of order', 'starts_on' => '2026-11-23', 'ends_on' => '2026-11-30', 'reason' => 'AC', 'released_at' => now()]);
    $active = RoomBlock::query()->create(['room_id' => $room->id, 'kind' => 'Out of service', 'starts_on' => '2026-11-24', 'ends_on' => '2026-11-26', 'reason' => 'Paint']);

    expect(RoomBlock::query()->active(CarbonImmutable::parse('2026-11-23'), CarbonImmutable::parse('2026-11-25'))->pluck('id')->all())->toBe([$active->id]);
});

test('assign later is labelled for staff', function () {
    expect(AssignmentMethod::Unassigned->label())->toBe('Assign later')
        ->and(AssignmentMethod::Automatic->label())->toBe('Automatic');
});

test('free rooms skip a room blocked for any night of the stay', function () {
    property();
    $type = RoomType::factory()->create();
    cleanRoom('101', $type);
    $blocked = cleanRoom('102', $type);
    cleanRoom('103', $type);
    RoomBlock::query()->create(['room_id' => $blocked->id, 'kind' => 'Out of service', 'starts_on' => '2026-11-24', 'ends_on' => '2026-11-25', 'reason' => 'Paint']);

    $free = app(RoomAvailability::class)->freeRooms(CarbonImmutable::parse('2026-11-23'), CarbonImmutable::parse('2026-11-26'), $type);

    expect($free->pluck('number')->all())->toBe(['101', '103']);
});

test('claim names the block and its end date', function () {
    property();
    $room = cleanRoom('104');
    RoomBlock::query()->create(['room_id' => $room->id, 'kind' => 'Out of service', 'starts_on' => '2026-11-23', 'ends_on' => '2026-11-26', 'reason' => 'Leak']);

    expect(fn () => DB::transaction(fn () => app(RoomAvailability::class)->claim($room, CarbonImmutable::parse('2026-11-23'), CarbonImmutable::parse('2026-11-24'))))
        ->toThrow(FrontOfficeRuleException::class, 'Room 104 is out of service until 26 Nov 2026.');
});

test('claim refuses a party larger than the room sleeps', function () {
    property();
    $room = cleanRoom('101', RoomType::factory()->create(['max_occupancy' => 2]));

    expect(fn () => DB::transaction(fn () => app(RoomAvailability::class)->claim($room, CarbonImmutable::parse('2026-11-23'), CarbonImmutable::parse('2026-11-24'), null, 3)))
        ->toThrow(FrontOfficeRuleException::class, 'Room 101 sleeps 2. This booking has 3 guests.');
});

test("claim ignores the booking's own nights", function () {
    property();
    $room = cleanRoom('101');
    $booking = Reservation::factory()->forRoom($room)->create();

    $claimed = DB::transaction(fn () => app(RoomAvailability::class)->claim($room, $booking->check_in, $booking->check_out, $booking->id));

    expect($claimed->id)->toBe($room->id);
});

test('manual assign refuses a room too small for the party', function () {
    property();
    actingAsStaff(StaffRole::FrontOffice);
    $type = RoomType::factory()->create(['max_occupancy' => 2, 'name' => 'Standard']);
    $room = cleanRoom('101', $type);
    $reservation = Reservation::factory()->forRoomType($type)->create(['check_in' => '2026-11-24', 'check_out' => '2026-11-26', 'adults' => 3, 'children' => 0]);

    $this->postJson("/api/reservations/{$reservation->id}/assign-room", ['room_id' => $room->id])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Room 101 sleeps 2. This booking has 3 guests.');
});

test('manual assign refuses a room blocked for the stay', function () {
    property();
    actingAsStaff(StaffRole::FrontOffice);
    $type = RoomType::factory()->create();
    $room = cleanRoom('104', $type);
    RoomBlock::query()->create(['room_id' => $room->id, 'kind' => 'Out of service', 'starts_on' => '2026-11-23', 'ends_on' => '2026-11-26', 'reason' => 'Leak']);
    $reservation = Reservation::factory()->forRoomType($type)->create(['check_in' => '2026-11-24', 'check_out' => '2026-11-25', 'adults' => 1, 'children' => 0]);

    $this->postJson("/api/reservations/{$reservation->id}/assign-room", ['room_id' => $room->id])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Room 104 is out of service until 26 Nov 2026.');
});

test('extending into an out of service period is refused', function () {
    property();
    actingAsStaff(StaffRole::FrontOffice);
    $room = cleanRoom('101');
    $reservation = Reservation::factory()->inHouse()->forRoom($room)->create(['check_in' => '2026-11-23', 'check_out' => '2026-11-25']);
    RoomBlock::query()->create(['room_id' => $room->id, 'kind' => 'Out of service', 'starts_on' => '2026-11-25', 'ends_on' => '2026-11-27', 'reason' => 'Paint']);

    $this->postJson("/api/reservations/{$reservation->id}/extend", ['nights' => 1])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Room 101 is out of service until 27 Nov 2026.');
});

test('an in-house guest can extend despite an open maintenance job on their room', function () {
    property();
    actingAsStaff(StaffRole::FrontOffice);
    $room = cleanRoom('101');
    $reservation = Reservation::factory()->inHouse()->forRoom($room)->create(['check_in' => '2026-11-21', 'check_out' => '2026-11-23']);
    MaintenanceRequest::query()->create(['request_number' => 'MR-1', 'room_id' => $room->id, 'category' => 'Plumbing', 'description' => 'Dripping tap', 'reported_at' => now()]);

    $this->postJson("/api/reservations/{$reservation->id}/extend", ['nights' => 1])->assertOk();

    expect($reservation->fresh()->check_out->toDateString())->toBe('2026-11-24');
});

test('auto-assign prefers a ready room for a same-day arrival', function () {
    property();
    actingAsStaff(StaffRole::FrontOffice);
    $type = RoomType::factory()->create();
    $dirty = cleanRoom('101', $type);
    $dirty->update(['housekeeping_status' => HousekeepingStatus::Dirty]);
    $clean = cleanRoom('102', $type);
    $reservation = Reservation::factory()->forRoomType($type)->create(['check_in' => '2026-11-23', 'check_out' => '2026-11-25', 'adults' => 1, 'children' => 0]);

    $this->postJson("/api/reservations/{$reservation->id}/auto-assign-room")->assertOk();

    $reservationRoom = $reservation->reservationRooms()->first();
    expect($reservationRoom->room_id)->toBe($clean->id)
        ->and($reservationRoom->assignment_method)->toBe('Automatic');
});

test('auto-assign prefers the requested building then floor', function () {
    property();
    actingAsStaff(StaffRole::FrontOffice);
    $type = RoomType::factory()->create();
    $first = cleanRoom('101', $type);
    $first->update(['building' => 'Main', 'floor' => 1]);
    $wanted = cleanRoom('201', $type);
    $wanted->update(['building' => 'Main', 'floor' => 2]);
    $garden = cleanRoom('301', $type);
    $garden->update(['building' => 'Garden', 'floor' => 3]);
    $reservation = Reservation::factory()->forRoomType($type)->create([
        'check_in' => '2026-11-30', 'check_out' => '2026-12-02', 'adults' => 1, 'children' => 0,
        'preferred_building' => 'Main', 'preferred_floor' => 2,
    ]);

    $this->postJson("/api/reservations/{$reservation->id}/auto-assign-room")->assertOk();

    expect($reservation->reservationRooms()->first()->room_id)->toBe($wanted->id);
});

test('auto-assign moves a booking off its blocked room', function () {
    property();
    actingAsStaff(StaffRole::FrontOffice);
    $type = RoomType::factory()->create();
    $blocked = cleanRoom('104', $type);
    $free = cleanRoom('105', $type);
    $reservation = Reservation::factory()->forRoom($blocked)->create([
        'check_in' => '2026-11-24', 'check_out' => '2026-11-26', 'adults' => 1, 'children' => 0, 'pre_arrival_room_blocked' => true,
    ]);
    RoomBlock::query()->create(['room_id' => $blocked->id, 'kind' => 'Out of service', 'starts_on' => '2026-11-23', 'ends_on' => '2026-11-30', 'reason' => 'Leak']);

    $this->postJson("/api/reservations/{$reservation->id}/auto-assign-room")->assertOk();

    expect($reservation->reservationRooms()->first()->room_id)->toBe($free->id)
        ->and($reservation->fresh()->pre_arrival_room_blocked)->toBeFalse();
});

test('auto-assign refuses when the room type is too small', function () {
    property();
    actingAsStaff(StaffRole::FrontOffice);
    $type = RoomType::factory()->create(['max_occupancy' => 2, 'name' => 'Standard']);
    cleanRoom('101', $type);
    $reservation = Reservation::factory()->forRoomType($type)->create(['check_in' => '2026-11-24', 'check_out' => '2026-11-26', 'adults' => 2, 'children' => 1]);

    $this->postJson("/api/reservations/{$reservation->id}/auto-assign-room")
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Standard rooms sleep 2. This booking has 3 guests. Choose a larger room type.');
});

test('auto-assign says when no room is free', function () {
    property();
    actingAsStaff(StaffRole::FrontOffice);
    $type = RoomType::factory()->create(['name' => 'Standard']);
    $room = cleanRoom('101', $type);
    Reservation::factory()->forRoom($room)->create(['check_in' => '2026-11-24', 'check_out' => '2026-11-26', 'adults' => 1, 'children' => 0]);
    $reservation = Reservation::factory()->forRoomType($type)->create(['check_in' => '2026-11-24', 'check_out' => '2026-11-26', 'adults' => 1, 'children' => 0]);

    $this->postJson("/api/reservations/{$reservation->id}/auto-assign-room")
        ->assertUnprocessable()
        ->assertJsonPath('message', 'No Standard room is free for every night of this stay. Assign one manually or offer another room type.');
});

test('a walk-in cannot be left for later', function () {
    property();
    actingAsStaff(StaffRole::FrontOffice);
    $room = cleanRoom();

    $this->postJson('/api/reservations', [
        'guest' => ['first_name' => 'Ben', 'last_name' => 'Reyes', 'phone' => '0917 000 0000', 'nationality' => 'Filipino'],
        'room_type_id' => $room->room_type_id,
        'check_in' => '2026-11-23',
        'check_out' => '2026-11-24',
        'booking_source' => 'Walk-in',
        'assignment_method' => 'Later',
        'nightly_rate' => 2500,
    ])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'A walk-in needs a room now. Choose Automatic or Manual.');
});

test('a same-day booking can be assigned automatically at creation', function () {
    property();
    actingAsStaff(StaffRole::FrontOffice);
    $room = cleanRoom('101');

    $this->postJson('/api/reservations', [
        'guest' => ['first_name' => 'Ana', 'last_name' => 'Cruz', 'phone' => '0917 000 0000', 'nationality' => 'Filipino'],
        'room_type_id' => $room->room_type_id,
        'check_in' => '2026-11-23',
        'check_out' => '2026-11-24',
        'assignment_method' => 'Automatic',
        'nightly_rate' => 2500,
    ])
        ->assertCreated()
        ->assertJsonPath('data.room.number', '101')
        ->assertJsonPath('data.room.assignment_method.value', 'Automatic');
});

test('an advance booking is recommended assign later and a VIP manual', function () {
    property();
    actingAsStaff(StaffRole::FrontOffice);
    $type = RoomType::factory()->create();
    $advance = Reservation::factory()->forRoomType($type)->create(['check_in' => '2026-11-30', 'check_out' => '2026-12-02', 'is_vip' => false]);
    $vip = Reservation::factory()->forRoomType($type)->create(['check_in' => '2026-11-30', 'check_out' => '2026-12-02', 'is_vip' => true]);

    $this->getJson("/api/reservations/{$advance->id}")
        ->assertOk()
        ->assertJsonPath('data.assignment.recommended.label', 'Assign later')
        ->assertJsonPath('data.assignment.kind', 'Advance reservation');
    $this->getJson("/api/reservations/{$vip->id}")
        ->assertOk()
        ->assertJsonPath('data.assignment.recommended.value', 'Manual');
});

test('assign later clears the room and the blocked tick', function () {
    property();
    actingAsStaff(StaffRole::FrontOffice);
    $room = cleanRoom('101');
    $reservation = Reservation::factory()->forRoom($room)->create([
        'check_in' => '2026-11-24', 'check_out' => '2026-11-26', 'pre_arrival_room_blocked' => true,
    ]);

    $this->deleteJson("/api/reservations/{$reservation->id}/assign-room")
        ->assertOk()
        ->assertJsonPath('data.room.number', null)
        ->assertJsonPath('data.pre_arrival.room_blocked', false);
});

test('an in-house guest cannot go back to assign later', function () {
    property();
    actingAsStaff(StaffRole::FrontOffice);
    $room = cleanRoom('101');
    $reservation = Reservation::factory()->forRoom($room)->create([
        'status' => 'In house', 'check_in' => '2026-11-22', 'check_out' => '2026-11-26',
    ]);

    $this->deleteJson("/api/reservations/{$reservation->id}/assign-room")
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Only a booking that has not arrived can go back to Assign later.');
});

test('the demo seed has buildings, a room 104 block and a VIP arrival', function () {
    $this->seed();
    $this->seed(FrontOfficeDemoSeeder::class);

    expect(Room::query()->where('floor', 1)->first()->building)->toBe('Main Wing')
        ->and(Room::query()->where('floor', 4)->first()->building)->toBe('Garden Wing');

    $room104 = Room::query()->where('number', '104')->firstOrFail();
    expect(RoomBlock::query()->where('room_id', $room104->id)->where('reason', 'Bathroom leak')->exists())->toBeTrue()
        ->and(Reservation::query()->where('is_vip', true)->count())->toBe(1);
});
