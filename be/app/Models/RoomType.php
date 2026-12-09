<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\RoomTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'code', 'max_occupancy', 'bed_setup', 'description', 'is_active'])]
class RoomType extends Model
{
    /** @use HasFactory<RoomTypeFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'max_occupancy' => 'integer'];
    }

    /**
     * @return HasMany<Room, $this>
     */
    public function rooms(): HasMany
    {
        return $this->hasMany(Room::class);
    }

    /**
     * @return HasMany<RoomRate, $this>
     */
    public function roomRates(): HasMany
    {
        return $this->hasMany(RoomRate::class);
    }

    /** The best available rate for one night of this room type, or null when none is set up. */
    public function bestAvailableRate(CarbonInterface $date): ?string
    {
        return $this->rateFor($date, RatePlan::BEST_AVAILABLE);
    }

    /** This room type's price for one night on a rate plan (e.g. BB, HB), or null when the plan has no rate here. */
    public function rateFor(CarbonInterface $date, string $ratePlanCode): ?string
    {
        return $this->roomRates()
            ->validOn($date)
            ->whereHas('ratePlan', fn ($query) => $query->where('code', $ratePlanCode)->where('is_active', true))
            ->orderByDesc('valid_from')
            ->value('amount');
    }

    /**
     * Every active rate plan sold for this room type on a date, cheapest board first.
     *
     * @return list<array{code: string, name: string, meal_plan: string, meal_plan_label: string, included_meals: list<string>, description: string|null, payment_terms: string, rate: string}>
     */
    public function ratePlanOptions(CarbonInterface $date): array
    {
        return RatePlan::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()
            ->map(fn (RatePlan $plan) => ($rate = $this->rateFor($date, $plan->code)) === null ? null : [
                'code' => $plan->code,
                'name' => $plan->name,
                'meal_plan' => $plan->meal_plan->value,
                'meal_plan_label' => $plan->meal_plan->label(),
                'included_meals' => $plan->meals(),
                'description' => $plan->description,
                'payment_terms' => $plan->normalizedPaymentTerms(),
                'rate' => $rate,
            ])
            ->filter()
            ->values()
            ->all();
    }
}
