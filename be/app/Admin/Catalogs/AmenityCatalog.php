<?php

namespace App\Admin\Catalogs;

use App\Models\Amenity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/** @extends Catalog<Amenity> */
class AmenityCatalog extends Catalog
{
    protected function model(): string
    {
        return Amenity::class;
    }

    public function query(): Builder
    {
        return Amenity::query()->orderBy('category')->orderBy('name');
    }

    public function present(Model $record): array
    {
        return [
            'id' => $record->id,
            'name' => $record->name,
            'category' => $record->category,
            // "Applies to" (which rooms or areas) is kept as the amenity's description.
            'location' => $record->description,
            'status' => $record->availability_status,
        ];
    }

    public function rules(?Model $record): array
    {
        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('amenities', 'name')->ignore($record?->id)],
            'category' => ['required', 'in:In-room,Bathroom,Technology,Property'],
            'location' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'in:Available,Seasonal,Unavailable'],
        ];
    }

    protected function attributes(array $data, ?Model $record): array
    {
        return [
            'name' => $data['name'],
            'category' => $data['category'],
            'description' => $data['location'] ?? null,
            'availability_status' => $data['status'] ?? 'Available',
        ];
    }
}
