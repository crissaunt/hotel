<?php

namespace App\Services;

use App\Models\PropertySetting;
use Carbon\CarbonImmutable;

/**
 * The hotel's accounting day. It is not the calendar date: it only advances when night audit closes the day,
 * so everything posted before the audit belongs to the same business date.
 */
class BusinessDate
{
    public function today(): CarbonImmutable
    {
        return PropertySetting::current()->business_date;
    }
}
