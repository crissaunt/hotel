<?php

namespace App\Models;

use App\Enums\ChargeCategory;
use App\Enums\FolioEntryStatus;
use App\Enums\FolioEntryType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A line on a folio. Lines are never deleted: voided and moved lines stay for the audit trail. */
#[Fillable([
    'folio_id', 'payment_id', 'service_charge_code_id', 'posted_by', 'moved_to_entry_id', 'moved_from_entry_id', 'entry_type', 'status',
    'description', 'category', 'outlet', 'reference', 'amount', 'original_amount', 'currency', 'entry_date', 'posted_at', 'void_reason', 'voided_at',
])]
class FolioEntry extends Model
{
    protected function casts(): array
    {
        return [
            'entry_type' => FolioEntryType::class,
            'status' => FolioEntryStatus::class,
            'category' => ChargeCategory::class,
            'amount' => 'decimal:2',
            'original_amount' => 'decimal:2',
            'entry_date' => 'immutable_date',
            'posted_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Folio, $this>
     */
    public function folio(): BelongsTo
    {
        return $this->belongsTo(Folio::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function postedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function movedTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'moved_to_entry_id');
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('status', FolioEntryStatus::Posted);
    }
}
