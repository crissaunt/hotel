<?php

namespace App\Http\Controllers\Api;

use App\Actions\Reservations\ChangeStayDates;
use App\Actions\Reservations\CreateReservation;
use App\Enums\ReservationChangeType;
use App\Enums\ReservationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreReservationRequest;
use App\Http\Requests\UpdateReservationRequest;
use App\Http\Resources\ReservationResource;
use App\Models\Reservation;
use App\Services\ReservationChangeLog;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ReservationController extends Controller
{
    /** Everything a reservation screen shows. */
    private const DETAIL_RELATIONS = ['leadGuest', 'company', 'reservationRooms.room', 'reservationRooms.roomType', 'reservationRooms.nightlyRates', 'checkInRecord', 'checkOutRecord', 'wakeUpCalls', 'roomTransfers.fromRoom', 'roomTransfers.toRoom', 'enteredBy', 'approvedBy', 'amendments.notedBy', 'guestMessages.takenBy'];

    /** Both billing windows with their lines and payments, for balances. */
    private const FOLIO_RELATIONS = ['folios.entries', 'folios.payments', 'folios.reservation'];

    /** Arrivals, departures, in-house list and search all come from this one endpoint. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(ReservationStatus::class)],
            'arriving_on' => ['nullable', 'date'],
            'departing_on' => ['nullable', 'date'],
            'in_house' => ['nullable', 'boolean'],
            'search' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'include_folios' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        $reservations = Reservation::query()
            ->with(self::DETAIL_RELATIONS)
            // Bills are only shown to roles that work with folios (not, for example, restaurant staff).
            ->when($request->boolean('include_folios') && Gate::allows('view-folios'), fn ($query) => $query->with(self::FOLIO_RELATIONS))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['arriving_on'] ?? null, fn ($query, $date) => $query->whereDate('check_in', $date))
            ->when($filters['departing_on'] ?? null, fn ($query, $date) => $query->whereDate('check_out', $date))
            ->when($request->boolean('in_house'), fn ($query) => $query->inHouse())
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->where(fn ($inner) => $inner
                ->where('confirmation_number', 'like', "%{$search}%")
                ->orWhere('billing_name', 'like', "%{$search}%")
                ->orWhereHas('leadGuest', fn ($guest) => $guest->where('first_name', 'like', "%{$search}%")->orWhere('last_name', 'like', "%{$search}%"))))
            // Stays that overlap the window: arriving before it ends and leaving after it starts.
            ->when($filters['from'] ?? null, fn ($query, $date) => $query->whereDate('check_out', '>=', $date))
            ->when($filters['to'] ?? null, fn ($query, $date) => $query->whereDate('check_in', '<=', $date))
            ->orderBy('check_in')->orderBy('id')
            ->paginate($filters['per_page'] ?? 50);

        return ReservationResource::collection($reservations);
    }

    public function store(StoreReservationRequest $request, CreateReservation $createReservation): JsonResponse
    {
        $reservation = $createReservation->handle($request->validated())->load(self::DETAIL_RELATIONS);

        return (new ReservationResource($reservation))->response()->setStatusCode(201);
    }

    public function show(Reservation $reservation): ReservationResource
    {
        return new ReservationResource($reservation->load([...self::DETAIL_RELATIONS, ...(Gate::allows('view-folios') ? self::FOLIO_RELATIONS : [])]));
    }

    /** Details that can change without touching dates, rooms or money. */
    public function update(UpdateReservationRequest $request, Reservation $reservation, ChangeStayDates $changeStayDates, ReservationChangeLog $log): ReservationResource
    {
        $data = $request->validated();
        if (isset($data['check_in'], $data['check_out'])) {
            $changeStayDates->handle($reservation, CarbonImmutable::parse($data['check_in']), CarbonImmutable::parse($data['check_out']));
        }
        $changed = [];
        if (isset($data['guest'])) {
            $reservation->leadGuest->fill($data['guest']);
            $changed = array_map(fn (string $field) => 'guest '.str_replace('_', ' ', $field), array_keys($reservation->leadGuest->getDirty()));
            $reservation->leadGuest->save();
        }
        // Times are stored as 14:30:00 but sent as 14:30; the same minute is not a change.
        if (array_key_exists('arrival_time', $data) && $data['arrival_time'] !== null && substr((string) $reservation->arrival_time, 0, 5) === $data['arrival_time']) {
            unset($data['arrival_time']);
        }
        $reservation->fill(Arr::except($data, ['check_in', 'check_out', 'guest']));
        // Ticking the pre-arrival checklist is preparation, not an amendment to the booking.
        $amended = array_diff(array_keys($reservation->getDirty()), ['pre_arrival_room_blocked', 'pre_arrival_registration_prepared']);
        $changed = [...array_map(fn (string $field) => str_replace('_', ' ', $field), $amended), ...$changed];
        $reservation->save();
        if ($changed !== []) {
            $log->record($reservation, ReservationChangeType::Others, 'Updated '.implode(', ', $changed));
        }

        return new ReservationResource($reservation->fresh([...self::DETAIL_RELATIONS, ...self::FOLIO_RELATIONS]));
    }
}
