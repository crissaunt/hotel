<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** A feature of the rooms or the property, such as Wi-Fi or an accessible shower. */
#[Fillable(['name', 'category', 'availability_status', 'description'])]
class Amenity extends Model
{
    /**
     * @return BelongsToMany<RoomType, $this>
     */
    public function roomTypes(): BelongsToMany
    {
        return $this->belongsToMany(RoomType::class)->withPivot('location');
    }
}
