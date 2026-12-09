<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['reservation_id', 'room_id', 'room_type_id', 'assignment_method', 'status', 'nightly_rate'])]
class ReservationRoom extends Model
{
    protected function casts(): array
    {
        return ['nightly_rate' => 'decimal:2'];
    }

    /**
     * @return BelongsTo<Reservation, $this>
     */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /**
     * @return BelongsTo<Room, $this>
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    /**
     * @return BelongsTo<RoomType, $this>
     */
    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class);
    }

    /**
     * @return HasMany<ReservationNightlyRate, $this>
     */
    public function nightlyRates(): HasMany
    {
        return $this->hasMany(ReservationNightlyRate::class);
    }

    /** Price for one night: an override for that date when one exists, otherwise the booked rate. */
    public function rateFor(CarbonInterface $date): string
    {
        $override = $this->nightlyRates->first(fn (ReservationNightlyRate $rate) => $rate->stay_date->isSameDay($date));

        return $override?->amount ?? $this->nightly_rate;
    }
}
