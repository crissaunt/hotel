<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Guest;
use App\Models\GuestPreference;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class GuestPreferenceController extends Controller
{
    /** The kinds of preference the desk records, so housekeeping and the restaurant can act on them. */
    public const CATEGORIES = ['Room', 'Bed and pillows', 'Food and drink', 'Allergy', 'Accessibility', 'Amenities', 'Communication', 'Other'];

    public function store(Request $request, Guest $guest): JsonResponse
    {
        $data = $request->validate([
            'category' => ['required', Rule::in(self::CATEGORIES)],
            'preference' => ['required', 'string', 'max:500'],
            'scope' => ['nullable', Rule::in(['All stays', 'Next stay only'])],
        ]);
        $preference = $guest->preferences()->create([...$data, 'scope' => $data['scope'] ?? 'All stays', 'status' => 'Active']);

        return response()->json(['data' => $preference->only(['id', 'category', 'preference', 'scope', 'status'])], 201);
    }

    public function destroy(GuestPreference $guestPreference): Response
    {
        $guestPreference->delete();

        return response()->noContent();
    }
}
