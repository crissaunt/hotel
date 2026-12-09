<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import { housekeepingDeskApi } from '@/api/housekeepingDesk'
import { traceApi } from '@/api/traces'
import { apiErrorMessage } from '@/api/http'
import { can } from '@/features/auth/session'
import { cleaningLoad, readinessBoard, statusCounts, type Readiness } from '@/features/front-office/housekeepingDesk'
import { roomDiscrepancies } from '@/features/front-office/roomBoard'
import LostFoundPanel from '@/features/front-office/components/LostFoundPanel.vue'
import MaintenanceDeskPanel from '@/features/front-office/components/MaintenanceDeskPanel.vue'
import RoomDiscrepancies from '@/features/front-office/components/RoomDiscrepancies.vue'
import { reservations, type Reservation } from '@/features/front-office/stores/reservations'
import { businessDate } from '@/features/front-office/stores/nightAudit'
import { housekeepingRooms, maintenanceRequests, roomStatusCodes, type RoomStatusCode } from '@/features/housekeeping/stores/housekeeping'
import { formatHotelDate, formatHotelTime } from '@/utils/time'

type Tab = 'overview' | 'arrivals' | 'discrepancies' | 'maintenance' | 'lost'

const tab = ref<Tab>('overview')
const today = computed(() => businessDate.value)
const error = ref('')
const notice = ref('')
const selectedCode = ref<RoomStatusCode | null>(null)
const rushed = ref<string[]>([])
const rushingId = ref<string | null>(null)
const storedCount = ref<number | null>(null)

const counts = computed(() => statusCounts(housekeepingRooms.value))
const board = computed(() => readinessBoard(reservations.value, housekeepingRooms.value, today.value))
const load = computed(() => cleaningLoad(reservations.value, today.value))
const discrepancyCount = computed(() => roomDiscrepancies(housekeepingRooms.value, reservations.value, today.value).length)
const openMaintenance = computed(() => maintenanceRequests.value.filter((request) => request.status !== 'Completed').length)
const roomsShown = computed(() => housekeepingRooms.value.filter((room) => !selectedCode.value || room.statusCode === selectedCode.value))

const tabs = computed(() => {
  const list: { id: Tab; label: string; count?: number; alert?: boolean }[] = [
    { id: 'overview', label: 'Overview' },
    { id: 'arrivals', label: 'Arrivals', count: board.value.length },
    { id: 'discrepancies', label: 'Discrepancies', count: discrepancyCount.value, alert: discrepancyCount.value > 0 },
  ]
  if (can('report-maintenance')) list.push({ id: 'maintenance', label: 'Maintenance', count: openMaintenance.value })
  if (can('manage-lost-and-found')) list.push({ id: 'lost', label: 'Lost and found', count: storedCount.value ?? undefined })
  return list
})

const READINESS_TONE: Record<Readiness, string> = {
  Ready: 'bg-emerald-50 text-emerald-800 ring-emerald-200',
  'Awaiting inspection': 'bg-amber-50 text-amber-800 ring-amber-200',
  'Being cleaned': 'bg-amber-50 text-amber-800 ring-amber-200',
  Dirty: 'bg-red-50 text-red-700 ring-red-200',
  'Guest still in room': 'bg-red-50 text-red-700 ring-red-200',
  'Out of order': 'bg-red-50 text-red-700 ring-red-200',
  'No room assigned': 'bg-slate-100 text-slate-600 ring-slate-200',
}

function formatDate(value: string) {
  return formatHotelDate(value, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })
}

function arrivalTime(reservation: Reservation) {
  const time = reservation.expectedArrivalTime || reservation.arrivalTime
  return time ? formatHotelTime(time, { hour: 'numeric', minute: '2-digit' }) : 'today'
}

function canRush(row: { readiness: Readiness; reservation: Reservation }) {
  return row.readiness !== 'Ready' && row.readiness !== 'No room assigned' && row.reservation.room !== 'Unassigned'
}

async function rush(reservation: Reservation) {
  rushingId.value = reservation.id
  error.value = ''
  try {
    await traceApi.create({
      department: 'housekeeping',
      message: `Please make room ${reservation.room} ready first: ${reservation.guest} arrives at ${arrivalTime(reservation)}.`,
      reservation_id: reservation.apiId ?? null,
    })
    rushed.value = [...rushed.value, reservation.id]
  } catch (cause) {
    error.value = apiErrorMessage(cause, 'The rush could not be sent. Please try again.')
  } finally {
    rushingId.value = null
  }
}

function roomStatusLabel(code: RoomStatusCode | undefined) {
  return roomStatusCodes.find((item) => item.code === code)?.label ?? '—'
}

async function loadStoredCount() {
  if (!can('manage-lost-and-found')) return
  try {
    storedCount.value = (await housekeepingDeskApi.lostAndFound.list({ status: 'Stored' })).length
  } catch {
    storedCount.value = null
  }
}

