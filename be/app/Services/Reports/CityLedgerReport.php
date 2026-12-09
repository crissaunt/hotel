<?php

namespace App\Services\Reports;

use App\Models\Company;
use App\Models\Invoice;
use App\Support\Money;
use Carbon\CarbonInterface;

/** What each company owes, aged by how long each invoice has been open. */
class CityLedgerReport
{
    public const BUCKETS = ['0-30', '31-60', '61-90', '90+'];

    public static function bucketFor(Invoice $invoice, CarbonInterface $asOf): string
    {
        $days = (int) $invoice->issue_date->diffInDays($asOf, false);

        return match (true) {
            $days <= 30 => '0-30',
            $days <= 60 => '31-60',
            $days <= 90 => '61-90',
            default => '90+',
        };
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function summary(CarbonInterface $asOf): array
    {
        return Company::query()
            ->whereHas('invoices', fn ($query) => $query->open())
            ->with(['invoices' => fn ($query) => $query->open()])
            ->orderBy('name')
            ->get()
            ->map(function (Company $company) use ($asOf) {
                $aging = array_fill_keys(self::BUCKETS, 0);
                foreach ($company->invoices as $invoice) {
                    $aging[self::bucketFor($invoice, $asOf)] += Money::cents($invoice->balance());
                }

                return [
                    'company_id' => $company->id,
                    'company' => $company->name,
                    'open_invoices' => $company->invoices->count(),
                    'overdue_invoices' => $company->invoices->filter(fn (Invoice $invoice) => $invoice->due_date?->isBefore($asOf))->count(),
                    'aging' => array_map(fn (int $cents) => Money::format($cents), $aging),
                    'outstanding' => Money::format(array_sum($aging)),
                ];
            })->values()->all();
    }
}
