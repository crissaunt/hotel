<?php

namespace App\Http\Requests;

use App\Enums\GuestTitle;
use App\Models\Guest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateGuestRequest extends FormRequest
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
            'title' => ['sometimes', 'nullable', Rule::enum(GuestTitle::class)],
            'first_name' => ['sometimes', 'required', 'string', 'max:100'],
            'middle_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'last_name' => ['sometimes', 'required', 'string', 'max:100'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:50'],
            'landline' => ['sometimes', 'nullable', 'string', 'max:50'],
            'nationality' => ['sometimes', 'nullable', 'string', 'max:100'],
            'address' => ['sometimes', 'nullable', 'string', 'max:500'],
            'date_of_birth' => ['sometimes', 'nullable', 'date', 'before:today'],
            'is_foreign' => ['sometimes', 'boolean'],
            'country_of_origin' => ['sometimes', 'nullable', 'string', 'max:100'],
            'passport_number' => ['sometimes', 'nullable', 'string', 'max:50'],
            'passport_issued_at' => ['sometimes', 'nullable', 'date'],
            'next_destination' => ['sometimes', 'nullable', 'string', 'max:100'],
            'id_type' => ['sometimes', 'nullable', Rule::in(Guest::ID_TYPES)],
            'id_number' => ['sometimes', 'nullable', 'required_with:id_type', 'string', 'max:60'],
            'id_expires_on' => ['sometimes', 'nullable', 'date'],
            'vip_level' => ['sometimes', 'nullable', Rule::in(Guest::VIP_LEVELS)],
            'vip_note' => ['sometimes', 'nullable', 'string', 'max:255'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