onMounted(loadStoredCount)
</script>

<template>
  <section class="mx-auto max-w-7xl space-y-6 p-4 text-(--ink) md:p-6 [--plum:#35004b] [--plum-soft:#f1e9f5] [--ink:#22182a] [--muted:#675e70] [--line:#e6e0eb] [--canvas:#f7f5f9] [&_button:focus-visible]:outline-2 [&_button:focus-visible]:outline-offset-2 [&_button:focus-visible]:outline-(--plum)">
    <header class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <h1 class="text-3xl leading-[1.15] font-bold tracking-[-0.02em] text-(--plum) max-[640px]:text-2xl">Housekeeping</h1>
        <p class="mt-1 text-sm text-(--muted)">Room readiness, arrivals and discrepancies for the business date.</p>
      </div>
      <p class="text-sm font-semibold text-(--ink) tabular-nums">{{ formatDate(today) }}</p>
    </header>

    <nav class="flex flex-wrap gap-1 border-b border-(--line)" aria-label="Housekeeping sections">
      <button
        v-for="item in tabs"
        :key="item.id"
        type="button"
        class="-mb-px inline-flex items-center gap-2 border-b-2 px-3 py-2.5 text-sm font-semibold"
        :class="tab === item.id ? 'border-(--plum) text-(--plum)' : 'border-transparent text-(--muted) hover:text-(--ink)'"
        :aria-current="tab === item.id ? 'page' : undefined"
        @click="tab = item.id"
      >
        {{ item.label }}
        <span
          v-if="item.count !== undefined"
          class="min-w-[22px] rounded-[999px] px-1.5 text-center text-xs tabular-nums"
          :class="item.alert ? 'bg-[#b4233c] text-white' : 'bg-(--plum-soft) text-(--plum)'"
        >{{ item.count }}</span>
      </button>
    </nav>

    <p v-if="error" class="rounded-sm bg-[#fbe9ec] px-3.5 py-2.5 text-sm text-[#8c1d30]" role="alert">{{ error }}</p>
    <p v-if="notice" class="rounded-sm bg-(--plum-soft) px-3.5 py-2.5 text-sm text-(--plum)" role="status">{{ notice }}</p>

    <!-- Overview -->
    <div v-if="tab === 'overview'" class="space-y-6">
      <div>
        <h2 class="mb-3 text-sm font-semibold text-(--ink)">Room status</h2>
        <div class="grid grid-cols-2 gap-2 md:grid-cols-5">
          <button
            v-for="status in roomStatusCodes"
            :key="status.code"
            type="button"
            class="rounded-sm border bg-white p-3.5 text-left transition-colors hover:bg-(--canvas)"
            :class="selectedCode === status.code ? 'border-(--plum) bg-(--plum-soft)' : 'border-(--line)'"
            :aria-pressed="selectedCode === status.code"
            :title="status.meaning"
            @click="selectedCode = selectedCode === status.code ? null : status.code"
          >
            <span class="block text-2xl font-bold tabular-nums text-(--ink)">{{ counts[status.code] }}</span>
            <span class="block text-xs text-(--muted)">{{ status.code }} · {{ status.label }}</span>
          </button>
        </div>

        <div class="mt-4 overflow-x-auto rounded-sm border border-(--line) bg-white">
          <table class="w-full text-sm">
            <thead class="bg-(--canvas) text-left text-xs font-semibold text-(--muted)">
              <tr>
                <th class="px-3.5 py-2.5 font-semibold">Room</th>
                <th class="px-3.5 py-2.5 font-semibold">Type</th>
                <th class="px-3.5 py-2.5 font-semibold">Status</th>
                <th class="px-3.5 py-2.5 font-semibold">Last update</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-(--line)">
              <tr v-for="room in roomsShown" :key="room.number">
                <td class="px-3.5 py-2.5 font-semibold text-(--ink) tabular-nums">{{ room.number }}</td>
                <td class="px-3.5 py-2.5 text-(--muted)">{{ room.type }}</td>
                <td class="px-3.5 py-2.5 text-(--ink)">{{ room.statusCode ?? '—' }} <span class="text-(--muted)">{{ room.statusCode ? roomStatusLabel(room.statusCode) : '' }}</span></td>
                <td class="px-3.5 py-2.5 text-(--muted) tabular-nums">{{ room.updatedAt ? formatHotelTime(room.updatedAt) : '—' }}</td>
              </tr>
              <tr v-if="!roomsShown.length">
                <td colspan="4" class="px-3.5 py-6 text-center text-(--muted)">No rooms in this status.</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <div class="grid divide-y divide-(--line) overflow-hidden rounded-sm border border-(--line) bg-white md:grid-cols-3 md:divide-x md:divide-y-0">
        <div class="p-4">
          <h2 class="text-sm font-semibold text-(--muted)">Departures to turn over</h2>
          <p class="mt-1 text-2xl font-bold text-(--ink) tabular-nums">{{ load.departures.length }}</p>
          <p class="text-sm text-(--muted)">{{ load.departures.map((item) => item.room).join(', ') || 'None' }}</p>
        </div>
        <div class="p-4">
          <h2 class="text-sm font-semibold text-(--muted)">Stayovers to service</h2>
          <p class="mt-1 text-2xl font-bold text-(--ink) tabular-nums">{{ load.stayovers.length }}</p>
          <p class="text-sm text-(--muted)">{{ load.stayovers.map((item) => item.room).join(', ') || 'None' }}</p>
        </div>
        <div class="p-4">
          <h2 class="text-sm font-semibold text-(--muted)">Arrivals waiting</h2>
          <p class="mt-1 text-2xl font-bold text-(--ink) tabular-nums">{{ load.arrivals.length }}</p>
          <p class="text-sm text-(--muted)">{{ load.arrivals.map((item) => item.room).join(', ') || 'None' }}</p>
        </div>
      </div>

      <div class="flex flex-wrap gap-x-5 gap-y-2 text-sm">
        <button v-if="can('report-maintenance')" type="button" class="font-semibold text-(--plum) underline underline-offset-2" @click="tab = 'maintenance'">
          {{ openMaintenance }} open maintenance {{ openMaintenance === 1 ? 'request' : 'requests' }}
        </button>
        <button v-if="can('manage-lost-and-found') && storedCount !== null" type="button" class="font-semibold text-(--plum) underline underline-offset-2" @click="tab = 'lost'">
          {{ storedCount }} lost-and-found {{ storedCount === 1 ? 'item' : 'items' }} stored
        </button>
      </div>
    </div>

    <!-- Arrivals -->
    <div v-else-if="tab === 'arrivals'">
      <p v-if="!board.length" class="rounded-sm border border-dashed border-(--line) py-10 text-center text-sm text-(--muted)">No arrivals due today.</p>
      <div v-else class="overflow-x-auto rounded-sm border border-(--line) bg-white">
        <table class="w-full text-sm">
          <thead class="bg-(--canvas) text-left text-xs font-semibold text-(--muted)">
            <tr>
              <th class="px-3.5 py-2.5 font-semibold">Guest</th>
              <th class="px-3.5 py-2.5 font-semibold">Arrival</th>
              <th class="px-3.5 py-2.5 font-semibold">Room</th>
              <th class="px-3.5 py-2.5 font-semibold">Room status</th>
              <th class="px-3.5 py-2.5 font-semibold">Readiness</th>
              <th class="px-3.5 py-2.5"><span class="sr-only">Action</span></th>
            </tr>
          </thead>
          <tbody class="divide-y divide-(--line)">
            <tr v-for="row in board" :key="row.reservation.id">
              <td class="px-3.5 py-2.5 font-semibold text-(--ink)">{{ row.reservation.guest }}</td>
              <td class="px-3.5 py-2.5 text-(--muted) tabular-nums">{{ arrivalTime(row.reservation) }}</td>
              <td class="px-3.5 py-2.5 text-(--ink)">{{ row.reservation.room }} <span class="text-(--muted)">{{ row.reservation.roomType }}</span></td>
              <td class="px-3.5 py-2.5 text-(--ink)">{{ row.room?.statusCode ?? '—' }}</td>
              <td class="px-3.5 py-2.5">
                <span class="inline-flex rounded-[999px] px-2.5 py-0.5 text-xs font-semibold ring-1" :class="READINESS_TONE[row.readiness]">{{ row.readiness }}</span>
              </td>
              <td class="px-3.5 py-2.5 text-right">
                <template v-if="canRush(row)">
                  <span v-if="rushed.includes(row.reservation.id)" class="text-xs text-(--muted)">Rush sent</span>
                  <button
                    v-else
                    type="button"
                    class="rounded-sm border border-(--plum) px-3 py-1.5 text-xs font-semibold text-(--plum) hover:bg-(--plum-soft) disabled:opacity-50"
                    :disabled="rushingId === row.reservation.id"
                    @click="rush(row.reservation)"
                  >
                    Rush this room
                  </button>
                </template>
                <RouterLink
                  v-else-if="row.readiness === 'No room assigned'"
                  :to="{ path: '/front-desk', query: { tab: 'desk', open: row.reservation.id } }"
                  class="text-xs font-semibold text-(--plum) underline underline-offset-2"
                >
                  Assign at the desk
                </RouterLink>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Discrepancies -->
    <div v-else-if="tab === 'discrepancies'">
      <RoomDiscrepancies :today="today" @notice="notice = $event" />
    </div>

    <!-- Maintenance -->
    <div v-else-if="tab === 'maintenance'">
      <MaintenanceDeskPanel />
    </div>

    <!-- Lost and found -->
    <div v-else-if="tab === 'lost'">
      <LostFoundPanel @changed="loadStoredCount" />
    </div>
  </section>
</template>
