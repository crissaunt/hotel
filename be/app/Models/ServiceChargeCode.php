<?php

namespace App\Models;

use App\Enums\ChargePricingBasis;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** A charge the desk can offer or post to a folio, with its default price and how that price scales with the stay (late checkout, extra bed, …). */
#[Fillable(['name', 'code', 'department', 'default_amount', 'pricing_basis', 'currency', 'is_active'])]
class ServiceChargeCode extends Model
{
    protected function casts(): array
    {
        return ['default_amount' => 'decimal:2', 'pricing_basis' => ChargePricingBasis::class, 'is_active' => 'boolean'];
    }
}
