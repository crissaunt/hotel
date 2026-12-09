<?php

namespace App\Http\Controllers\Api;

use App\Actions\Guests\MergeGuests;
use App\Enums\ReservationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreGuestRequest;
use App\Http\Requests\UpdateGuestRequest;
use App\Http\Resources\GuestResource;
use App\Models\Guest;
use App\Services\GuestDuplicates;
use App\Services\GuestMatcher;
use App\Services\GuestProfiles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class GuestController extends Controller
{
    /** The guest directory: search, VIP and restricted filters, with stay counts and the last stay. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'vip' => ['nullable', 'boolean'],
            'restricted' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);
        $search = trim((string) ($filters['search'] ?? ''));

        return GuestResource::collection(Guest::query()
            ->with(['preferences' => fn ($query) => $query->orderBy('category'), 'restrictedBy'])
            ->withCount(['reservations as visits' => fn ($query) => $query->where('status', ReservationStatus::CheckedOut), 'reservations as bookings'])
            ->withMax('reservations as last_stay', 'check_out')
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->where('first_name', 'like', "%{$search}%")
                ->orWhere('last_name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%")))
            ->when($request->boolean('vip'), fn ($query) => $query->whereNotNull('vip_level'))
            ->when($request->boolean('restricted'), fn ($query) => $query->whereNotNull('restriction'))
            ->orderBy('last_name')->orderBy('id')
            ->paginate($filters['per_page'] ?? 25));
    }

    /**
     * Returning-guest check at the desk: every guest with this full name (or one guest by id), with contact details,
     * notes, preferences, past stays and any unpaid balance. A phone or email marks which profile it belongs to.
     */
    public function lookup(Request $request, GuestProfiles $profiles): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required_without:guest_id', 'nullable', 'string', 'max:200'],
            'contact' => ['nullable', 'string', 'max:255'],
            'guest_id' => ['nullable', 'integer'],
        ]);

        return response()->json(['data' => $profiles->lookup($data['name'] ?? null, $data['contact'] ?? null, $data['guest_id'] ?? null)]);
    }

    public function show(Guest $guest): GuestResource
    {
        return new GuestResource($guest->load(['preferences', 'restrictedBy']));
    }

    public function store(StoreGuestRequest $request, GuestMatcher $guests): GuestResource
    {
        return new GuestResource($guests->findOrCreate($request->validated()));
    }

    public function update(UpdateGuestRequest $request, Guest $guest): GuestResource
    {
        $guest->update($request->validated());

        return new GuestResource($guest->load(['preferences', 'restrictedBy']));
    }

    /** Puts a guest on the restricted list, recording who did it and why. */
    public function restrict(Request $request, Guest $guest): GuestResource
    {
        $data = $request->validate([
            'restriction' => ['required', Rule::in(Guest::RESTRICTIONS)],
            'reason' => ['required', 'string', 'max:500'],
        ]);
        $guest->update(['restriction' => $data['restriction'], 'restriction_reason' => $data['reason'], 'restricted_by' => $request->user()->id, 'restricted_at' => now()]);

        return new GuestResource($guest->load(['preferences', 'restrictedBy']));
    }

    public function lift(Guest $guest): GuestResource
    {
        $guest->update(['restriction' => null, 'restriction_reason' => null, 'restricted_by' => null, 'restricted_at' => null]);

        return new GuestResource($guest->load('preferences'));
    }

    /** Groups of profiles that look like the same person. */
    public function duplicates(GuestDuplicates $duplicates): JsonResponse
    {
        return response()->json(['data' => $duplicates->groups()]);
    }

    /** Merges another profile into this one. */
    public function merge(Request $request, Guest $guest, MergeGuests $merge): GuestResource
    {
        $duplicate = Guest::query()->findOrFail($request->validate(['duplicate_id' => ['required', 'integer']])['duplicate_id']);

        return new GuestResource($merge->handle($guest, $duplicate, $request->user())->load(['preferences', 'restrictedBy']));
    }
}
