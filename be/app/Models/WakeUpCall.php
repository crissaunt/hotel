<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['reservation_id', 'call_date', 'call_time', 'status', 'note', 'created_by', 'completed_at'])]
class WakeUpCall extends Model
{
    protected function casts(): array
    {
        return ['call_date' => 'immutable_date', 'completed_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Reservation, $this>
     */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }
}
