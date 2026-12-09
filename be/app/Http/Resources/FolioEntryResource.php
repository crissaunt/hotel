<?php

namespace App\Http\Resources;

use App\Models\FolioEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin FolioEntry */
class FolioEntryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'folio_id' => $this->folio_id,
            'type' => $this->entry_type->value,
            'status' => $this->status->value,
            'description' => $this->description,
            'category' => $this->category?->value,
            'reference' => $this->reference,
            'amount' => $this->amount,
            'original_amount' => $this->original_amount,
            'entry_date' => $this->entry_date->toDateString(),
            'posted_at' => $this->posted_at,
            'void_reason' => $this->void_reason,
            'moved_to_entry_id' => $this->moved_to_entry_id,
            'moved_from_entry_id' => $this->moved_from_entry_id,
        ];
    }
}
