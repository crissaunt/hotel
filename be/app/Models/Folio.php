<?php

namespace App\Models;

use App\Enums\FolioWindow;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One billing window of a stay: A for the guest, B for the company or third party. */
#[Fillable(['reservation_id', 'window', 'billing_guest_id', 'company_id', 'name', 'status', 'currency'])]
class Folio extends Model
{
    protected function casts(): array
    {
        return ['window' => FolioWindow::class];
    }

    /**
     * @return BelongsTo<Reservation, $this>
     */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * @return HasMany<FolioEntry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(FolioEntry::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
