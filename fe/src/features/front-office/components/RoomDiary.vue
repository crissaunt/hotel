<script setup lang="ts">
import { computed, ref } from 'vue'
import { ChevronLeft, ChevronRight } from '@lucide/vue'
import { RouterLink } from 'vue-router'
import { dayKeys, diarySegments } from '@/features/front-office/roomBoard'
import { reservations, type Reservation } from '@/features/front-office/stores/reservations'
import type { HousekeepingRoom } from '@/features/housekeeping/stores/housekeeping'
import { formatHotelDate } from '@/utils/time'

/**
 * The room diary: one line per room across the next two weeks, with each booking and room block as a bar.
 * Clicking a free night opens the room, so it can be blocked or assigned.
 */
const props = defineProps<{ rooms: HousekeepingRoom[]; today: string }>()
const emit = defineEmits<{ openRoom: [number: string]; openBooking: [reservation: Reservation] }>()

const DAYS = 14
const start = ref(props.today)
const nights = computed(() => dayKeys(start.value, DAYS))
function shift(days: number) {
  const date = new Date(`${start.value}T12:00:00Z`)
  date.setUTCDate(date.getUTCDate() + days)
  start.value = date.toISOString().slice(0, 10)
}
const rows = computed(() => [...props.rooms]
  .sort((a, b) => a.floor - b.floor || a.number.localeCompare(b.number, undefined, { numeric: true }))
  .map((room) => ({ room, segments: diarySegments(room, reservations.value, nights.value) })))
const label = computed(() => `${formatHotelDate(nights.value[0]!, { day: 'numeric', month: 'short' })} – ${formatHotelDate(nights.value[DAYS - 1]!, { day: 'numeric', month: 'short', year: 'numeric' })}`)
const bookingTone: Record<string, string> = {
  'In house': 'bg-[#36588a] text-white', Confirmed: 'bg-[#1d6e78] text-white', Pending: 'bg-[#f3dca8] text-[#5f3c00]', Clash: 'bg-[#b4233c] text-white', 'Checked out': 'bg-[#d9d4dd] text-[#4a4252]',
}
const blockTone: Record<string, string> = {
  'Out of order': 'bg-[repeating-linear-gradient(135deg,#f6dde2_0_6px,#ecc3cb_6px_12px)] text-[#7a1426]',
  'Out of service': 'bg-[repeating-linear-gradient(135deg,#fbe7ea_0_6px,#f3d0d6_6px_12px)] text-[#b4233c]',
  'House use': 'bg-[repeating-linear-gradient(135deg,#efe9f7_0_6px,#e0d4ef_6px_12px)] text-[#6a4a9c]',
}
const gridColumns = computed(() => `88px repeat(${DAYS}, minmax(44px, 1fr))`)
</script>

