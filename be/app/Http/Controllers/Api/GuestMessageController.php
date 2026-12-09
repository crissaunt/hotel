<?php

namespace App\Http\Controllers\Api;

use App\Enums\ReservationStatus;
use App\Exceptions\FrontOfficeRuleException;
use App\Http\Controllers\Controller;
use App\Models\GuestMessage;
use App\Models\Reservation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GuestMessageController extends Controller
{
    /** Takes a message for an in-house guest from a caller or visitor. */
    public function store(Request $request, Reservation $reservation): JsonResponse
    {
        $data = $request->validate([
            'from_name' => ['required', 'string', 'max:150'],
            'from_contact' => ['nullable', 'string', 'max:100'],
            'message' => ['required', 'string', 'max:1000'],
        ]);
        if ($reservation->status !== ReservationStatus::InHouse) {
            throw new FrontOfficeRuleException('Messages can only be taken for a guest who is in house.');
        }

        $message = $reservation->guestMessages()->create([...$data, 'taken_by' => $request->user()->id, 'taken_at' => now()]);

        return response()->json(['data' => self::present($message->load('takenBy'))], 201);
    }

    /** Marks a message as handed to the guest. */
    public function deliver(Request $request, GuestMessage $guestMessage): JsonResponse
    {
        if ($guestMessage->delivered_at === null) {
            $guestMessage->update(['delivered_by' => $request->user()->id, 'delivered_at' => now()]);
        }

        return response()->json(['data' => self::present($guestMessage->load('takenBy'))]);
    }

    /** @return array<string, mixed> */
    public static function present(GuestMessage $message): array
    {
        return [
            'id' => $message->id,
            'from_name' => $message->from_name,
            'from_contact' => $message->from_contact,
            'message' => $message->message,
            'taken_by' => $message->takenBy?->name,
            'taken_at' => $message->taken_at->toIso8601String(),
            'delivered_at' => $message->delivered_at?->toIso8601String(),
        ];
    }
}
