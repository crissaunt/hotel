<?php

namespace App\Http\Controllers\Api;

use App\Enums\ReservationStatus;
use App\Exceptions\FrontOfficeRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreWakeUpCallRequest;
use App\Http\Requests\UpdateWakeUpCallRequest;
use App\Models\Reservation;
use App\Models\WakeUpCall;
use Illuminate\Http\JsonResponse;

class WakeUpCallController extends Controller
{
    public function store(StoreWakeUpCallRequest $request, Reservation $reservation): JsonResponse
    {
        if (! in_array($reservation->status, [ReservationStatus::InHouse, ReservationStatus::Confirmed, ReservationStatus::Pending], true)) {
            throw new FrontOfficeRuleException('Wake-up calls can only be booked for a current or arriving guest.');
        }
        $call = $reservation->wakeUpCalls()->create([
            'call_date' => $request->validated('date'),
            'call_time' => $request->validated('time'),
            'note' => $request->validated('note'),
            'status' => 'Scheduled',
            'created_by' => $request->user()->id,
        ]);

        return response()->json(['data' => $this->present($call)], 201);
    }

    public function update(UpdateWakeUpCallRequest $request, WakeUpCall $wakeUpCall): JsonResponse
    {
        $status = $request->validated('status');
        $wakeUpCall->update(['status' => $status, 'completed_at' => $status === 'Completed' ? now() : null]);

        return response()->json(['data' => $this->present($wakeUpCall)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(WakeUpCall $call): array
    {
        return [
            'id' => $call->id,
            'date' => $call->call_date->toDateString(),
            'time' => substr((string) $call->call_time, 0, 5),
            'note' => $call->note,
            'status' => $call->status,
        ];
    }
}
