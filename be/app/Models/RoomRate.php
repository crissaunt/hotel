<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['room_type_id', 'rate_plan_id', 'amount', 'currency', 'valid_from', 'valid_to', 'is_active'])]
class RoomRate extends Model
{
    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'valid_from' => 'immutable_date', 'valid_to' => 'immutable_date', 'is_active' => 'boolean'];
    }

    /**
     * @return BelongsTo<RoomType, $this>
     */
    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class);
    }

    /**
     * @return BelongsTo<RatePlan, $this>
     */
    public function ratePlan(): BelongsTo
    {
        return $this->belongsTo(RatePlan::class);
    }

    /**
     * Benefits included with this rate, such as breakfast or Wi-Fi.
     *
     * @return BelongsToMany<RateInclusion, $this>
     */
    public function inclusions(): BelongsToMany
    {
        return $this->belongsToMany(RateInclusion::class, 'room_rate_rate_inclusion')->orderBy('sort_order')->orderBy('name');
    }

    /**
     * Active rates whose validity window covers the date (open-ended windows always match).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function validOn(Builder $query, CarbonInterface $date): void
    {
        $query->where('is_active', true)
            ->where(fn ($inner) => $inner->whereNull('valid_from')->orWhereDate('valid_from', '<=', $date))
            ->where(fn ($inner) => $inner->whereNull('valid_to')->orWhereDate('valid_to', '>=', $date));
    }
}
