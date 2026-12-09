<?php

namespace App\Admin\Catalogs;

use App\Enums\ChargePricingBasis;
use App\Models\ServiceChargeCode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/** @extends Catalog<ServiceChargeCode> */
class ServiceChargeCatalog extends Catalog
{
    protected function model(): string
    {
        return ServiceChargeCode::class;
    }

    public function query(): Builder
    {
        return ServiceChargeCode::query()->orderBy('department')->orderBy('name');
    }

    public function present(Model $record): array
    {
        return [
            'id' => $record->id,
            'name' => $record->name,
            'code' => $record->code,
            'department' => $record->department,
            'amount' => $record->default_amount,
            'basis' => $record->pricing_basis->value,
            'status' => self::activeLabel($record->is_active),
        ];
    }

    public function rules(?Model $record): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string', 'max:20', Rule::unique('service_charge_codes', 'code')->ignore($record?->id)],
            'department' => ['nullable', 'in:Front office,Restaurant,Spa,Other'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'basis' => ['nullable', Rule::enum(ChargePricingBasis::class)],
            'status' => ['nullable', 'in:Active,Inactive'],
        ];
    }

    protected function attributes(array $data, ?Model $record): array
    {
        return [
            'name' => $data['name'],
            'code' => strtoupper($data['code']),
            'department' => $data['department'] ?? null,
            'default_amount' => ($data['amount'] ?? '') === '' ? null : $data['amount'],
            'pricing_basis' => $data['basis'] ?? $record?->pricing_basis->value ?? ChargePricingBasis::OneTime->value,
            'is_active' => ($data['status'] ?? 'Active') === 'Active',
        ];
    }
}
