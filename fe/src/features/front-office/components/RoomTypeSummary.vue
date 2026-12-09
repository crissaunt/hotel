<script setup lang="ts">
import { computed } from 'vue'
import { RouterLink } from 'vue-router'
import { can } from '@/features/auth/session'
import { roomTypes } from '@/features/front-office/stores/frontOfficeData'
import { housekeepingRooms } from '@/features/housekeeping/stores/housekeeping'
import { peso } from '@/utils/money'

/**
 * Each room type with its capacity, bed set-up and tonight's rate, and how its rooms stand right now.
 * Types and rates are set up in the admin portal; the desk sees them here.
 */
const props = defineProps<{ status: (number: string) => string }>()
const rows = computed(() => {
  const names = [...new Set([...roomTypes.value.map((type) => type.name), ...housekeepingRooms.value.map((room) => room.type)])].sort()
  return names.map((name) => {
    const type = roomTypes.value.find((item) => item.name === name)
    const rooms = housekeepingRooms.value.filter((room) => room.type === name)
    const count = (statuses: string[]) => rooms.filter((room) => statuses.includes(props.status(room.number))).length
    return {
      name, code: type?.code, maxOccupancy: type?.max_occupancy, bedSetup: type?.bed_setup, rate: Number(type?.rate) || 0, rooms: rooms.length,
      available: count(['Available']), occupied: count(['Occupied']), reserved: count(['Reserved']),
      housekeeping: count(['Dirty', 'Cleaning', 'Pick up', 'Inspection']), blocked: count(['Out of order', 'Out of service']),
    }
  })
})
</script>

<template>
  <section class="mt-[16px] rounded-sm border border-(--line) bg-white" aria-labelledby="room-types-title">
    <div class="flex flex-wrap items-baseline justify-between gap-2 border-b border-(--line) px-4 py-3">
      <h2 id="room-types-title" class="text-base font-semibold">Room types</h2>
      <RouterLink v-if="can('manage-settings')" to="/admin/room-types" class="text-sm font-semibold text-(--plum) hover:underline">Edit room types and rates</RouterLink>
      <p v-else class="text-xs text-(--muted)">Room types and rates are set up in the admin portal.</p>
    </div>
    <div class="overflow-x-auto">
      <table class="w-full min-w-[820px] border-collapse text-left text-sm [&_td]:border-t [&_td]:border-(--line) [&_td]:px-3 [&_td]:py-2.5 [&_th]:px-3 [&_th]:py-2 [&_th]:text-xs [&_th]:font-semibold [&_th]:text-(--muted) [&_th]:uppercase">
        <thead class="bg-(--canvas)"><tr><th>Type</th><th>Sleeps</th><th>Beds</th><th class="text-right">Tonight’s rate</th><th class="text-right">Rooms</th><th class="text-right">Available</th><th class="text-right">Occupied</th><th class="text-right">Reserved</th><th class="text-right">Housekeeping</th><th class="text-right">OOO / OOS</th></tr></thead>
        <tbody>
          <tr v-for="row in rows" :key="row.name">
            <td><b>{{ row.name }}</b><span v-if="row.code" class="ml-1.5 text-xs text-(--muted)">{{ row.code }}</span></td>
            <td class="tabular-nums">{{ row.maxOccupancy ?? '—' }}</td>
            <td>{{ row.bedSetup || '—' }}</td>
            <td class="text-right tabular-nums">{{ row.rate ? peso(row.rate) : '—' }}</td>
            <td class="text-right tabular-nums">{{ row.rooms }}</td>
            <td class="text-right font-semibold text-[#1f7a55] tabular-nums">{{ row.available }}</td>
            <td class="text-right tabular-nums">{{ row.occupied }}</td>
            <td class="text-right tabular-nums">{{ row.reserved }}</td>
            <td class="text-right tabular-nums">{{ row.housekeeping }}</td>
            <td class="text-right tabular-nums" :class="row.blocked ? 'font-semibold text-[#b4233c]' : ''">{{ row.blocked }}</td>
          </tr>
          <tr v-if="!rows.length"><td colspan="10" class="py-8 text-center text-(--muted)">No room types yet.</td></tr>
        </tbody>
      </table>
    </div>
  </section>
</template>
