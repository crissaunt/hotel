<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * The property's single configuration row: currency, tax, policies and the business date.
 * The business date only moves forward when night audit closes the day.
 */
#[Fillable(['name', 'currency', 'vat_rate', 'business_date', 'cancellation_deadline_hours', 'city_ledger_payment_days', 'check_in_time', 'check_out_time'])]
class PropertySetting extends Model
{
    protected function casts(): array
    {
        return [
            'vat_rate' => 'decimal:4',
            'business_date' => 'immutable_date',
            'cancellation_deadline_hours' => 'integer',
            'city_ledger_payment_days' => 'integer',
        ];
    }

    /** The single row. Created with defaults the first time it is needed, so the admin portal can open. */
    public static function current(): self
    {
        return static::query()->first() ?? static::query()->create([
            'name' => 'Hotel',
            'currency' => 'PHP',
            'vat_rate' => 0.12,
            'business_date' => now()->toDateString(),
            'cancellation_deadline_hours' => 24,
            'city_ledger_payment_days' => 30,
            'check_in_time' => '14:00',
            'check_out_time' => '12:00',
        ]);
    }
}
