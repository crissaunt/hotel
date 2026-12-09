<?php

namespace App\Http\Requests;

use App\Enums\BillingType;
use App\Enums\GuestTitle;
use App\Enums\GuestType;
use App\Enums\PaymentGuarantee;
use App\Enums\ReservationStatus;
use App\Enums\TransportMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreReservationRequest extends FormRequest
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
            'guest_id' => ['required_without:guest', 'nullable', 'integer', 'exists:guests,id'],
            'guest' => ['required_without:guest_id', 'array'],
            'guest.title' => ['nullable', Rule::enum(GuestTitle::class)],
            'guest.first_name' => ['required_with:guest', 'string', 'max:100'],
            'guest.middle_name' => ['nullable', 'string', 'max:100'],
            'guest.last_name' => ['required_with:guest', 'string', 'max:100'],
            'guest.email' => ['nullable', 'email', 'max:255'],
            // Needed for a new guest's details; a booking for an existing profile (guest_id) already has them.
            'guest.phone' => ['required_with:guest', 'string', 'max:50'],
            'guest.landline' => ['nullable', 'string', 'max:50'],
            'guest.nationality' => ['required_with:guest', 'string', 'max:100'],
            'guest.is_foreign' => ['nullable', 'boolean'],
            'guest.country_of_origin' => ['required_if:guest.is_foreign,true', 'nullable', 'string', 'max:100'],
            'guest.passport_number' => ['required_if:guest.is_foreign,true', 'nullable', 'string', 'max:50'],
            'guest.passport_issued_at' => ['required_if:guest.is_foreign,true', 'nullable', 'date'],
            'guest.next_destination' => ['required_if:guest.is_foreign,true', 'nullable', 'string', 'max:100'],
            'guest.address' => ['nullable', 'string', 'max:500'],
            'guest_type' => ['nullable', Rule::enum(GuestType::class)],
            'booker_name' => ['nullable', 'string', 'max:255'],
            'booker_phone' => ['nullable', 'string', 'max:50'],
            'flight_number' => ['nullable', 'string', 'max:20'],
            'flight_origin' => ['nullable', 'string', 'max:100'],
            'transport_mode' => ['nullable', Rule::enum(TransportMode::class)],
            'transport_details' => ['nullable', 'string', 'max:150'],
            'guaranteed_by' => ['nullable', Rule::in(['Company', 'Individual']), 'prohibited_if:payment_guarantee,Not required'],
            'guarantee_account_number' => ['nullable', 'string', 'max:50', 'prohibited_if:payment_guarantee,Not required'],
            'discount_type' => ['nullable', Rule::in(['Fixed', 'Percentage'])],
            'discount_value' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'discount_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'discount_reason' => ['nullable', 'string', 'max:255'],
            'room_type_id' => ['required', 'integer', 'exists:room_types,id'],
            'room_id' => ['nullable', 'integer', 'exists:rooms,id'],
            'assignment_method' => ['nullable', Rule::in(['Automatic', 'Manual', 'Later'])],
            'is_vip' => ['nullable', 'boolean'],
            'preferred_floor' => ['nullable', 'integer', 'min:0', 'max:200'],
            'preferred_building' => ['nullable', 'string', 'max:50'],
            'check_in' => ['required', 'date'],
            'check_out' => ['required', 'date', 'after:check_in'],
            'arrival_time' => ['nullable', 'date_format:H:i'],
            'adults' => ['nullable', 'integer', 'min:1', 'max:10'],
            'children' => ['nullable', 'integer', 'min:0', 'max:10'],
            'nightly_rate' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            // Rate plan code, e.g. BAR (room only), BB, HB, FB. It decides the meals included and, when no rate is given, the price.
            'rate_plan_code' => ['nullable', 'string', 'exists:rate_plans,code'],
            'nightly_rates' => ['nullable', 'array'],
            'nightly_rates.*.date' => ['required', 'date'],
            'nightly_rates.*.amount' => ['required', 'numeric', 'min:0'],
            'status' => ['nullable', Rule::in([ReservationStatus::Pending->value, ReservationStatus::Confirmed->value, ReservationStatus::Waitlisted->value])],
            'upgraded_from_room_type_id' => ['nullable', 'integer', 'exists:room_types,id'],
            'upgrade_charged' => ['nullable', 'boolean', 'required_with:upgraded_from_room_type_id'],
            'group_reference' => ['nullable', 'string', 'max:50'],
            'billing_type' => ['nullable', Rule::enum(BillingType::class)],
            'company_id' => ['required_if:billing_type,Company', 'nullable', 'integer', 'exists:companies,id'],
            'billing_name' => ['required_if:billing_type,Third party', 'nullable', 'string', 'max:255'],
            'payment_guarantee' => ['nullable', Rule::enum(PaymentGuarantee::class)],
            'guarantee_reference' => ['nullable', 'string', 'max:100'],
            'is_tax_exempt' => ['nullable', 'boolean'],
            'tax_exemption_reference' => ['required_if_accepted:is_tax_exempt', 'nullable', 'string', 'max:100'],
            'routing' => ['nullable', 'array'],
            'routing.*' => ['in:A,B'],
            'purpose' => ['nullable', 'string', 'max:50'],
            'booking_source' => ['nullable', 'string', 'max:50'],
            'internal_notes' => ['nullable', 'string', 'max:2000'],
            'special_requests' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
