<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['request_number', 'room_id', 'area_name', 'category', 'priority', 'status', 'blocks_room', 'description', 'assigned_to', 'reported_by', 'reported_at', 'completed_at'])]
class MaintenanceRequest extends Model
{
    protected function casts(): array
    {
        return ['blocks_room' => 'boolean', 'reported_at' => 'datetime', 'completed_at' => 'datetime'];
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
    public function reportedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function open(Builder $query): void
    {
        $query->where('status', '!=', 'Completed');
    }
}
