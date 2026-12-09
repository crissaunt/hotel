<?php

namespace App\Admin\Catalogs;

use App\Enums\RoomStatusCode;
use App\Models\Room;
use App\Models\RoomType;
use App\Services\RoomAvailability;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/** @extends Catalog<Room> */
class RoomCatalog extends Catalog
{
    /** @var array{0: array<int, int>, 1: array<int, int>}|null occupied and under-maintenance room ids, looked up once per request */
    private ?array $roomState = null;

    public function __construct(private RoomAvailability $availability) {}

    protected function model(): string
    {
        return Room::class;
    }

    public function query(): Builder
    {
        return Room::query()->with('roomType')->withCount('reservationRooms')->orderBy('number');
    }

    public function present(Model $record): array
    {
        return [
            'id' => $record->id,
            'number' => $record->number,
            'type' => $record->roomType?->name,
            'floor' => (string) $record->floor,
            'view' => $record->view,
            'service' => $record->is_out_of_service ? 'Out of service' : 'In service',
            // Read only: today's status code comes from the desk and housekeeping, not from the admin portal.
            'status' => $this->statusCode($record)->label(),
            'code' => $this->statusCode($record)->value,
        ];
    }

    private function statusCode(Room $room): RoomStatusCode
    {
        $this->roomState ??= [$this->availability->occupiedRoomIds(), $this->availability->roomIdsUnderMaintenance()];

        return $this->availability->statusCode($room, ...$this->roomState);
    }

    public function rules(?Model $record): array
    {
        return [
            'number' => ['required', 'string', 'max:10', Rule::unique('rooms', 'number')->ignore($record?->id)],
            'type' => ['required', 'string', Rule::exists('room_types', 'name')],
            'floor' => ['required', 'integer', 'min:0', 'max:200'],
            'view' => ['nullable', 'string', 'max:100'],
            'service' => ['nullable', 'in:In service,Out of service'],
        ];
    }

    protected function attributes(array $data, ?Model $record): array
    {
        return [
            'number' => $data['number'],
            'room_type_id' => RoomType::query()->where('name', $data['type'])->value('id'),
            'floor' => (int) $data['floor'],
            'view' => $data['view'] ?? null,
            'is_out_of_service' => ($data['service'] ?? 'In service') === 'Out of service',
        ];
    }

    public function deletionBlocker(Model $record): ?string
    {
        return $record->reservation_rooms_count > 0
            ? "Room {$record->number} has bookings on record. Take it out of service instead of deleting it."
            : null;
    }
}
