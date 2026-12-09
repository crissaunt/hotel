<?php

namespace App\Http\Requests;

use App\Enums\PaymentGuarantee;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CheckInRequest extends FormRequest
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
            'identity_type' => ['required', 'in:Passport,National ID,Driver’s license,Other'],
            'identity_reference' => ['nullable', 'string', 'max:100'],
            'identity_verified' => ['required', 'boolean'],
            'key_issued' => ['required', 'boolean'],
            'payment_guarantee' => ['required', Rule::enum(PaymentGuarantee::class)],
            'guarantee_reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
