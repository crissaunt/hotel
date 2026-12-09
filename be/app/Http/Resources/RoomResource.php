<?php

namespace App\Http\Resources;

use App\Enums\RoomStatusCode;
use App\Models\Room;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Room */
class RoomResource extends JsonResource
{
    /**
     * The combined status code is worked out by RoomAvailability and attached as `status_code` before the room is returned.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $statusCode = $this->resource->getAttribute('status_code');

        return [
            'id' => $this->id,
            'number' => $this->number,
            'floor' => $this->floor,
            'building' => $this->building,
            'view' => $this->view,
            'notes' => $this->notes,
            'room_type' => $this->whenLoaded('roomType', fn () => ['id' => $this->roomType->id, 'name' => $this->roomType->name, 'code' => $this->roomType->code]),
            'housekeeping_status' => $this->housekeeping_status?->value,
            'housekeeping_occupancy' => $this->housekeeping_occupancy?->value,
            'is_out_of_service' => $this->is_out_of_service,
            'inspected_at' => $this->inspected_at?->toIso8601String(),
            'service_request' => $this->service_request ? ['code' => $this->service_request->value, 'label' => $this->service_request->label()] : null,
            'blocks' => $this->whenLoaded('blocks', fn () => $this->blocks->sortBy('starts_on')->values()->map(fn ($block) => [
                'id' => $block->id,
                'kind' => $block->kind,
                'starts_on' => $block->starts_on->toDateString(),
                'ends_on' => $block->ends_on->toDateString(),
                'reason' => $block->reason,
            ])),
            'status_code' => $this->when($statusCode instanceof RoomStatusCode, fn () => ['code' => $statusCode->value, 'label' => $statusCode->label()]),
        ];
    }
}
