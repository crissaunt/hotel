<?php

namespace App\Admin\Catalogs;

use App\Models\RatePlan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * Rate types in the portal are the hotel's rate plans (Best available, Corporate, Bed & breakfast, …).
 *
 * @extends Catalog<RatePlan>
 */
class RatePlanCatalog extends Catalog
{
    protected function model(): string
    {
        return RatePlan::class;
    }

    public function query(): Builder
    {
        return RatePlan::query()->withCount('roomRates')->orderBy('sort_order')->orderBy('name');
    }

    public function present(Model $record): array
    {
        return [
            'id' => $record->id,
            'name' => $record->name,
            'code' => $record->code,
            'payment' => $record->normalizedPaymentTerms(),
            'cancellation' => $record->cancellation_terms,
            'rates' => (string) $record->room_rates_count,
            'status' => self::activeLabel($record->is_active),
        ];
    }

    public function rules(?Model $record): array
    {
        $isBestAvailable = $record?->code === RatePlan::BEST_AVAILABLE;

        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('rate_plans', 'name')->ignore($record?->id)],
            // Bookings fall back to BAR, so its code is fixed and it cannot be switched off.
            'code' => ['required', 'string', 'max:20', Rule::unique('rate_plans', 'code')->ignore($record?->id), ...($isBestAvailable ? [Rule::in([RatePlan::BEST_AVAILABLE])] : [])],
            'payment' => ['nullable', Rule::in([...RatePlan::PAYMENT_TERMS, 'Pay at hotel', 'Prepaid', 'Company account', 'Flexible'])],
            'cancellation' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'in:Active,Inactive', ...($isBestAvailable ? [Rule::in(['Active'])] : [])],
        ];
    }

    protected function attributes(array $data, ?Model $record): array
    {
        return [
            'name' => $data['name'],
            'code' => $data['code'],
            'payment_terms' => $data['payment'] ?? null,
            'cancellation_terms' => $data['cancellation'] ?? null,
            'is_active' => ($data['status'] ?? 'Active') === 'Active',
        ];
    }

    public function deletionBlocker(Model $record): ?string
    {
        if ($record->code === RatePlan::BEST_AVAILABLE) {
            return 'Best available (BAR) is the default rate for every booking and cannot be deleted.';
        }

        return $record->room_rates_count > 0 ? "{$record->name} has room rates. Delete those rates first or set it inactive." : null;
    }
}
