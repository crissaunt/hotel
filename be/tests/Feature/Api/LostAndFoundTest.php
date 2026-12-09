<?php

use App\Enums\StaffRole;
use App\Models\LostAndFoundItem;
use App\Services\BusinessDate;

beforeEach(fn () => property());

/** A found item as the desk logs it, dated on the business date. */
function foundBody(array $overrides = []): array
{
    return $overrides + [
        'location' => 'Lobby sofa',
        'storage_location' => 'Lost property cabinet A',
        'category' => 'Electronics',
        'quantity' => 1,
        'description' => 'Black phone charger',
        'found_on' => app(BusinessDate::class)->today()->toDateString(),
        'found_by_name' => 'Juan Dela Cruz',
    ];
}

test('the desk logs a found item with its storage place', function () {
    actingAsStaff(StaffRole::FrontOffice);

    $this->postJson('/api/lost-and-found', foundBody())
        ->assertCreated()
        ->assertJsonPath('data.item_number', 'LF-000001')
        ->assertJsonPath('data.status', 'Stored')
        ->assertJsonPath('data.storage_location', 'Lost property cabinet A');
});

test('a found date after the business date is refused', function () {
    actingAsStaff(StaffRole::FrontOffice);

    $tomorrow = app(BusinessDate::class)->today()->addDay()->toDateString();

    $this->postJson('/api/lost-and-found', foundBody(['found_on' => $tomorrow]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['found_on']);
});

test('a guest claims a stored item and it closes', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $id = $this->postJson('/api/lost-and-found', foundBody())->json('data.id');

    $this->postJson("/api/lost-and-found/{$id}/claim", ['claimed_by' => 'Anna Lee', 'claim_note' => 'Showed passport'])
        ->assertOk()
        ->assertJsonPath('data.status', 'Claimed')
        ->assertJsonPath('data.claimed_by', 'Anna Lee');

    expect(LostAndFoundItem::find($id)->closed_at)->not->toBeNull();
});

test('a claimed item cannot be claimed or disposed again', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $id = $this->postJson('/api/lost-and-found', foundBody())->json('data.id');
    $this->postJson("/api/lost-and-found/{$id}/claim", ['claimed_by' => 'Anna Lee'])->assertOk();

    $this->postJson("/api/lost-and-found/{$id}/claim", ['claimed_by' => 'Ben Cruz'])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Item LF-000001 is already claimed.');

    $this->postJson("/api/lost-and-found/{$id}/dispose", ['claim_note' => 'Too old'])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Item LF-000001 is already claimed.');
});

test('disposal needs a reason', function () {
    actingAsStaff(StaffRole::Housekeeping);
    $id = $this->postJson('/api/lost-and-found', foundBody())->json('data.id');

    $this->postJson("/api/lost-and-found/{$id}/dispose", [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['claim_note']);

    $this->postJson("/api/lost-and-found/{$id}/dispose", ['claim_note' => 'Unclaimed after 90 days'])
        ->assertOk()
        ->assertJsonPath('data.status', 'Disposed');
});

test('search finds an item by its room number', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $room = cleanRoom('201');
    $inRoom = $this->postJson('/api/lost-and-found', foundBody(['room_id' => $room->id]))->json('data.id');
    $this->postJson('/api/lost-and-found', foundBody(['location' => 'Lobby', 'description' => 'Umbrella']));

    $this->getJson('/api/lost-and-found?search=201')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $inRoom);
});

test('events staff cannot open lost and found', function () {
    actingAsStaff(StaffRole::Events);

    $this->getJson('/api/lost-and-found')->assertForbidden();
});
