<script setup lang="ts">
import { computed } from 'vue'
import { CircleAlert, Star } from '@lucide/vue'
import { peso } from '@/utils/money'
import { formatHotelDate } from '@/utils/time'
import type { ApiGuestProfile } from '@/api/types'
import { guestScreeningList } from '@/features/front-office/stores/guestScreening'

/** What the desk should know about a guest before giving them a room: who they are, past stays, preferences and warnings. */
const props = defineProps<{ profile: ApiGuestProfile; currentReservation?: string }>()

const normalize = (value: string) => value.trim().toLowerCase().replace(/\s+/g, ' ')
const doNotRent = computed(() => guestScreeningList.value.find((record) => record.active && normalize(record.fullName) === normalize(props.profile.full_name)))
const unpaid = computed(() => Number(props.profile.unpaid_balance) || 0)
const otherStays = computed(() => props.profile.stays.filter((stay) => stay.confirmation_number !== props.currentReservation))
const shownStays = computed(() => otherStays.value.slice(0, 5))
const contact = computed(() => [props.profile.phone, props.profile.email, props.profile.nationality].filter(Boolean).join(' · ') || 'No phone or email on file')
const date = (value: string) => formatHotelDate(value, { day: 'numeric', month: 'short', year: 'numeric' })
</script>

<template>
  <section class="rounded-sm border border-[#e0d2ec] bg-white px-4 py-3 text-sm text-[#22182a]" aria-label="Guest profile">
    <div class="flex flex-wrap items-start justify-between gap-2">
      <div class="min-w-0">
        <p class="text-sm font-semibold">{{ profile.full_name }}
          <span class="ml-1 rounded-xs px-1.5 py-px text-xs font-semibold" :class="profile.visits ? 'bg-[#efe9f7] text-[#6a4a9c]' : 'bg-[#f1eff3] text-[#6b6373]'">{{ profile.visits ? `Returning guest · ${profile.visits} stay${profile.visits === 1 ? '' : 's'}` : 'No completed stays yet' }}</span>
          <span v-if="profile.vip_level" class="ml-1 rounded-xs bg-[#fbf0d0] px-1.5 py-px text-xs font-bold text-[#6b5000]">{{ profile.vip_level }}</span>
          <span v-if="profile.visits >= 3" class="ml-1 inline-flex items-center gap-0.5 rounded-xs bg-[#fbf0de] px-1.5 py-px text-xs font-semibold text-[#8a5306]"><Star :size="11" /> Frequent guest</span>
        </p>
        <p class="mt-0.5 text-[#675e70]">{{ contact }}<template v-if="profile.date_of_birth"> · born {{ date(profile.date_of_birth) }}</template></p>
      </div>
    </div>

    <ul v-if="doNotRent || profile.restriction || unpaid > 0" class="mt-2 space-y-1">
      <li v-if="profile.restriction" class="flex items-start gap-1.5 rounded-sm bg-[#fbe7ea] px-2.5 py-1.5 font-semibold text-[#8f1d31]"><CircleAlert :size="14" class="mt-px shrink-0" /> Restricted profile ({{ profile.restriction.kind.toLowerCase() }}): {{ profile.restriction.reason }}. Check with the duty manager before giving a room.</li>
      <li v-if="doNotRent" class="flex items-start gap-1.5 rounded-sm bg-[#fbe7ea] px-2.5 py-1.5 font-semibold text-[#8f1d31]"><CircleAlert :size="14" class="mt-px shrink-0" /> On the do-not-rent list: {{ doNotRent.reason }}. Check with the duty manager before giving a room.</li>
      <li v-if="unpaid > 0" class="flex items-start gap-1.5 rounded-sm bg-[#fbe7ea] px-2.5 py-1.5 font-semibold text-[#8f1d31]"><CircleAlert :size="14" class="mt-px shrink-0" /> Unpaid balance of {{ peso(unpaid) }} from earlier stays.</li>
    </ul>

    <div v-if="profile.preferences.length || profile.notes" class="mt-2 grid gap-2 sm:grid-cols-2">
      <div v-if="profile.preferences.length">
        <p class="font-semibold text-[#675e70]">Preferences</p>
        <ul class="mt-0.5 list-disc pl-4"><li v-for="(item, index) in profile.preferences" :key="index">{{ item.preference }} <span class="text-[#8a8093]">({{ item.category }})</span></li></ul>
      </div>
      <div v-if="profile.notes">
        <p class="font-semibold text-[#675e70]">Notes</p>
        <p class="mt-0.5 whitespace-pre-line">{{ profile.notes }}</p>
      </div>
    </div>

    <div v-if="shownStays.length" class="mt-2 overflow-x-auto">
      <p class="font-semibold text-[#675e70]">Stay history</p>
      <table class="mt-1 w-full min-w-[460px] border-collapse text-left">
        <thead class="text-xs text-[#8a8093]"><tr><th class="py-1 pr-3 font-semibold">Dates</th><th class="py-1 pr-3 font-semibold">Room type</th><th class="py-1 pr-3 text-right font-semibold">Rate / night</th><th class="py-1 pr-3 font-semibold">Status</th><th class="py-1 text-right font-semibold">Balance</th></tr></thead>
        <tbody>
          <tr v-for="stay in shownStays" :key="stay.id" class="border-t border-[#eee8f2]">
            <td class="py-1 pr-3 whitespace-nowrap">{{ date(stay.check_in) }} – {{ date(stay.check_out) }} <span class="text-[#8a8093]">({{ stay.nights }}n)</span></td>
            <td class="py-1 pr-3">{{ stay.room_type || '—' }}</td>
            <td class="py-1 pr-3 text-right tabular-nums">{{ stay.nightly_rate ? peso(Number(stay.nightly_rate)) : '—' }}</td>
            <td class="py-1 pr-3">{{ stay.status }}</td>
            <td class="py-1 text-right tabular-nums" :class="Number(stay.balance) > 0 ? 'font-semibold text-[#8f1d31]' : 'text-[#8a8093]'">{{ peso(Number(stay.balance)) }}</td>
          </tr>
        </tbody>
      </table>
      <p v-if="otherStays.length > shownStays.length" class="mt-1 text-[#8a8093]">and {{ otherStays.length - shownStays.length }} older booking{{ otherStays.length - shownStays.length === 1 ? '' : 's' }}</p>
    </div>
  </section>
</template>
