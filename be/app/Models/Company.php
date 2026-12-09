<?php

namespace App\Models;

use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'account_type', 'registration_number', 'iata_number', 'commission_rate', 'email', 'phone', 'billing_address', 'billing_contact', 'is_active', 'notes'])]
class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use HasFactory;

    /** A company bills its staff's stays; a travel agency books for its clients and earns a commission. */
    public const ACCOUNT_TYPES = ['Company', 'Travel agency'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'commission_rate' => 'decimal:2'];
    }

    /**
     * @return HasMany<Reservation, $this>
     */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    /**
     * Company invoices raised at checkout make up its city ledger account.
     *
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }
}
