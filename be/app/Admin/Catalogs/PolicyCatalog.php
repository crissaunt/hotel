<?php

namespace App\Admin\Catalogs;

use App\Models\HotelPolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** @extends Catalog<HotelPolicy> */
class PolicyCatalog extends Catalog
{
    protected function model(): string
    {
        return HotelPolicy::class;
    }

    public function query(): Builder
    {
        return HotelPolicy::query()->orderBy('category')->orderBy('name');
    }

    public function present(Model $record): array
    {
        return [
            'id' => $record->id,
            'name' => $record->name,
            'category' => $record->category,
            'summary' => $record->summary,
            'owner' => $record->owner,
            'status' => $record->status,
        ];
    }

    public function rules(?Model $record): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'category' => ['required', 'in:Check-in,Check-out,Payment,Guest conduct,Other'],
            'summary' => ['required', 'string', 'max:2000'],
            'owner' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:Published,Draft,Archived'],
        ];
    }

    protected function attributes(array $data, ?Model $record): array
    {
        return [
            'name' => $data['name'],
            'category' => $data['category'],
            'summary' => $data['summary'],
            'owner' => $data['owner'] ?? null,
            'status' => $data['status'] ?? 'Draft',
        ];
    }
}
