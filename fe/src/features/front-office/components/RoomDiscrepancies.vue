<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'
import { CircleAlert, CircleCheck } from '@lucide/vue'
import { api } from '@/api/frontOffice'
import { traceApi } from '@/api/traces'
import { apiErrorMessage } from '@/api/http'
import { can } from '@/features/auth/session'
import { roomDiscrepancies, type RoomDiscrepancy } from '@/features/front-office/roomBoard'
import { reservations } from '@/features/front-office/stores/reservations'
import { saveAndReload } from '@/features/front-office/stores/frontOfficeData'
import { housekeepingRooms } from '@/features/housekeeping/stores/housekeeping'

/**
 * Rooms where the front office and housekeeping disagree today. A skip may be a guest who left without paying;
 * a sleeper may be a guest who was never checked in, or a checkout the desk missed. Each needs a check, then a fix.
 */
const props = defineProps<{ today: string }>()
const emit = defineEmits<{ notice: [message: string] }>()
const router = useRouter()
const items = computed(() => roomDiscrepancies(housekeepingRooms.value, reservations.value, props.today))
const error = ref('')
const busy = ref<string | null>(null)

const HINT: Record<RoomDiscrepancy['kind'], string> = {
  Skip: 'Call the room and check the luggage. If the guest has left, settle and check them out at the desk.',
  Sleeper: 'Ask housekeeping to check the room again. If nobody is staying, mark it vacant.',
  'Booked into a blocked room': 'Move the booking to a sellable room before the guest arrives.',
}
async function run(key: string, change: () => Promise<unknown>, done: string) {
  busy.value = key
  error.value = await saveAndReload(change)
  busy.value = null
  if (!error.value) emit('notice', done)
}
function setOccupancy(item: RoomDiscrepancy, occupancy: 'Occupied' | 'Vacant') {
  const roomId = item.room.id
  if (!roomId) return
  void run(item.room.number, () => api.updateRoom(roomId, { housekeeping_occupancy: occupancy }), `Room ${item.room.number} recorded as ${occupancy.toLowerCase()}.`)
}
async function askHousekeeping(item: RoomDiscrepancy) {
  busy.value = item.room.number
  error.value = ''
  try {
    await traceApi.create({ department: 'housekeeping', message: `Please re-check room ${item.room.number}: ${item.kind.toLowerCase()} (${item.detail})`, due_date: props.today })
    emit('notice', `Housekeeping asked to re-check room ${item.room.number}.`)
  } catch (failure) {
    error.value = apiErrorMessage(failure, 'The message to housekeeping could not be sent.')
  } finally {
    busy.value = null
  }
}
function openAtDesk(item: RoomDiscrepancy) {
  if (item.reservation) void router.push({ path: '/front-desk', query: { tab: 'desk', open: item.reservation.id } })
}
const action = 'rounded-sm border border-(--line) bg-white px-2.5 py-1 text-sm font-semibold text-(--plum) hover:border-(--plum) disabled:opacity-60'
</script>

<template>
  <section class="mt-[16px] rounded-sm border border-(--line) bg-white" aria-labelledby="discrepancies-title">
    <div class="flex flex-wrap items-baseline justify-between gap-2 border-b border-(--line) px-4 py-3">
      <h2 id="discrepancies-title" class="flex items-center gap-2 text-base font-semibold"><CircleAlert :size="17" class="text-[#b4233c]" aria-hidden="true" /> Room discrepancies</h2>
      <p class="text-xs text-(--muted)">The desk’s records compared with what housekeeping last reported for each room.</p>
    </div>
    <p v-if="error" role="alert" class="m-3 rounded-sm bg-[#fbe7ea] px-3 py-2 text-sm text-[#8f1d31]">{{ error }}</p>
    <ul v-if="items.length" class="divide-y divide-(--line)">
      <li v-for="item in items" :key="`${item.room.number}-${item.kind}`" class="flex flex-wrap items-start justify-between gap-3 px-4 py-3 text-sm">
        <div class="min-w-0 max-w-[70ch]">
          <p><b class="tabular-nums">Room {{ item.room.number }}</b><span class="ml-2 rounded-xs px-1.5 py-0.5 text-xs font-bold" :class="item.kind === 'Sleeper' ? 'bg-[#efe9f7] text-[#6a4a9c]' : 'bg-[#fbe7ea] text-[#b4233c]'">{{ item.kind }}</span></p>
          <p class="mt-1">{{ item.detail }}</p>
          <p class="mt-0.5 text-xs text-(--muted)">{{ HINT[item.kind] }}</p>
        </div>
        <div v-if="can('update-room-status') || can('operate-front-desk')" class="flex flex-wrap gap-1.5">
          <template v-if="item.kind === 'Skip'">
            <button v-if="can('operate-front-desk')" type="button" :class="action" @click="openAtDesk(item)">Open stay</button>
            <button v-if="can('update-room-status')" type="button" :class="action" :disabled="busy === item.room.number" @click="setOccupancy(item, 'Occupied')">Guest is still in</button>
          </template>
          <template v-else-if="item.kind === 'Sleeper'">
            <button v-if="can('update-room-status')" type="button" :class="action" :disabled="busy === item.room.number" @click="setOccupancy(item, 'Vacant')">Room is vacant</button>
          </template>
          <button v-else-if="can('operate-front-desk')" type="button" :class="action" @click="openAtDesk(item)">Reassign at desk</button>
          <button v-if="item.kind !== 'Booked into a blocked room' && can('use-traces')" type="button" :class="action" :disabled="busy === item.room.number" @click="askHousekeeping(item)">Ask housekeeping to re-check</button>
        </div>
      </li>
    </ul>
    <p v-else class="flex items-center justify-center gap-2 px-4 py-8 text-sm text-(--muted)"><CircleCheck :size="16" class="text-[#1f7a55]" aria-hidden="true" /> The desk and housekeeping agree on every room.</p>
  </section>
</template>
