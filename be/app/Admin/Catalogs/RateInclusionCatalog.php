<?php

namespace App\Admin\Catalogs;

use App\Models\RateInclusion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * Rate inclusions: the benefits a room rate includes. Each one is assigned to room rates, not to rate types.
 *
 * @extends Catalog<RateInclusion>
 */
class RateInclusionCatalog extends Catalog
{
    protected function model(): string
    {
        return RateInclusion::class;
    }

    public function query(): Builder
    {
        return RateInclusion::query()->withCount('roomRates')->orderBy('sort_order')->orderBy('name');
    }

    public function present(Model $record): array
    {
        return [
            'id' => $record->id,
            'name' => $record->name,
            'code' => $record->code,
            'rates' => (string) $record->room_rates_count,
            'status' => self::activeLabel($record->is_active),
        ];
    }

    public function rules(?Model $record): array
    {
        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('rate_inclusions', 'name')->ignore($record?->id)],
            'code' => ['required', 'string', 'max:20', Rule::unique('rate_inclusions', 'code')->ignore($record?->id)],
            'status' => ['nullable', 'in:Active,Inactive'],
        ];
    }

    protected function attributes(array $data, ?Model $record): array
    {
        return [
            'name' => $data['name'],
            'code' => strtoupper($data['code']),
            'is_active' => ($data['status'] ?? 'Active') === 'Active',
        ];
    }

    public function deletionBlocker(Model $record): ?string
    {
        return $record->room_rates_count > 0
            ? "{$record->name} is included in {$record->room_rates_count} room rate(s). Remove it from those rates or set it inactive."
            : null;
    }
}
