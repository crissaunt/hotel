<?php

namespace App\Models;

use App\Enums\GuestServiceRequest;
use App\Enums\HousekeepingStatus;
use App\Enums\Occupancy;
use Database\Factories\RoomFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['number', 'room_type_id', 'floor', 'building', 'view', 'operational_status', 'housekeeping_status', 'housekeeping_occupancy', 'is_out_of_service', 'notes', 'inspected_at', 'service_request'])]
class Room extends Model
{
    /** @use HasFactory<RoomFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'floor' => 'integer',
            'housekeeping_status' => HousekeepingStatus::class,
            'housekeeping_occupancy' => Occupancy::class,
            'is_out_of_service' => 'boolean',
            'inspected_at' => 'datetime',
            'service_request' => GuestServiceRequest::class,
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Room $room) {
            // Passing inspection (Inspection → Clean) makes the room "inspected"; any other condition change clears it.
            if ($room->isDirty('housekeeping_status')) {
                $passedInspection = $room->getOriginal('housekeeping_status') === HousekeepingStatus::Inspection
                    && $room->housekeeping_status === HousekeepingStatus::Clean;
                $room->inspected_at = $passedInspection ? now() : null;
            }
            // A make-up-room request is done once housekeeping has serviced the room.
            if ($room->isDirty('housekeeping_status') && $room->service_request === GuestServiceRequest::MakeUpRoom
                && in_array($room->housekeeping_status, [HousekeepingStatus::Inspection, HousekeepingStatus::Clean], true)) {
                $room->service_request = null;
            }
            // DND / MUR belong to the guest in the room, so they end when the room is vacated.
            if ($room->isDirty('housekeeping_occupancy') && $room->housekeeping_occupancy === Occupancy::Vacant) {
                $room->service_request = null;
            }
        });
    }

    /**
     * @return BelongsTo<RoomType, $this>
     */
    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class);
    }

    /**
     * @return HasMany<ReservationRoom, $this>
     */
    public function reservationRooms(): HasMany
    {
        return $this->hasMany(ReservationRoom::class);
    }

    /**
     * @return HasMany<MaintenanceRequest, $this>
     */
    public function maintenanceRequests(): HasMany
    {
        return $this->hasMany(MaintenanceRequest::class);
    }

    /**
     * @return HasMany<RoomBlock, $this>
     */
    public function blocks(): HasMany
    {
        return $this->hasMany(RoomBlock::class);
    }
}
