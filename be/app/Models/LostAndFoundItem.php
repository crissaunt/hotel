<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['item_number', 'room_id', 'location', 'storage_location', 'category', 'quantity', 'description', 'found_on', 'found_by_id', 'found_by_name', 'status', 'claimed_by', 'claim_note', 'closed_at', 'logged_by'])]
class LostAndFoundItem extends Model
{
    protected function casts(): array
    {
        return ['found_on' => 'immutable_date', 'quantity' => 'integer', 'closed_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Room, $this>
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function foundBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'found_by_id');
    }
}
