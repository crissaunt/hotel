<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ServiceChargeCode;
use Illuminate\Http\JsonResponse;

/** The active charges and extras the front desk can offer on a booking, as the admin portal's service charges list defines them. */
class ServiceChargeController extends Controller
{
    public function index(): JsonResponse
    {
        $charges = ServiceChargeCode::query()->where('is_active', true)->orderBy('name')->get();

        return response()->json(['data' => $charges->map(fn (ServiceChargeCode $charge) => [
            'id' => $charge->id,
            'name' => $charge->name,
            'code' => $charge->code,
            'basis' => $charge->pricing_basis->value,
            'amount' => $charge->default_amount,
        ])->values()]);
    }
}
