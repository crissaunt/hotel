<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['reservation_room_id', 'stay_date', 'amount', 'currency'])]
class ReservationNightlyRate extends Model
{
    protected function casts(): array
    {
        return ['stay_date' => 'immutable_date', 'amount' => 'decimal:2'];
    }

    /**
     * @return BelongsTo<ReservationRoom, $this>
     */
    public function reservationRoom(): BelongsTo
    {
        return $this->belongsTo(ReservationRoom::class);
    }
}
