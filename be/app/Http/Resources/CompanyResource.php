<?php

namespace App\Http\Resources;

use App\Models\Company;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Company */
class CompanyResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'account_type' => $this->account_type ?? 'Company',
            'registration_number' => $this->registration_number,
            'iata_number' => $this->iata_number,
            'commission_rate' => $this->commission_rate,
            'email' => $this->email,
            'phone' => $this->phone,
            'billing_address' => $this->billing_address,
            'billing_contact' => $this->billing_contact,
            'is_active' => $this->is_active,
            'notes' => $this->notes,
            'bookings' => $this->when(isset($this->bookings), fn () => (int) $this->bookings),
            'last_stay' => $this->when(isset($this->last_stay), fn () => $this->last_stay ? substr((string) $this->last_stay, 0, 10) : null),
        ];
    }
}
