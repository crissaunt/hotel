<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A room taken out of sale for a date range ('Out of order' or 'Out of service'); ends_on is exclusive. */
#[Fillable(['room_id', 'kind', 'starts_on', 'ends_on', 'reason', 'released_at', 'created_by'])]
class RoomBlock extends Model
{
    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'released_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Room, $this>
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    /**
     * Blocks still in force on any night between the two dates (check-out day excluded).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function active(Builder $query, CarbonInterface $checkIn, CarbonInterface $checkOut): void
    {
        $query->whereNull('released_at')
            ->whereDate('starts_on', '<', $checkOut)
            ->whereDate('ends_on', '>', $checkIn);
    }
}
