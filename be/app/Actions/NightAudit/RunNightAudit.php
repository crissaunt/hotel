<?php

namespace App\Actions\NightAudit;

use App\Enums\ChargeCategory;
use App\Enums\FolioEntryStatus;
use App\Enums\FolioEntryType;
use App\Enums\ReservationStatus;
use App\Exceptions\FrontOfficeRuleException;
use App\Models\FolioEntry;
use App\Models\NightAuditRun;
use App\Models\Payment;
use App\Models\PropertySetting;
use App\Models\Reservation;
use App\Models\User;
use App\Services\NightAuditChecklist;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class RunNightAudit
{
    public function __construct(private NightAuditChecklist $checklist) {}

    /** Today's calendar date in the hotel's timezone. */
    private function today(): string
    {
        return now()->toDateString();
    }

    /**
     * Closes the business date: posts tonight's room charge to every stay continuing past today at that night's rate,
     * totals the day exactly as the folios tax it, records the checklist, and advances the business date.
     * Refuses while any blocking checklist step is open, can run only once per date,
     * and never closes a business date that has not started yet on the calendar.
     */
    public function handle(User $user): NightAuditRun
    {
        return DB::transaction(function () use ($user) {
            $settings = PropertySetting::query()->lockForUpdate()->firstOrFail();
            $date = $settings->business_date;

            if (NightAuditRun::query()->whereDate('business_date', $date)->exists()) {
                throw new FrontOfficeRuleException("{$date->toDateString()} has already been closed.");
            }
            if ($date->toDateString() > $this->today()) {
                throw new FrontOfficeRuleException("The business date {$date->toDateString()} is ahead of today ({$this->today()}). Night audit for {$date->toDateString()} can run on or after that date.");
            }
            $blocking = $this->checklist->blockingSteps();
            if ($blocking !== []) {
                throw new FrontOfficeRuleException('Finish the night audit checklist first.', ['blocking' => array_column($blocking, 'title')]);
            }
            $checklist = array_map(fn (array $step) => ['step' => $step['title'], 'result' => $step['done'] ? 'Done' : count($step['items']).' reviewed'], $this->checklist->steps());

            $roomCents = 0;
            $stays = Reservation::query()->inHouse()->whereDate('check_out', '>', $date)->with('reservationRooms.nightlyRates')->get();
            foreach ($stays as $stay) {
                foreach ($stay->reservationRooms as $reservationRoom) {
                    $reference = "NA-{$date->toDateString()}-{$reservationRoom->id}";
                    $folio = $stay->folioFor($stay->windowFor(ChargeCategory::Room));
                    if ($folio->entries()->where('reference', $reference)->exists()) {
                        continue;
                    }
                    $amount = Money::cents($reservationRoom->rateFor($date));
                    $folio->entries()->create([
                        'entry_type' => FolioEntryType::Room,
                        'status' => FolioEntryStatus::Posted,
                        'description' => 'Room charge · night of '.$date->format('d M Y'),
                        'category' => ChargeCategory::Room,
                        'reference' => $reference,
                        'amount' => Money::format($amount),
                        'currency' => $stay->currency,
                        'entry_date' => $date,
                        'posted_at' => now(),
                        'posted_by' => $user->id,
                    ]);
                    $roomCents += $amount;
                }
            }

            $dayEntries = FolioEntry::query()->with('folio.reservation')->active()->whereDate('entry_date', $date)->get();
            $taxCents = $dayEntries->groupBy('folio_id')->sum(function ($entries) use ($settings) {
                $reservation = $entries->first()->folio->reservation;

                return $reservation->is_tax_exempt ? 0 : Money::tax($entries->sum(fn ($entry) => Money::cents($entry->amount)), $settings->vat_rate);
            });
            $otherCents = $dayEntries->whereIn('entry_type', [FolioEntryType::Charge, FolioEntryType::Discount])->sum(fn ($entry) => Money::cents($entry->amount));
            $feeCents = $dayEntries->where('entry_type', FolioEntryType::Fee)->sum(fn ($entry) => Money::cents($entry->amount));
            // Payments belong to the business day they were taken in: everything since the previous close.
            $previousClose = NightAuditRun::query()->latest('completed_at')->value('completed_at');
            $paymentCents = Payment::query()->posted()
                ->when($previousClose, fn ($query) => $query->where('received_at', '>', $previousClose))
                ->get()->sum(fn ($payment) => Money::cents($payment->amount));

            $run = NightAuditRun::query()->create([
                'business_date' => $date,
                'next_business_date' => $date->addDay(),
                'completed_by' => $user->id,
                'room_charges' => Money::format($roomCents),
                'other_charges' => Money::format($otherCents),
                'policy_fees' => Money::format($feeCents),
                'tax_amount' => Money::format($taxCents),
                'payments' => Money::format($paymentCents),
                'checklist' => $checklist,
                'currency' => $settings->currency,
                'completed_at' => now(),
            ]);
            Reservation::query()->with('leadGuest')->where('status', ReservationStatus::NoShow)->whereDate('check_in', $date)->get()
                ->each(fn (Reservation $noShow) => $run->noShows()->create([
                    'reservation_id' => $noShow->id,
                    'confirmation_number' => $noShow->confirmation_number,
                    'guest_name' => $noShow->guestName(),
                ]));

            $settings->update(['business_date' => $date->addDay()]);

            return $run->load('noShows');
        });
    }
}
