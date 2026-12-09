<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Something a guest asked for that the hotel should remember, such as extra pillows or a vegetarian breakfast. */
#[Fillable(['guest_id', 'category', 'preference', 'scope', 'status'])]
class GuestPreference extends Model
{
    /**
     * @return BelongsTo<Guest, $this>
     */
    public function guest(): BelongsTo
    {
        return $this->belongsTo(Guest::class);
    }
}
