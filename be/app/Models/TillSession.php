<?php

namespace App\Models;

use App\Enums\CashierShift;
use App\Enums\TillStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One cashier's drawer for one shift. Every cash movement points at the till it went through. */
#[Fillable([
    'name', 'shift', 'business_date', 'opened_by', 'closed_by', 'opening_amount', 'closing_amount', 'expected_amount', 'variance',
    'variance_note', 'currency', 'opening_notes', 'status', 'opened_at', 'closed_at',
])]
class TillSession extends Model
{
    protected function casts(): array
    {
        return [
            'shift' => CashierShift::class,
            'status' => TillStatus::class,
            'business_date' => 'immutable_date',
            'opening_amount' => 'decimal:2',
            'closing_amount' => 'decimal:2',
            'expected_amount' => 'decimal:2',
            'variance' => 'decimal:2',
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function openedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * @return HasMany<PettyExpense, $this>
     */
    public function pettyExpenses(): HasMany
    {
        return $this->hasMany(PettyExpense::class);
    }
}
