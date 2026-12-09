<?php

use App\Enums\StaffRole;
use App\Models\Company;
use App\Models\Invoice;

beforeEach(fn () => property());

function companyInvoice(Company $company, string $issued, string $total): Invoice
{
    return Invoice::query()->create([
        'invoice_number' => 'INV-'.fake()->unique()->numerify('####'),
        'company_id' => $company->id,
        'status' => 'Open',
        'issue_date' => $issued,
        'due_date' => now()->parse($issued)->addDays(30),
        'bill_to_name' => $company->name,
        'total_amount' => $total,
    ]);
}

test('the city ledger ages what each company owes', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $company = Company::factory()->create(['name' => 'Tano Ridge Mining']);
    companyInvoice($company, '2026-10-14', '2635.38');
    companyInvoice($company, '2026-11-20', '500.00');

    $this->getJson('/api/city-ledger')
        ->assertOk()
        ->assertJsonPath('data.0.aging.0-30', '500.00')
        ->assertJsonPath('data.0.aging.31-60', '2635.38')
        ->assertJsonPath('data.0.overdue_invoices', 1)
        ->assertJsonPath('data.0.outstanding', '3135.38');
});

test('a company payment settles the oldest invoices first', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $company = Company::factory()->create();
    $old = companyInvoice($company, '2026-10-01', '1000.00');
    $new = companyInvoice($company, '2026-11-01', '1000.00');

    $this->postJson("/api/city-ledger/{$company->id}/payments", ['method' => 'Bank transfer', 'amount' => 1500])->assertCreated();

    expect($old->fresh()->status->value)->toBe('Paid')
        ->and($new->fresh()->amount_paid)->toBe('500.00')
        ->and($new->fresh()->status->value)->toBe('Open');
});

test('a company cannot pay more than it owes', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $company = Company::factory()->create();
    companyInvoice($company, '2026-11-01', '100.00');

    $this->postJson("/api/city-ledger/{$company->id}/payments", ['method' => 'Bank transfer', 'amount' => 150])->assertUnprocessable();
});
