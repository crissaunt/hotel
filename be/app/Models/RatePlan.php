<?php

namespace App\Models;

use App\Enums\MealPlan;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'code', 'meal_plan', 'included_meals', 'description', 'sort_order', 'payment_terms', 'cancellation_terms', 'is_active'])]
class RatePlan extends Model
{
    /** The rate plan quoted when a booking names no other one. */
    public const BEST_AVAILABLE = 'BAR';

    /** @var list<string> */
    public const PAYMENT_TERMS = [
        'Pay at Hotel', 'Pay at Check-in', 'Pay at Check-out', 'Full Prepayment',
        '50% Deposit', '25% Deposit', 'First Night Deposit', 'Company Billing', 'No Payment Required',
    ];

    /** Normalize legacy rate-plan values and provide the safe hotel-pay default. */
    public function normalizedPaymentTerms(): string
    {
        return match ($this->payment_terms) {
            'Prepaid' => 'Full Prepayment',
            'Company account' => 'Company Billing',
            'Flexible', 'Pay at hotel', null, '' => 'Pay at Hotel',
            default => in_array($this->payment_terms, self::PAYMENT_TERMS, true) ? $this->payment_terms : 'Pay at Hotel',
        };
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'meal_plan' => MealPlan::class, 'included_meals' => 'array', 'sort_order' => 'integer'];
    }

    /**
     * Meals this rate includes: the plan's own list when set, otherwise the usual meals for its board basis.
     *
     * @return list<string>
     */
    public function meals(): array
    {
        return $this->included_meals ?? $this->meal_plan?->defaultMeals() ?? [];
    }

    /**
     * @return HasMany<RoomRate, $this>
     */
    public function roomRates(): HasMany
    {
        return $this->hasMany(RoomRate::class);
    }
}
