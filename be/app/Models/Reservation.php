<?php

namespace App\Models;

use App\Enums\BillingType;
use App\Enums\ChargeCategory;
use App\Enums\FolioWindow;
use App\Enums\GuestType;
use App\Enums\MealPlan;
use App\Enums\PaymentGuarantee;
use App\Enums\ReservationStatus;
use App\Enums\TransportMode;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;
use Database\Factories\ReservationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'confirmation_number', 'group_reservation_id', 'lead_guest_id', 'company_id', 'billing_type', 'billing_name', 'status',
    'purpose', 'booking_source', 'booking_reference', 'rate_plan_name', 'meal_plan', 'included_meals', 'booking_date', 'check_in', 'arrival_time', 'check_out',
    'late_checkout_time', 'expected_arrival_time', 'adults', 'children', 'infants', 'number_of_rooms', 'nightly_rate', 'discount_amount', 'discount_type',
    'discount_value', 'is_tax_exempt', 'tax_exemption_reference', 'currency', 'estimated_total', 'payment_option', 'payment_status', 'deposit_required',
    'payment_guarantee', 'guarantee_reference', 'routing', 'balance_on_account_approved', 'cancelled_at', 'cancellation_reason', 'internal_notes',
    'special_requests', 'pre_arrival_room_blocked', 'pre_arrival_registration_prepared',
    'is_vip', 'preferred_floor', 'preferred_building',
    'guest_type', 'booker_name', 'booker_phone', 'flight_number', 'flight_origin', 'transport_mode', 'transport_details', 'upgraded_from_room_type_id', 'upgrade_charged', 'group_reference', 'guaranteed_by', 'guarantee_account_number',
    'discount_reason', 'entered_by', 'approved_by', 'approved_at',
])]
class Reservation extends Model
{
    /** @use HasFactory<ReservationFactory> */
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return [
            'status' => ReservationStatus::class,
            'billing_type' => BillingType::class,
            'payment_guarantee' => PaymentGuarantee::class,
            'booking_date' => 'date',
            'check_in' => 'immutable_date',
            'check_out' => 'immutable_date',
            'nightly_rate' => 'decimal:2',
            'estimated_total' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'discount_value' => 'decimal:2',
            'guest_type' => GuestType::class,
            'transport_mode' => TransportMode::class,
            'approved_at' => 'datetime',
            'is_tax_exempt' => 'boolean',
            'routing' => 'array',
            'meal_plan' => MealPlan::class,
            'included_meals' => 'array',
            'balance_on_account_approved' => 'boolean',
            'pre_arrival_room_blocked' => 'boolean',
            'pre_arrival_registration_prepared' => 'boolean',
            'cancelled_at' => 'datetime',
            'is_vip' => 'boolean',
            'preferred_floor' => 'integer',
            'adults' => 'integer',
            'children' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Guest, $this>
     */
    public function leadGuest(): BelongsTo
    {
        return $this->belongsTo(Guest::class, 'lead_guest_id');
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * The staff member who took the booking ("received / entered by" on the card).
     *
     * @return BelongsTo<User, $this>
     */
    /** The room type the guest asked for when they took a dearer type. */
    public function upgradedFrom(): BelongsTo
    {
        return $this->belongsTo(RoomType::class, 'upgraded_from_room_type_id');
    }

    public function enteredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by');
    }

    /**
     * The staff member whose action confirmed the booking ("approved by" on the card).
     *
     * @return BelongsTo<User, $this>
     */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * The card's "Changes / amendments" record, oldest first.
     *
     * @return HasMany<ReservationChange, $this>
     */
    public function amendments(): HasMany
    {
        return $this->hasMany(ReservationChange::class)->orderBy('noted_at')->orderBy('id');
    }

    /**
     * @return BelongsToMany<Guest, $this>
     */
    public function guests(): BelongsToMany
    {
        return $this->belongsToMany(Guest::class, 'reservation_guests')->withPivot('is_primary')->withTimestamps();
    }

    /**
     * @return HasMany<ReservationRoom, $this>
     */
    public function reservationRooms(): HasMany
    {
        return $this->hasMany(ReservationRoom::class);
    }

    /**
     * @return HasMany<Folio, $this>
     */
    public function folios(): HasMany
    {
        return $this->hasMany(Folio::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * @return HasOne<ReservationCheckIn, $this>
     */
    public function checkInRecord(): HasOne
    {
        return $this->hasOne(ReservationCheckIn::class)->latestOfMany('checked_in_at');
    }

    /**
     * @return HasOne<ReservationCheckOut, $this>
     */
    public function checkOutRecord(): HasOne
    {
        return $this->hasOne(ReservationCheckOut::class)->latestOfMany('checked_out_at');
    }

    /**
     * @return HasMany<RoomTransfer, $this>
     */
    public function roomTransfers(): HasMany
    {
        return $this->hasMany(RoomTransfer::class);
    }

    /**
     * @return HasMany<WakeUpCall, $this>
     */
    public function traces(): HasMany
    {
        return $this->hasMany(Trace::class);
    }

    public function wakeUpCalls(): HasMany
    {
        return $this->hasMany(WakeUpCall::class);
    }

    public function guestMessages(): HasMany
    {
        return $this->hasMany(GuestMessage::class)->orderBy('taken_at');
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function inHouse(Builder $query): void
    {
        $query->where('status', ReservationStatus::InHouse);
    }

    /**
     * Bookings that hold a room on any night between the two dates (check-out day excluded).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function overlapping(Builder $query, CarbonInterface $checkIn, CarbonInterface $checkOut): void
    {
        $query->whereIn('status', ReservationStatus::holdingInventory())
            ->whereDate('check_in', '<', $checkOut)
            ->whereDate('check_out', '>', $checkIn);
    }

    public function guestName(): string
    {
        return $this->leadGuest?->full_name ?? (string) $this->billing_name;
    }

    /** Window B only exists when a company or third party pays part of the bill. */
    public function hasCompanyWindow(): bool
    {
        return $this->billing_type !== BillingType::Guest;
    }

    /** Company stays send everything to the company unless routing rules say otherwise. */
    public function windowFor(ChargeCategory $category): FolioWindow
    {
        if (! $this->hasCompanyWindow()) {
            return FolioWindow::Guest;
        }

        $routed = $this->routing[$category->value] ?? null;
        if ($routed !== null) {
            return FolioWindow::from($routed);
        }

        return $this->billing_type === BillingType::Company ? FolioWindow::Company : FolioWindow::Guest;
    }

    /** The folio for a window, opened on first use. */
    public function folioFor(FolioWindow $window): Folio
    {
        return $this->folios()->firstOrCreate(
            ['window' => $window],
            [
                'name' => $window === FolioWindow::Guest ? $this->guestName() : ($this->company?->name ?? $this->billing_name),
                'billing_guest_id' => $window === FolioWindow::Guest ? $this->lead_guest_id : null,
                'company_id' => $window === FolioWindow::Company ? $this->company_id : null,
                'currency' => $this->currency,
            ],
        );
    }

    /**
     * Every night of the stay.
     *
     * @return list<CarbonImmutable>
     */
    public function stayNights(): array
    {
        $period = CarbonPeriod::create($this->check_in, $this->check_out->subDay());

        return array_map(fn ($date) => CarbonImmutable::instance($date), iterator_to_array($period));
    }

    public function isGuaranteed(): bool
    {
        return (bool) $this->payment_guarantee?->isGuaranteed();
    }
}
