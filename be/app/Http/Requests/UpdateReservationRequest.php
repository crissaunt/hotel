<?php

namespace App\Http\Requests;

use App\Enums\GuestTitle;
use App\Enums\GuestType;
use App\Enums\PaymentGuarantee;
use App\Enums\TransportMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateReservationRequest extends FormRequest
{
    /**
     * Permission is checked by the route's `can:` middleware.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'arrival_time' => ['sometimes', 'nullable', 'date_format:H:i'],
            'adults' => ['sometimes', 'integer', 'min:1', 'max:10'],
            'children' => ['sometimes', 'integer', 'min:0', 'max:10'],
            'payment_guarantee' => ['sometimes', 'nullable', Rule::enum(PaymentGuarantee::class)],
            'guarantee_reference' => ['sometimes', 'nullable', 'string', 'max:100'],
            'balance_on_account_approved' => ['sometimes', 'boolean'],
            'internal_notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'special_requests' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'pre_arrival_room_blocked' => ['sometimes', 'boolean'],
            'pre_arrival_registration_prepared' => ['sometimes', 'boolean'],
            'purpose' => ['sometimes', 'nullable', 'string', 'max:50'],
            'is_tax_exempt' => ['sometimes', 'boolean'],
            'tax_exemption_reference' => ['sometimes', 'nullable', 'string', 'max:100'],
            'is_vip' => ['sometimes', 'boolean'],
            'preferred_floor' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:200'],
            'preferred_building' => ['sometimes', 'nullable', 'string', 'max:50'],
            'check_in' => ['required_with:check_out', 'date'],
            'check_out' => ['required_with:check_in', 'date', 'after:check_in'],
            'guest' => ['sometimes', 'array'],
            'guest.title' => ['sometimes', 'nullable', Rule::enum(GuestTitle::class)],
            'guest.first_name' => ['sometimes', 'required', 'string', 'max:100'],
            'guest.middle_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'guest.last_name' => ['sometimes', 'required', 'string', 'max:100'],
            'guest.email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'guest.phone' => ['sometimes', 'required', 'string', 'max:50'],
            'guest.landline' => ['sometimes', 'nullable', 'string', 'max:50'],
            'guest.nationality' => ['sometimes', 'required', 'string', 'max:100'],
            'guest.is_foreign' => ['sometimes', 'nullable', 'boolean'],
            'guest.country_of_origin' => ['required_if:guest.is_foreign,true', 'nullable', 'string', 'max:100'],
            'guest.passport_number' => ['required_if:guest.is_foreign,true', 'nullable', 'string', 'max:50'],
            'guest.passport_issued_at' => ['required_if:guest.is_foreign,true', 'nullable', 'date'],
            'guest.next_destination' => ['required_if:guest.is_foreign,true', 'nullable', 'string', 'max:100'],
            'guest.address' => ['sometimes', 'nullable', 'string', 'max:500'],
            'guest_type' => ['sometimes', 'nullable', Rule::enum(GuestType::class)],
            'booker_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'booker_phone' => ['sometimes', 'nullable', 'string', 'max:50'],
            'flight_number' => ['sometimes', 'nullable', 'string', 'max:20'],
            'flight_origin' => ['sometimes', 'nullable', 'string', 'max:100'],
            'transport_mode' => ['sometimes', 'nullable', Rule::enum(TransportMode::class)],
            'transport_details' => ['sometimes', 'nullable', 'string', 'max:150'],
            'guaranteed_by' => ['sometimes', 'nullable', Rule::in(['Company', 'Individual']), 'prohibited_if:payment_guarantee,Not required'],
            'guarantee_account_number' => ['sometimes', 'nullable', 'string', 'max:50', 'prohibited_if:payment_guarantee,Not required'],
            'discount_type' => ['sometimes', 'nullable', Rule::in(['Fixed', 'Percentage'])],
            'discount_value' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:9999999'],
            'discount_amount' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:9999999'],
            'discount_reason' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
