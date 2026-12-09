<?php

namespace App\Models;

use App\Enums\ReservationChangeType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line of a booking's amendment record: what changed, noted by whom and when. */
#[Fillable(['reservation_id', 'type', 'detail', 'noted_by', 'noted_at'])]
class ReservationChange extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['type' => ReservationChangeType::class, 'noted_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function notedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'noted_by');
    }
}
