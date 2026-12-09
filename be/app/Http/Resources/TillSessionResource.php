<?php

namespace App\Http\Resources;

use App\Enums\TillStatus;
use App\Models\TillSession;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin TillSession */
class TillSessionResource extends JsonResource
{
    /**
     * Expected cash is withheld until the till is closed, so the cashier's count is blind.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $closed = $this->status === TillStatus::Closed;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'shift' => $this->shift?->value,
            'business_date' => $this->business_date->toDateString(),
            'status' => $this->status->value,
            'opened_by' => $this->whenLoaded('openedBy', fn () => $this->openedBy?->name),
            'opened_at' => $this->opened_at,
            'opening_amount' => $this->opening_amount,
            'closing_amount' => $this->closing_amount,
            'expected_amount' => $this->when($closed, $this->expected_amount),
            'variance' => $this->when($closed, $this->variance),
            'variance_note' => $this->variance_note,
            'closed_by' => $this->whenLoaded('closedBy', fn () => $this->closedBy?->name),
            'closed_at' => $this->closed_at,
        ];
    }
}
