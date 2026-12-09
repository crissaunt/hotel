<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['business_date', 'next_business_date', 'completed_by', 'room_charges', 'other_charges', 'policy_fees', 'tax_amount', 'payments', 'checklist', 'currency', 'completed_at'])]
class NightAuditRun extends Model
{
    protected function casts(): array
    {
        return [
            'business_date' => 'immutable_date',
            'next_business_date' => 'immutable_date',
            'room_charges' => 'decimal:2',
            'other_charges' => 'decimal:2',
            'policy_fees' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'payments' => 'decimal:2',
            'checklist' => 'array',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    /**
     * @return HasMany<NightAuditNoShow, $this>
     */
    public function noShows(): HasMany
    {
        return $this->hasMany(NightAuditNoShow::class);
    }
}
