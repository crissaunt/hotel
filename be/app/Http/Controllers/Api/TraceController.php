<?php

namespace App\Http\Controllers\Api;

use App\Enums\Department;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTraceRequest;
use App\Http\Requests\UpdateTraceRequest;
use App\Models\Trace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Messages to other departments about a guest's requirements (TESDA PC 4.1 and 4.2). */
class TraceController extends Controller
{
    private const RELATIONS = ['reservation.leadGuest', 'reservation.reservationRooms.room', 'creator', 'resolver'];

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['nullable', 'in:Open,Done'],
            'department' => ['nullable', Rule::enum(Department::class)],
            'reservation_id' => ['nullable', 'integer'],
        ]);

        $traces = Trace::query()
            ->with(self::RELATIONS)
            ->visibleTo($request->user())
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['department'] ?? null, fn ($query, $department) => $query->where('department', $department))
            ->when($filters['reservation_id'] ?? null, fn ($query, $id) => $query->where('reservation_id', $id))
            // Open first, then the soonest due (undated last), then the newest.
            ->orderByRaw("case when status = 'Open' then 0 else 1 end")
            ->orderByRaw('case when due_date is null then 1 else 0 end')
            ->orderBy('due_date')
            ->orderByDesc('id')
            ->limit(500)
            ->get();

        return response()->json(['data' => $traces->map(fn (Trace $trace) => $this->present($trace))->values()]);
    }

    public function store(StoreTraceRequest $request): JsonResponse
    {
        $trace = Trace::query()->create([
            ...$request->validated(),
            'status' => 'Open',
            'created_by' => $request->user()->id,
        ]);

        return response()->json(['data' => $this->present($trace->load(self::RELATIONS))], 201);
    }

    public function update(UpdateTraceRequest $request, Trace $trace): JsonResponse
    {
        abort_unless(Trace::canResolve($request->user(), $trace), 403, 'Only the receiving department can close this message.');

        $done = $request->validated('status') === 'Done';
        $trace->update([
            'status' => $request->validated('status'),
            'resolved_by' => $done ? $request->user()->id : null,
            'resolved_at' => $done ? now() : null,
        ]);

        return response()->json(['data' => $this->present($trace->fresh(self::RELATIONS))]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Trace $trace): array
    {
        $reservation = $trace->reservation;

        return [
            'id' => $trace->id,
            'reservation_id' => $trace->reservation_id,
            'confirmation_number' => $reservation?->confirmation_number,
            'guest' => $reservation?->leadGuest?->full_name,
            'room' => $reservation?->reservationRooms->first()?->room?->number,
            'department' => $trace->department->value,
            'message' => $trace->message,
            'due_date' => $trace->due_date?->toDateString(),
            'status' => $trace->status,
            'created_by' => $trace->creator?->name,
            'created_at' => $trace->created_at?->toIso8601String(),
            'resolved_by' => $trace->resolver?->name,
            'resolved_at' => $trace->resolved_at?->toIso8601String(),
        ];
    }
}
