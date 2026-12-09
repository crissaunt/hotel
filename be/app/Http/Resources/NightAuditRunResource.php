<?php

namespace App\Http\Resources;

use App\Models\NightAuditRun;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin NightAuditRun */
class NightAuditRunResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'business_date' => $this->business_date->toDateString(),
            'next_business_date' => $this->next_business_date->toDateString(),
            'room_charges' => $this->room_charges,
            'other_charges' => $this->other_charges,
            'policy_fees' => $this->policy_fees,
            'tax_amount' => $this->tax_amount,
            'payments' => $this->payments,
            'currency' => $this->currency,
            'checklist' => $this->checklist,
            'no_shows' => $this->whenLoaded('noShows', fn () => $this->noShows->map->only(['reservation_id', 'confirmation_number', 'guest_name'])),
            'completed_by' => $this->whenLoaded('completedBy', fn () => $this->completedBy?->name),
            'completed_at' => $this->completed_at,
        ];
    }
}
