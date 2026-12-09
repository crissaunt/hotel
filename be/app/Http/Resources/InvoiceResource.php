<?php

namespace App\Http\Resources;

use App\Models\Invoice;
use App\Services\Reports\CityLedgerReport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Invoice */
class InvoiceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $asOf = $request->attributes->get('business_date', now());

        return [
            'id' => $this->id,
            'invoice_number' => $this->invoice_number,
            'reservation_id' => $this->reservation_id,
            'bill_to_name' => $this->bill_to_name,
            'status' => $this->status->value,
            'issue_date' => $this->issue_date?->toDateString(),
            'due_date' => $this->due_date?->toDateString(),
            'is_overdue' => $this->due_date?->isBefore($asOf) && $this->balance() > 0,
            'aging_bucket' => $this->issue_date ? CityLedgerReport::bucketFor($this->resource, $asOf) : null,
            'total_amount' => $this->total_amount,
            'amount_paid' => $this->amount_paid,
            'balance' => number_format($this->balance(), 2, '.', ''),
            'statement_sent_at' => $this->statement_sent_at,
        ];
    }
}
