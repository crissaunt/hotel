<?php

namespace App\Http\Controllers\Api;

use App\Actions\Cashiering\RecordPettyExpense;
use App\Exceptions\FrontOfficeRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\StorePettyExpenseRequest;
use App\Http\Requests\VoidPettyExpenseRequest;
use App\Http\Resources\PettyExpenseResource;
use App\Models\PettyExpense;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PettyExpenseController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate(['expense_date' => ['nullable', 'date']]);

        return PettyExpenseResource::collection(PettyExpense::query()
            ->with('cashier')
            ->when($request->date('expense_date'), fn ($query, $date) => $query->whereDate('expense_date', $date))
            ->latest('recorded_at')->latest('id')
            ->paginate(50));
    }

    public function store(StorePettyExpenseRequest $request, RecordPettyExpense $recordExpense): JsonResponse
    {
        $expense = $recordExpense->handle($request->validated(), $request->user());

        return (new PettyExpenseResource($expense->load('cashier')))->response()->setStatusCode(201);
    }

    /** Voids an expense but keeps it on record with the reason. */
    public function void(VoidPettyExpenseRequest $request, PettyExpense $pettyExpense): PettyExpenseResource
    {
        if ($pettyExpense->status !== 'Recorded') {
            throw new FrontOfficeRuleException('This expense is already voided.');
        }
        if ($pettyExpense->tillSession?->status->value === 'Closed') {
            throw new FrontOfficeRuleException('The till this expense came out of is closed. Record a correcting entry instead.');
        }
        $pettyExpense->update(['status' => 'Voided', 'void_reason' => $request->validated('reason'), 'voided_at' => now()]);

        return new PettyExpenseResource($pettyExpense->load('cashier'));
    }
}
