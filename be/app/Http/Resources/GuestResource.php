<?php

namespace App\Http\Resources;

use App\Models\Guest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

/** @mixin Guest */
class GuestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        // Only staff who edit profiles see an ID number in full; everyone else sees its last four characters.
        $idNumber = $this->id_number && ! Gate::allows('manage-guests') ? '••••'.substr($this->id_number, -4) : $this->id_number;

        return [
            'id' => $this->id,
            'title' => $this->title,
            'landline' => $this->landline,
            'is_foreign' => (bool) $this->is_foreign,
            'country_of_origin' => $this->country_of_origin,
            'passport_number' => $this->passport_number,
            'passport_issued_at' => $this->passport_issued_at?->toDateString(),
            'next_destination' => $this->next_destination,
            'first_name' => $this->first_name,
            'middle_name' => $this->middle_name,
            'last_name' => $this->last_name,
            'full_name' => $this->full_name,
            'email' => $this->email,
            'phone' => $this->phone,
            'nationality' => $this->nationality,
            'address' => $this->address,
            'date_of_birth' => $this->date_of_birth?->toDateString(),
            'notes' => $this->notes,
            'vip_level' => $this->vip_level,
            'vip_note' => $this->vip_note,
            'id_type' => $this->id_type,
            'id_number' => $idNumber,
            'id_expires_on' => $this->id_expires_on?->toDateString(),
            'restriction' => $this->restriction ? [
                'kind' => $this->restriction,
                'reason' => $this->restriction_reason,
                'by' => $this->whenLoaded('restrictedBy', fn () => $this->restrictedBy?->name),
                'at' => $this->restricted_at?->toIso8601String(),
            ] : null,
            'preferences' => $this->whenLoaded('preferences', fn () => $this->preferences->map(fn ($preference) => [
                'id' => $preference->id, 'category' => $preference->category, 'preference' => $preference->preference, 'scope' => $preference->scope, 'status' => $preference->status,
            ])->values()),
            'visits' => $this->when(isset($this->visits), fn () => (int) $this->visits),
            'bookings' => $this->when(isset($this->bookings), fn () => (int) $this->bookings),
            'last_stay' => $this->when(isset($this->last_stay), fn () => $this->last_stay ? substr((string) $this->last_stay, 0, 10) : null),
            'created_at' => $this->created_at?->toDateString(),
        ];
    }
}
