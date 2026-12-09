<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['reservation_id', 'guest_id', 'room_id', 'processed_by', 'identity_type', 'identity_reference', 'identity_verified', 'key_issued', 'checked_in_at', 'notes'])]
class ReservationCheckIn extends Model
{
    protected function casts(): array
    {
        return ['identity_verified' => 'boolean', 'key_issued' => 'boolean', 'checked_in_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function processedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }
}
