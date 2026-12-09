<?php

namespace App\Http\Requests;

use App\Enums\GuestServiceRequest;
use App\Enums\HousekeepingStatus;
use App\Enums\Occupancy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRoomRequest extends FormRequest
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
            'housekeeping_status' => ['sometimes', Rule::enum(HousekeepingStatus::class)],
            'housekeeping_occupancy' => ['sometimes', Rule::enum(Occupancy::class)],
            'is_out_of_service' => ['sometimes', 'boolean'],
            'service_request' => ['sometimes', 'nullable', Rule::enum(GuestServiceRequest::class)],
            'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }
}
