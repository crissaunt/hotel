<?php

namespace App\Models;

use App\Enums\Department;
use App\Enums\StaffRole;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A message to a department, usually about one booking, that the department marks done. */
#[Fillable(['reservation_id', 'department', 'message', 'due_date', 'status', 'created_by', 'resolved_by', 'resolved_at'])]
class Trace extends Model
{
    protected function casts(): array
    {
        return [
            'department' => Department::class,
            'due_date' => 'date',
            'resolved_at' => 'datetime',
        ];
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    /** Front office follows up every guest requirement (TESDA PC 4.2), so it sees all traces. */
    public static function seesAll(User $user): bool
    {
        return $user->hasRole(StaffRole::FrontOffice);
    }

    /** Front office and the receiving department may close a trace. */
    public static function canResolve(User $user, self $trace): bool
    {
        return $user->hasRole(StaffRole::FrontOffice)
            || in_array($trace->department, Department::inboxFor($user), true);
    }

    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        if (self::seesAll($user)) {
            return;
        }
        $departments = array_map(fn (Department $department) => $department->value, Department::inboxFor($user));
        $query->where(fn (Builder $inner) => $inner->whereIn('department', $departments)->orWhere('created_by', $user->id));
    }
}
