<?php

use App\Enums\ChargePricingBasis;
use App\Enums\StaffRole;
use App\Models\ServiceChargeCode;

beforeEach(fn () => property());

test('front desk staff get only the active charges, with how each one is priced', function () {
    actingAsStaff(StaffRole::FrontOffice);
    ServiceChargeCode::query()->create(['name' => 'Extra bed', 'code' => 'XBED', 'department' => 'Front office', 'default_amount' => 25, 'pricing_basis' => ChargePricingBasis::PerRoomNight, 'is_active' => true]);
    ServiceChargeCode::query()->create(['name' => 'Old charge', 'code' => 'OLD', 'default_amount' => 10, 'is_active' => false]);

    $this->getJson('/api/service-charges')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Extra bed')
        ->assertJsonPath('data.0.basis', 'Per room / night');
});

test('housekeeping cannot read the charge list', function () {
    actingAsStaff(StaffRole::Housekeeping);

    $this->getJson('/api/service-charges')->assertForbidden();
});

test('the admin portal saves a charge with its pricing basis and rejects an unknown one', function () {
    actingAsStaff(StaffRole::Admin);

    $this->postJson('/api/admin/catalogs/serviceCharges', ['name' => 'Extra bed', 'code' => 'xbed', 'amount' => '25', 'basis' => 'Per room / night'])
        ->assertCreated()
        ->assertJsonPath('data.basis', 'Per room / night');

    $this->postJson('/api/admin/catalogs/serviceCharges', ['name' => 'Spa', 'code' => 'spa', 'basis' => 'Per hour'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('basis');
});
