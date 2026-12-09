<?php

namespace App\Actions\Folios;

use App\Enums\FolioEntryStatus;
use App\Exceptions\FrontOfficeRuleException;
use App\Models\FolioEntry;

class VoidFolioEntry
{
    /** Cancels a posted line. The line stays on the folio, marked Voided with the reason, so the history is complete. */
    public function handle(FolioEntry $entry, string $reason): FolioEntry
    {
        if (! $entry->status->isActive()) {
            throw new FrontOfficeRuleException("This line is already {$entry->status->value}.");
        }
        if ($entry->folio->status === 'Closed') {
            throw new FrontOfficeRuleException('The folio is closed. Adjust a closed bill through the company invoice instead.');
        }

        $entry->update([
            'status' => FolioEntryStatus::Voided,
            'void_reason' => $reason,
            'voided_at' => now(),
        ]);

        return $entry;
    }
}
