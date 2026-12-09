<?php

namespace App\Http\Resources;

use App\Models\Folio;
use App\Services\FolioCalculator;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Folio */
class FolioResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reservation_id' => $this->reservation_id,
            'window' => $this->window->value,
            'payer' => $this->name,
            'status' => $this->status,
            'summary' => app(FolioCalculator::class)->summarize($this->resource),
            'entries' => FolioEntryResource::collection($this->whenLoaded('entries')),
            'payments' => PaymentResource::collection($this->whenLoaded('payments')),
        ];
    }
}
