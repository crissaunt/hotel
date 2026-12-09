<?php

namespace App\Http\Controllers\Api;

use App\Actions\Folios\ApplyDiscount;
use App\Http\Controllers\Controller;
use App\Http\Requests\ApplyDiscountRequest;
use App\Http\Resources\FolioEntryResource;
use App\Models\Reservation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class DiscountController extends Controller
{
    public function store(ApplyDiscountRequest $request, Reservation $reservation, ApplyDiscount $applyDiscount): JsonResponse
    {
        $entry = $applyDiscount->handle($reservation, (string) $request->validated('amount'), $request->validated('reason'), $request->user());

        return (new FolioEntryResource($entry))->response()->setStatusCode(201);
    }

    public function destroy(Reservation $reservation, ApplyDiscount $applyDiscount): Response
    {
        $applyDiscount->remove($reservation);

        return response()->noContent();
    }
}
