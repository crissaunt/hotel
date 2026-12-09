<?php

namespace App\Actions\Folios;

use App\Enums\FolioEntryStatus;
use App\Enums\ReservationStatus;
use App\Exceptions\FrontOfficeRuleException;
use App\Models\Folio;
use App\Models\FolioEntry;
use App\Models\User;
use App\Services\BusinessDate;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class MoveFolioEntry
{
    public function __construct(private BusinessDate $businessDate) {}

    /**
     * Moves a line to another folio: the other window of the same stay, or another in-house guest's bill.
     * With an amount, only that part moves and the rest stays as a new line on the original folio (a split).
     */
    public function handle(FolioEntry $entry, Folio $target, ?string $amount, string $reason, User $user): FolioEntry
    {
        if (! $entry->status->isActive()) {
            throw new FrontOfficeRuleException("This line is {$entry->status->value} and cannot be moved.");
        }
        if ($target->is($entry->folio)) {
            throw new FrontOfficeRuleException('Choose a different folio to move the line to.');
        }
        if ($target->status === 'Closed' || $target->reservation->status !== ReservationStatus::InHouse) {
            throw new FrontOfficeRuleException('Lines can only be moved to an open folio of a guest who is in house.');
        }

        $original = Money::cents($entry->amount);
        $moving = $amount === null ? $original : Money::cents($amount);
        if ($moving <= 0 || $moving > $original) {
            throw new FrontOfficeRuleException('The amount to move must be more than zero and no more than the line.');
        }

        return DB::transaction(function () use ($entry, $target, $moving, $original, $reason, $user) {
            $copy = fn (int $cents, string $suffix) => [
                'entry_type' => $entry->entry_type,
                'status' => FolioEntryStatus::Posted,
                'description' => "{$entry->description} · {$suffix}",
                'category' => $entry->category,
                'outlet' => $entry->outlet,
                'reference' => $entry->reference,
                'amount' => Money::format($cents),
                'currency' => $entry->currency,
                'entry_date' => $this->businessDate->today(),
                'posted_at' => now(),
                'posted_by' => $user->id,
                'moved_from_entry_id' => $entry->id,
            ];

            $moved = $target->entries()->create($copy($moving, 'moved'));
            if ($moving < $original) {
                $entry->folio->entries()->create($copy($original - $moving, 'split balance'));
            }
            $entry->update([
                'status' => FolioEntryStatus::Moved,
                'original_amount' => $entry->amount,
                'moved_to_entry_id' => $moved->id,
                'void_reason' => $reason,
            ]);

            return $moved;
        });
    }
}
