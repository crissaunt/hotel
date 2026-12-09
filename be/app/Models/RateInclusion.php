<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** A benefit included with a room rate (complimentary breakfast, free Wi-Fi, airport transfer, …). */
#[Fillable(['name', 'code', 'is_active', 'sort_order'])]
class RateInclusion extends Model
{
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    /**
     * @return BelongsToMany<RoomRate, $this>
     */
    public function roomRates(): BelongsToMany
    {
        return $this->belongsToMany(RoomRate::class, 'room_rate_rate_inclusion');
    }
}
