<?php

namespace App\Http\Resources;

use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Payment */
class PaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'receipt_number' => $this->receipt_number,
            'folio_id' => $this->folio_id,
            'invoice_id' => $this->invoice_id,
            'till_session_id' => $this->till_session_id,
            'method' => $this->method->value,
            'amount' => $this->amount,
            'reference' => $this->reference,
            'corporate_batch_reference' => $this->corporate_batch_reference,
            'received_by' => $this->whenLoaded('receivedBy', fn () => $this->receivedBy?->name),
            'received_at' => $this->received_at,
            'status' => $this->status,
        ];
    }
}
