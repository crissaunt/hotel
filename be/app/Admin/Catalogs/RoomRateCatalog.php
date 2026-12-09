<?php

namespace App\Admin\Catalogs;

use App\Models\RateInclusion;
use App\Models\RatePlan;
use App\Models\RoomRate;
use App\Models\RoomType;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/** @extends Catalog<RoomRate> */
class RoomRateCatalog extends Catalog
{
    protected function model(): string
    {
        return RoomRate::class;
    }

    public function query(): Builder
    {
        return RoomRate::query()->with(['roomType', 'ratePlan', 'inclusions'])
            ->orderBy(RoomType::select('name')->whereColumn('room_types.id', 'room_rates.room_type_id'))
            ->orderBy(RatePlan::select('sort_order')->whereColumn('rate_plans.id', 'room_rates.rate_plan_id'))
            ->orderBy('valid_from');
    }

    public function present(Model $record): array
    {
        return [
            'id' => $record->id,
            'roomType' => $record->roomType?->name,
            'rateType' => $record->ratePlan?->name,
            'amount' => $record->amount,
            'from' => $record->valid_from?->toDateString(),
            'to' => $record->valid_to?->toDateString(),
            'inclusions' => $record->inclusions->pluck('code')->implode(', '),
            'status' => self::activeLabel($record->is_active),
        ];
    }

    public function rules(?Model $record): array
    {
        return [
            'roomType' => ['required', 'string', Rule::exists('room_types', 'name')],
            'rateType' => ['required', 'string', Rule::exists('rate_plans', 'name')],
            'amount' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'inclusions' => ['nullable', 'string', 'max:500', function (string $attribute, mixed $value, Closure $fail) {
                $unknown = array_diff($this->codesIn($value), RateInclusion::query()->pluck('code')->all());
                if ($unknown !== []) {
                    $fail('Unknown inclusion code: '.implode(', ', $unknown).'.');
                }
            }],
            'status' => ['nullable', 'in:Active,Inactive'],
        ];
    }

    /** Syncs the inclusions named in the portal's comma-separated codes once the rate itself is saved. */
    public function save(array $data, ?Model $record = null): Model
    {
        $rate = parent::save($data, $record);
        $rate->inclusions()->sync(RateInclusion::query()->whereIn('code', $this->codesIn($data['inclusions'] ?? ''))->pluck('id'));

        return $this->find($rate->getKey());
    }

    /** @return list<string> */
    private function codesIn(mixed $value): array
    {
        return array_values(array_filter(array_map(fn (string $code) => strtoupper(trim($code)), explode(',', (string) $value))));
    }

    protected function attributes(array $data, ?Model $record): array
    {
        return [
            'room_type_id' => RoomType::query()->where('name', $data['roomType'])->value('id'),
            'rate_plan_id' => RatePlan::query()->where('name', $data['rateType'])->value('id'),
            'amount' => $data['amount'],
            'valid_from' => $data['from'] ?? null,
            'valid_to' => $data['to'] ?? null,
            'is_active' => ($data['status'] ?? 'Active') === 'Active',
        ];
    }
}
