<?php

namespace App\Http\Resources;

use App\Models\PettyExpense;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PettyExpense */
class PettyExpenseResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'till_session_id' => $this->till_session_id,
            'category' => $this->category,
            'description' => $this->description,
            'payee' => $this->payee,
            'method' => $this->method->value,
            'amount' => $this->amount,
            'expense_date' => $this->expense_date->toDateString(),
            'status' => $this->status,
            'void_reason' => $this->void_reason,
            'cashier' => $this->whenLoaded('cashier', fn () => $this->cashier?->name),
            'recorded_at' => $this->recorded_at,
        ];
    }
}
