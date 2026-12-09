<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PropertySetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PropertyController extends Controller
{
    /** Property configuration every screen needs: currency, VAT rate and the current business date. */
    public function show(): JsonResponse
    {
        $settings = PropertySetting::current();

        return response()->json(['data' => [
            'name' => $settings->name,
            'currency' => $settings->currency,
            'vat_rate' => $settings->vat_rate,
            'business_date' => $settings->business_date->toDateString(),
            'cancellation_deadline_hours' => $settings->cancellation_deadline_hours,
            'city_ledger_payment_days' => $settings->city_ledger_payment_days,
            'check_in_time' => $settings->check_in_time,
            'check_out_time' => $settings->check_out_time,
        ]]);
    }

    /** Saves the property form. The business date is not edited here: it only moves when night audit closes the day. */
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'currency' => ['required', 'string', 'size:3'],
            'vat_rate' => ['required', 'numeric', 'between:0,1'],
            'cancellation_deadline_hours' => ['required', 'integer', 'min:0', 'max:8760'],
            'city_ledger_payment_days' => ['required', 'integer', 'min:0', 'max:365'],
            'check_in_time' => ['required', 'date_format:H:i'],
            'check_out_time' => ['required', 'date_format:H:i'],
        ]);

        PropertySetting::current()->update(array_merge($data, ['currency' => strtoupper($data['currency'])]));

        return $this->show();
    }
}
