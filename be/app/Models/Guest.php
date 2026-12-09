<?php

namespace App\Models;

use Database\Factories\GuestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'title', 'first_name', 'middle_name', 'last_name', 'email', 'phone', 'nationality', 'landline', 'is_foreign', 'country_of_origin',
    'passport_number', 'passport_issued_at', 'next_destination', 'address', 'date_of_birth', 'notes',
    'vip_level', 'vip_note', 'id_type', 'id_number', 'id_expires_on',
    'restriction', 'restriction_reason', 'restricted_by', 'restricted_at', 'merged_into_id',
])]
class Guest extends Model
{
    /** @use HasFactory<GuestFactory> */
    use HasFactory, SoftDeletes;

    /** VIP classification, lowest first. */
    public const VIP_LEVELS = ['VIP', 'VVIP'];

    /** Identity documents the desk accepts. */
    public const ID_TYPES = ['Passport', 'National ID', 'Driver’s license', 'UMID', 'PRC ID', 'Company ID', 'Other'];

    /**
     * Restricted records. Do not rent blocks new bookings; the others warn the desk and need a supervisor's judgement.
     */
    public const RESTRICTIONS = ['Do not rent', 'Credit hold', 'Supervisor approval'];

    protected function casts(): array
    {
        return ['date_of_birth' => 'date', 'passport_issued_at' => 'date', 'is_foreign' => 'boolean', 'id_expires_on' => 'date', 'restricted_at' => 'datetime'];
    }

    public function isBlockedFromBooking(): bool
    {
        return $this->restriction === 'Do not rent';
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function restrictedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'restricted_by');
    }

    /**
     * @return Attribute<string, never>
     */
    protected function fullName(): Attribute
    {
        return Attribute::get(fn () => collect([$this->first_name, $this->middle_name, $this->last_name])->filter()->implode(' '));
    }

    /**
     * @return HasMany<Reservation, $this>
     */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class, 'lead_guest_id');
    }

    /**
     * Saved preferences such as a high floor or extra pillows.
     *
     * @return HasMany<GuestPreference, $this>
     */
    public function preferences(): HasMany
    {
        return $this->hasMany(GuestPreference::class);
    }
}
