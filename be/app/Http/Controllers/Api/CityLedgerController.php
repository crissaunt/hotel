<?php

namespace App\Http\Controllers\Api;

use App\Actions\CityLedger\ApplyCompanyPayment;
use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Http\Requests\CompanyPaymentRequest;
use App\Http\Resources\InvoiceResource;
use App\Http\Resources\PaymentResource;
use App\Models\Company;
use App\Models\Invoice;
use App\Services\BusinessDate;
use App\Services\Reports\CityLedgerReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CityLedgerController extends Controller
{
    public function __construct(private BusinessDate $businessDate) {}

    /** Every company that owes money, with its balance aged 0-30, 31-60, 61-90 and 90+ days. */
    public function index(CityLedgerReport $report): JsonResponse
    {
        return response()->json(['data' => $report->summary($this->businessDate->today())]);
    }

    public function show(Request $request, Company $company): JsonResponse
    {
        $request->attributes->set('business_date', $this->businessDate->today());
        $invoices = $company->invoices()->orderBy('issue_date')->orderBy('id')->get();

        return response()->json([
            'company' => ['id' => $company->id, 'name' => $company->name],
            'invoices' => InvoiceResource::collection($invoices)->resolve($request),
            'outstanding' => number_format($invoices->sum(fn (Invoice $invoice) => $invoice->status->value === 'Open' ? $invoice->balance() : 0), 2, '.', ''),
        ]);
    }

    /** One payment from the company, applied to its oldest open invoices first. */
    public function pay(CompanyPaymentRequest $request, Company $company, ApplyCompanyPayment $applyPayment): JsonResponse
    {
        $payments = $applyPayment->handle(
            $company,
            PaymentMethod::from($request->validated('method')),
            (string) $request->validated('amount'),
            $request->validated('reference'),
            $request->user(),
        );

        return response()->json(['data' => PaymentResource::collection($payments)->resolve()], 201);
    }

    public function statementSent(Request $request, Invoice $invoice): InvoiceResource
    {
        $invoice->update(['statement_sent_at' => now()]);
        $request->attributes->set('business_date', $this->businessDate->today());

        return new InvoiceResource($invoice);
    }
}
