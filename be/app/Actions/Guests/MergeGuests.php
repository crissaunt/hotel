<?php

namespace App\Actions\Guests;

use App\Exceptions\FrontOfficeRuleException;
use App\Models\Guest;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class MergeGuests
{
    /** Details the kept profile takes from the duplicate when it has none of its own. */
    private const FILLABLE_BLANKS = [
        'title', 'middle_name', 'email', 'phone', 'landline', 'nationality', 'address', 'date_of_birth', 'country_of_origin',
        'passport_number', 'passport_issued_at', 'next_destination', 'id_type', 'id_number', 'id_expires_on', 'vip_note',
    ];

    /**
     * Folds a duplicate profile into the one being kept: its stays, preferences and bills move across, blank details
     * are filled in, notes are joined, and the higher VIP level and any restriction carry over. The duplicate is
     * archived with a link to the kept profile, so it can be traced later.
     */
    public function handle(Guest $keep, Guest $duplicate, User $user): Guest
    {
        if ($keep->is($duplicate)) {
            throw new FrontOfficeRuleException('Choose two different profiles to merge.');
        }

        return DB::transaction(function () use ($keep, $duplicate, $user) {
            DB::table('reservations')->where('lead_guest_id', $duplicate->id)->update(['lead_guest_id' => $keep->id]);
            // A stay listing both people keeps one row for the kept guest.
            $shared = DB::table('reservation_guests')->where('guest_id', $keep->id)->pluck('reservation_id');
            DB::table('reservation_guests')->where('guest_id', $duplicate->id)->whereIn('reservation_id', $shared)->delete();
            DB::table('reservation_guests')->where('guest_id', $duplicate->id)->update(['guest_id' => $keep->id]);
            DB::table('reservation_check_ins')->where('guest_id', $duplicate->id)->update(['guest_id' => $keep->id]);
            DB::table('folios')->where('billing_guest_id', $duplicate->id)->update(['billing_guest_id' => $keep->id]);
            DB::table('guest_preferences')->where('guest_id', $duplicate->id)->update(['guest_id' => $keep->id]);

            foreach (self::FILLABLE_BLANKS as $field) {
                if (blank($keep->{$field}) && filled($duplicate->{$field})) {
                    $keep->{$field} = $duplicate->{$field};
                }
            }
            $keep->is_foreign = $keep->is_foreign || $duplicate->is_foreign;
            $keep->notes = collect([$keep->notes, $duplicate->notes])->filter(fn ($note) => filled($note))->unique()->implode("\n") ?: null;
            $rank = fn (?string $level) => $level === null ? -1 : (int) array_search($level, Guest::VIP_LEVELS, true);
            if ($rank($duplicate->vip_level) > $rank($keep->vip_level)) {
                $keep->vip_level = $duplicate->vip_level;
            }
            if (! $keep->restriction && $duplicate->restriction) {
                $keep->fill($duplicate->only(['restriction', 'restriction_reason', 'restricted_by', 'restricted_at']));
            }
            $keep->save();

            $duplicate->update(['merged_into_id' => $keep->id, 'notes' => trim(($duplicate->notes ? $duplicate->notes."\n" : '')."Merged into guest #{$keep->id} by {$user->name} on ".now()->format('j M Y').'.')]);
            $duplicate->delete();

            return $keep->refresh();
        });
    }
}
