<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A message left for an in-house guest by a caller or visitor, taken at the desk and handed over later. */
#[Fillable(['reservation_id', 'from_name', 'from_contact', 'message', 'taken_by', 'taken_at', 'delivered_by', 'delivered_at'])]
class GuestMessage extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['taken_at' => 'datetime', 'delivered_at' => 'datetime'];
    }

    /** @return BelongsTo<Reservation, $this> */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function takenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'taken_by');
    }
}