<template>
  <section class="mt-[16px] rounded-sm border border-(--line) bg-white" aria-label="Room diary">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-(--line) px-3 py-2">
      <div class="inline-flex items-center gap-1">
        <button type="button" class="rounded-sm p-1.5 text-(--muted) hover:bg-(--canvas)" aria-label="Previous two weeks" @click="shift(-DAYS)"><ChevronLeft :size="16" /></button>
        <p class="min-w-[180px] text-center text-sm font-semibold tabular-nums">{{ label }}</p>
        <button type="button" class="rounded-sm p-1.5 text-(--muted) hover:bg-(--canvas)" aria-label="Next two weeks" @click="shift(DAYS)"><ChevronRight :size="16" /></button>
        <button v-if="start !== today" type="button" class="ml-1 rounded-sm px-2 py-1 text-sm font-medium text-(--plum) hover:bg-(--plum-soft)" @click="start = today">Today</button>
      </div>
      <div class="flex flex-wrap items-center gap-3 text-xs text-(--muted)">
        <span class="inline-flex items-center gap-1"><i class="size-2.5 rounded-xs bg-[#36588a]" />In house</span>
        <span class="inline-flex items-center gap-1"><i class="size-2.5 rounded-xs bg-[#1d6e78]" />Confirmed</span>
        <span class="inline-flex items-center gap-1"><i class="size-2.5 rounded-xs bg-[#f3dca8]" />Pending</span>
        <span class="inline-flex items-center gap-1"><i class="size-2.5 rounded-xs bg-[#ecc3cb]" />Blocked</span>
        <RouterLink to="/calendar" class="font-semibold text-(--plum) hover:underline">Full reservations chart</RouterLink>
      </div>
    </div>
    <div class="overflow-x-auto">
      <div class="min-w-[760px] text-xs">
        <div class="sticky top-0 z-[1] grid border-b border-(--line) bg-(--canvas)" :style="{ gridTemplateColumns: gridColumns }">
          <div class="px-2 py-1.5 font-semibold text-(--muted)">Room</div>
          <div v-for="night in nights" :key="night" class="border-l border-(--line) px-1 py-1.5 text-center" :class="night === today ? 'bg-(--plum-soft) font-bold text-(--plum)' : 'text-(--muted)'">
            <span class="block">{{ formatHotelDate(night, { weekday: 'short' }) }}</span><span class="block tabular-nums">{{ formatHotelDate(night, { day: 'numeric' }) }}</span>
          </div>
        </div>
        <div v-for="row in rows" :key="row.room.number" class="relative grid border-b border-(--line) last:border-b-0" :style="{ gridTemplateColumns: gridColumns }">
          <button type="button" class="px-2 py-2 text-left hover:bg-(--canvas)" @click="emit('openRoom', row.room.number)"><b class="text-sm tabular-nums">{{ row.room.number }}</b><span class="block truncate text-(--muted)">{{ row.room.type }}</span></button>
          <button v-for="night in nights" :key="night" type="button" class="border-l border-(--line) hover:bg-(--canvas)" :class="night === today ? 'bg-[#faf7fc]' : ''" :aria-label="`Room ${row.room.number}, ${formatHotelDate(night, { day: 'numeric', month: 'short' })}`" @click="emit('openRoom', row.room.number)" />
          <!-- Bars sit over the night cells: column 1 is the room label. -->
          <template v-for="segment in row.segments" :key="segment.kind === 'booking' ? segment.reservation.id : `block-${segment.block.id}`">
            <button v-if="segment.kind === 'booking'" type="button" class="absolute top-[7px] bottom-[7px] z-[1] truncate px-1.5 text-left font-semibold shadow-[0_1px_2px_rgb(34_24_42/14%)]" :class="[bookingTone[segment.reservation.status] || 'bg-[#d9d4dd]', segment.continuesBefore ? 'rounded-r-sm' : segment.continuesAfter ? 'rounded-l-sm' : 'rounded-sm']" :style="{ left: `calc(88px + (100% - 88px) * ${segment.start} / ${DAYS} + 2px)`, width: `calc((100% - 88px) * ${segment.span} / ${DAYS} - 4px)` }" :title="`${segment.reservation.guest} · ${segment.reservation.id} · ${segment.reservation.status}`" @click="emit('openBooking', segment.reservation)">{{ segment.reservation.guest }}</button>
            <button v-else type="button" class="absolute top-[7px] bottom-[7px] z-[1] truncate rounded-sm px-1.5 text-left font-semibold" :class="blockTone[segment.block.kind]" :style="{ left: `calc(88px + (100% - 88px) * ${segment.start} / ${DAYS} + 2px)`, width: `calc((100% - 88px) * ${segment.span} / ${DAYS} - 4px)` }" :title="`${segment.block.kind}: ${segment.block.reason}`" @click="emit('openRoom', row.room.number)">{{ segment.block.kind }} · {{ segment.block.reason }}</button>
          </template>
        </div>
        <p v-if="!rows.length" class="p-6 text-center text-sm text-(--muted)">No rooms match the filters.</p>
      </div>
    </div>
  </section>
</template>
