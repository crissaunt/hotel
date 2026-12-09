<?php

namespace App\Enums;

/** Life of a folio line. Voided and moved lines stay on the folio for the audit trail. */
enum FolioEntryStatus: string
{
    case Posted = 'Posted';
    case Voided = 'Voided';
    case Moved = 'Moved';

    public function isActive(): bool
    {
        return $this === self::Posted;
    }
}
