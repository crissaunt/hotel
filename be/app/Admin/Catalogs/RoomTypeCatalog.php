<?php

namespace App\Admin\Catalogs;

use App\Models\RoomType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/** @extends Catalog<RoomType> */
class RoomTypeCatalog extends Catalog
{
    protected function model(): string
    {
        return RoomType::class;
    }

    public function query(): Builder
    {
        return RoomType::query()->withCount(['rooms', 'roomRates'])->orderBy('name');
    }

    public function present(Model $record): array
    {
        return [
            'id' => $record->id,
            'name' => $record->name,
            'code' => $record->code,
            'occupancy' => (string) $record->max_occupancy,
            'bed' => $record->bed_setup,
            'rooms' => (string) $record->rooms_count,
            'status' => self::activeLabel($record->is_active),
        ];
    }

    public function rules(?Model $record): array
    {
        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('room_types', 'name')->ignore($record?->id)],
            'code' => ['required', 'string', 'max:20', Rule::unique('room_types', 'code')->ignore($record?->id)],
            'occupancy' => ['required', 'integer', 'min:1', 'max:20'],
            'bed' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:Active,Inactive'],
        ];
    }

    protected function attributes(array $data, ?Model $record): array
    {
        return [
            'name' => $data['name'],
            'code' => $data['code'],
            'max_occupancy' => (int) $data['occupancy'],
            'bed_setup' => $data['bed'] ?? null,
            'is_active' => ($data['status'] ?? 'Active') === 'Active',
        ];
    }

    public function deletionBlocker(Model $record): ?string
    {
        if ($record->rooms_count > 0) {
            return "{$record->name} still has {$record->rooms_count} rooms. Move them to another type or set this type inactive.";
        }

        return $record->room_rates_count > 0 ? "{$record->name} has room rates. Delete its rates first or set it inactive." : null;
    }
}
