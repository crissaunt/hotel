<script setup lang="ts">
import { computed, ref } from 'vue'
import { ChevronLeft, ChevronRight } from '@lucide/vue'
import { availabilityByType, dayKeys } from '@/features/front-office/roomBoard'
import { reservations } from '@/features/front-office/stores/reservations'
import { roomTypes } from '@/features/front-office/stores/frontOfficeData'
import { housekeepingRooms } from '@/features/housekeeping/stores/housekeeping'
import { peso } from '@/utils/money'
import { formatHotelDate } from '@/utils/time'

/** Rooms left to sell by room type for each of the next two weeks, with the house total and occupancy. */
const props = defineProps<{ today: string }>()
const DAYS = 14
const start = ref(props.today)
const nights = computed(() => dayKeys(start.value, DAYS))
function shift(days: number) {
  const date = new Date(`${start.value}T12:00:00Z`)
  date.setUTCDate(date.getUTCDate() + days)
  start.value = date.toISOString().slice(0, 10)
}
const rows = computed(() => availabilityByType(housekeepingRooms.value, reservations.value, nights.value))
const totals = computed(() => nights.value.map((date, index) => {
  const free = rows.value.reduce((sum, row) => sum + row.nights[index]!.free, 0)
  const booked = rows.value.reduce((sum, row) => sum + row.nights[index]!.booked, 0)
  const sellable = rows.value.reduce((sum, row) => sum + row.rooms - row.nights[index]!.blocked, 0)
  return { date, free, occupancy: sellable ? Math.round((booked / sellable) * 100) : 0 }
}))
function rateFor(type: string) {
  const rate = Number(roomTypes.value.find((item) => item.name === type)?.rate) || 0
  return rate ? peso(rate) : ''
}
function tone(free: number, rooms: number) {
  if (free <= 0) return 'bg-[#fbe7ea] font-bold text-[#b4233c]'
  if (free <= Math.max(1, Math.round(rooms * 0.2))) return 'bg-[#fbf0de] font-semibold text-[#8a5306]'
  return 'text-[#1f7a55]'
}
</script>

<template>
  <section class="mt-[16px] rounded-sm border border-(--line) bg-white" aria-label="Room availability">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-(--line) px-3 py-2">
      <div class="inline-flex items-center gap-1">
        <button type="button" class="rounded-sm p-1.5 text-(--muted) hover:bg-(--canvas)" aria-label="Previous two weeks" @click="shift(-DAYS)"><ChevronLeft :size="16" /></button>
        <p class="min-w-[180px] text-center text-sm font-semibold tabular-nums">{{ formatHotelDate(nights[0]!, { day: 'numeric', month: 'short' }) }} – {{ formatHotelDate(nights[DAYS - 1]!, { day: 'numeric', month: 'short', year: 'numeric' }) }}</p>
        <button type="button" class="rounded-sm p-1.5 text-(--muted) hover:bg-(--canvas)" aria-label="Next two weeks" @click="shift(DAYS)"><ChevronRight :size="16" /></button>
        <button v-if="start !== today" type="button" class="ml-1 rounded-sm px-2 py-1 text-sm font-medium text-(--plum) hover:bg-(--plum-soft)" @click="start = today">Today</button>
      </div>
      <p class="text-xs text-(--muted)">Rooms left to sell each night. Bookings without a room yet count against their room type; blocked rooms are not sold.</p>
    </div>
    <div class="overflow-x-auto">
      <table class="w-full min-w-[820px] border-collapse text-center text-sm tabular-nums [&_td]:border-t [&_td]:border-l [&_td]:border-(--line) [&_td]:px-1 [&_td]:py-2 [&_th]:border-l [&_th]:border-(--line) [&_th]:px-1 [&_th]:py-1.5 [&_th]:text-xs [&_th]:font-semibold">
        <thead class="bg-(--canvas) text-(--muted)">
          <tr>
            <th class="!border-l-0 px-3 text-left">Room type</th>
            <th v-for="night in nights" :key="night" :class="night === today ? 'bg-(--plum-soft) text-(--plum)' : ''"><span class="block">{{ formatHotelDate(night, { weekday: 'short' }) }}</span>{{ formatHotelDate(night, { day: 'numeric' }) }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in rows" :key="row.type">
            <td class="!border-l-0 px-3 text-left"><b>{{ row.type }}</b><span class="block text-xs text-(--muted)">{{ row.rooms }} rooms<template v-if="rateFor(row.type)"> · from {{ rateFor(row.type) }}</template></span></td>
            <td v-for="night in row.nights" :key="night.date" :class="tone(night.free, row.rooms)" :title="`${night.free} free · ${night.booked} booked${night.blocked ? ` · ${night.blocked} blocked` : ''}`">{{ night.free }}</td>
          </tr>
        </tbody>
        <tfoot class="bg-(--canvas) font-semibold">
          <tr>
            <td class="!border-l-0 px-3 text-left">All rooms</td>
            <td v-for="night in totals" :key="night.date">{{ night.free }}<span class="block text-xs font-normal text-(--muted)">{{ night.occupancy }}%</span></td>
          </tr>
        </tfoot>
      </table>
    </div>
  </section>
</template>
