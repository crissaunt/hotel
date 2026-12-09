<?php

namespace App\Actions\Cashiering;

use App\Enums\PaymentMethod;
use App\Models\PettyExpense;
use App\Models\User;
use App\Services\BusinessDate;
use App\Services\CashDrawer;

class RecordPettyExpense
{
    public function __construct(private CashDrawer $drawer, private BusinessDate $businessDate) {}

    /**
     * @param  array{category: string, description: string, payee: string, method: string, amount: numeric-string, reference?: string|null, notes?: string|null}  $data
     */
    public function handle(array $data, User $user): PettyExpense
    {
        $method = PaymentMethod::from($data['method']);
        $till = $this->drawer->tillForMovement($user, $method);

        return PettyExpense::query()->create([
            ...$data,
            'reference' => $data['reference'] ?? null,
            'method' => $method,
            'till_session_id' => $till?->id,
            'cashier_id' => $user->id,
            'expense_date' => $this->businessDate->today(),
            'status' => 'Recorded',
            'recorded_at' => now(),
        ]);
    }
}
