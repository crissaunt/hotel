<?php

namespace App\Http\Resources;

use App\Enums\AssignmentMethod;
use App\Enums\ChargeCategory;
use App\Http\Controllers\Api\GuestMessageController;
use App\Models\Reservation;
use App\Services\AssignmentRecommendation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Reservation */
class ReservationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $reservationRoom = $this->relationLoaded('reservationRooms') ? $this->reservationRooms->first() : null;
        $recommendation = app(AssignmentRecommendation::class);
        $kind = $recommendation->kindOf($this->resource);
        $recommended = $recommendation->recommendedFor($kind);
        // The column may hold legacy strings, so an unknown value falls back to itself as the label.
        $storedMethod = $reservationRoom?->assignment_method;
        $storedMethod = $storedMethod instanceof AssignmentMethod ? $storedMethod->value : $storedMethod;
        $method = $storedMethod !== null ? AssignmentMethod::tryFrom((string) $storedMethod) : null;

        return [
            'id' => $this->id,
            'confirmation_number' => $this->confirmation_number,
            'status' => $this->status->value,
            'guest' => new GuestResource($this->whenLoaded('leadGuest')),
            'company' => new CompanyResource($this->whenLoaded('company')),
            'billing_type' => $this->billing_type->value,
            'billing_name' => $this->billing_name,
            'check_in' => $this->check_in->toDateString(),
            'check_out' => $this->check_out->toDateString(),
            'late_checkout_time' => $this->late_checkout_time ? substr((string) $this->late_checkout_time, 0, 5) : null,
            'nights' => count($this->stayNights()),
            'arrival_time' => $this->arrival_time,
            'adults' => $this->adults,
            'children' => $this->children,
            'nightly_rate' => $this->nightly_rate,
            'rate_plan_name' => $this->rate_plan_name,
            'payment_terms' => $this->payment_option,
            'payment_status' => $this->payment_status,
            'estimated_total' => $this->estimated_total,
            'deposit_required' => $this->deposit_required,
            'meal_plan' => $this->meal_plan?->value ?? 'RO',
            'meal_plan_label' => $this->meal_plan?->label() ?? 'Room only',
            'included_meals' => $this->included_meals ?? [],
            'is_tax_exempt' => $this->is_tax_exempt,
            'payment_guarantee' => $this->payment_guarantee?->value,
            'guaranteed' => (bool) $this->payment_guarantee?->isGuaranteed(),
            'guarantee_reference' => $this->guarantee_reference,
            'balance_on_account_approved' => $this->balance_on_account_approved,
            'has_company_window' => $this->hasCompanyWindow(),
            // The effective window for every category, after defaults, so a client never has to reimplement routing.
            'routing' => collect(ChargeCategory::cases())->mapWithKeys(fn (ChargeCategory $category) => [$category->value => $this->windowFor($category)->value]),
            'room' => $this->when($reservationRoom !== null, fn () => [
                'room_type_id' => $reservationRoom->room_type_id,
                'room_type' => $reservationRoom->relationLoaded('roomType') ? $reservationRoom->roomType?->name : null,
                'room_id' => $reservationRoom->room_id,
                'number' => $reservationRoom->room?->number,
                'assignment_method' => $storedMethod !== null ? ['value' => $method?->value ?? $storedMethod, 'label' => $method?->label() ?? $storedMethod] : null,
                'nightly_rates' => $reservationRoom->relationLoaded('nightlyRates')
                    ? collect($this->stayNights())->map(fn ($night) => ['date' => $night->toDateString(), 'amount' => $reservationRoom->rateFor($night)])
                    : null,
            ]),
            'is_vip' => (bool) $this->is_vip,
            'preferred_floor' => $this->preferred_floor,
            'preferred_building' => $this->preferred_building,
            'assignment' => [
                'kind' => $kind->value,
                'recommended' => ['value' => $recommended->value, 'label' => $recommended->label()],
            ],
            'purpose' => $this->purpose,
            'booking_source' => $this->booking_source,
            'booking_date' => $this->booking_date?->toDateString(),
            'internal_notes' => $this->internal_notes,
            'special_requests' => $this->special_requests,
            'pre_arrival' => [
                'room_blocked' => (bool) $this->pre_arrival_room_blocked,
                'registration_prepared' => (bool) $this->pre_arrival_registration_prepared,
            ],
            'tax_exemption_reference' => $this->tax_exemption_reference,
            'check_in_record' => $this->whenLoaded('checkInRecord', fn () => $this->checkInRecord ? [
                'checked_in_at' => $this->checkInRecord->checked_in_at,
                'identity_type' => $this->checkInRecord->identity_type,
                'identity_reference' => $this->checkInRecord->identity_reference,
                'identity_verified' => $this->checkInRecord->identity_verified,
                'key_issued' => $this->checkInRecord->key_issued,
            ] : null),
            'checked_out_at' => $this->whenLoaded('checkOutRecord', fn () => $this->checkOutRecord?->checked_out_at),
            'wake_up_calls' => $this->whenLoaded('wakeUpCalls', fn () => $this->wakeUpCalls->sortBy(['call_date', 'call_time'])->values()->map(fn ($call) => [
                'id' => $call->id,
                'date' => $call->call_date->toDateString(),
                'time' => substr((string) $call->call_time, 0, 5),
                'note' => $call->note,
                'status' => $call->status,
            ])),
            'room_transfers' => $this->whenLoaded('roomTransfers', fn () => $this->roomTransfers->sortBy('transferred_at')->values()->map(fn ($transfer) => [
                'from_room' => $transfer->fromRoom?->number,
                'to_room' => $transfer->toRoom?->number,
                'date' => $transfer->transferred_at?->toDateString(),
                'reason' => $transfer->reason,
            ])),
            // The individual reservation card (Fig. 2.1).
            'guest_type' => $this->guest_type?->value,
            'booker' => ['name' => $this->booker_name, 'phone' => $this->booker_phone],
            'flight' => ['number' => $this->flight_number, 'origin' => $this->flight_origin],
            'upgrade' => $this->upgradedFrom ? ['from' => $this->upgradedFrom->name, 'charged' => (bool) $this->upgrade_charged] : null,
            'group_reference' => $this->group_reference,
            'transport' => ['mode' => $this->transport_mode?->value, 'details' => $this->transport_details, 'flight_number' => $this->flight_number, 'flight_origin' => $this->flight_origin],
            'guaranteed_by' => $this->guaranteed_by,
            'guarantee_account_number' => $this->guarantee_account_number,
            'discount' => (float) $this->discount_amount > 0 || $this->discount_type !== null ? [
                'type' => $this->discount_type,
                'value' => $this->discount_value,
                'amount' => $this->discount_amount,
                'reason' => $this->discount_reason,
            ] : null,
            'entered_by' => $this->whenLoaded('enteredBy', fn () => $this->enteredBy?->name),
            'approved_by' => $this->whenLoaded('approvedBy', fn () => $this->approvedBy?->name),
            'approved_at' => $this->approved_at,
            'changes' => $this->whenLoaded('amendments', fn () => $this->amendments->map(fn ($change) => [
                'type' => $change->type->value,
                'detail' => $change->detail,
                'noted_by' => $change->notedBy?->name,
                'noted_at' => $change->noted_at?->toIso8601String(),
            ])->values()),
            'guest_messages' => $this->whenLoaded('guestMessages', fn () => $this->guestMessages->map(fn ($message) => GuestMessageController::present($message))->values()),
            'cancelled_at' => $this->cancelled_at,
            'cancellation_reason' => $this->cancellation_reason,
            'folios' => FolioResource::collection($this->whenLoaded('folios')),
        ];
    }
}
