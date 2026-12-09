<?php

namespace App\Http\Requests;

use App\Models\Company;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCompanyRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'account_type' => ['nullable', Rule::in(Company::ACCOUNT_TYPES)],
            // Editing keeps the account's own registration number.
            'registration_number' => ['nullable', 'string', 'max:100', Rule::unique('companies', 'registration_number')->ignore($this->route('company'))],
            'iata_number' => ['nullable', 'string', 'max:20'],
            'commission_rate' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'is_active' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'billing_address' => ['nullable', 'string', 'max:1000'],
            'billing_contact' => ['nullable', 'string', 'max:255'],
        ];
    }
}
