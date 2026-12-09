<script setup lang="ts">
import { computed, ref } from 'vue'
import { Check, LogIn, LogOut, Package } from '@lucide/vue'
import { RouterLink } from 'vue-router'
import { reservations, type Reservation } from '@/features/front-office/stores/reservations'
import { businessDate } from '@/features/front-office/stores/nightAudit'
import { addBellTask, hasOpenTask, type BellTaskKind } from '@/features/front-office/stores/bell'
import { formatHotelDate } from '@/utils/time'

type Tab = 'Arrivals' | 'Departures' | 'In house'
const tabs: Tab[] = ['Arrivals', 'Departures', 'In house']
const activeTab = ref<Tab>('Arrivals')
const search = ref('')
const notice = ref('')

const today = computed(() => businessDate.value)
const byRoom = (a: Reservation, b: Reservation) => (a.room || '~').localeCompare(b.room || '~', undefined, { numeric: true })

// Bell staff only need who is coming, who is leaving and who is staying today. No rates or bills are shown here.
const arrivals = computed(() => reservations.value
  .filter((item) => item.checkIn === today.value && ['Pending', 'Confirmed', 'In house'].includes(item.status))
  .sort((a, b) => (a.arrivalTime || '99').localeCompare(b.arrivalTime || '99')))
const departures = computed(() => reservations.value
  .filter((item) => item.checkOut === today.value && ['In house', 'Checked out'].includes(item.status))
  .sort(byRoom))
const inHouse = computed(() => reservations.value.filter((item) => item.status === 'In house').sort(byRoom))

const rows = computed(() => {
  const list = activeTab.value === 'Arrivals' ? arrivals.value : activeTab.value === 'Departures' ? departures.value : inHouse.value
  const query = search.value.trim().toLowerCase()
  return query ? list.filter((item) => [item.guest, item.room, item.id].some((value) => (value || '').toLowerCase().includes(query))) : list
})
const counts = computed<Record<Tab, number>>(() => ({ Arrivals: arrivals.value.length, Departures: departures.value.length, 'In house': inHouse.value.length }))

function partySize(item: Reservation) {
  const total = (item.adults || 0) + (item.children || 0)
  return total ? `${total} ${total === 1 ? 'guest' : 'guests'}` : '—'
}

const actionFor: Record<Tab, { kind: BellTaskKind; label: string; done: string }> = {
  Arrivals: { kind: 'Arrival', label: 'Bags up', done: 'Bags-up task created' },
  Departures: { kind: 'Departure', label: 'Collect bags', done: 'Collection task created' },
  'In house': { kind: 'Delivery', label: 'Delivery', done: 'Delivery task created' },
}

function canCreate(item: Reservation) {
  if (activeTab.value === 'Departures' && item.status === 'Checked out') return false
  return !hasOpenTask(actionFor[activeTab.value].kind, item.id)
}

function buttonLabel(item: Reservation) {
  if (activeTab.value === 'Departures' && item.status === 'Checked out') return 'Left'
  return canCreate(item) ? actionFor[activeTab.value].label : 'Task open'
}

function createTask(item: Reservation) {
  const action = actionFor[activeTab.value]
  addBellTask({
    kind: action.kind,
    room: item.room || 'Not assigned',
    guest: item.guest,
    reservationId: item.id,
    note: action.kind === 'Arrival' && item.arrivalTime ? `Arriving around ${item.arrivalTime}` : undefined,
  })
  notice.value = `${action.done} for ${item.guest}. It is on the Bell desk list.`
  window.setTimeout(() => { notice.value = '' }, 4000)
}
</script>

<template>
  <section class="text-[#22182a]">
    <header>
      <p class="text-sm font-medium text-[#675e70]">Front Office Operations <span class="px-1 text-[#c3bcc9]">/</span> <RouterLink to="/bell-desk" class="hover:underline">Bell desk</RouterLink> <span class="px-1 text-[#c3bcc9]">/</span> Arrivals &amp; departures</p>
      <h1 class="mt-1 text-3xl font-bold tracking-[-0.02em] text-[#35004b]">Arrivals &amp; departures</h1>
      <p class="mt-1 text-sm text-[#675e70]">{{ formatHotelDate(today, { weekday: 'long', day: 'numeric', month: 'long' }) }}. Room numbers are for bell staff only. Never say a guest's room number out loud.</p>
    </header>

    <div v-if="notice" role="status" class="mt-[16px] flex items-center gap-[8px] rounded-sm bg-[#e6f3ec] p-[10px_14px] text-sm text-[#17603f]"><Check :size="16" />{{ notice }}</div>

    <div class="mt-[20px] flex flex-wrap items-center gap-[10px]">
      <div class="inline-flex rounded-sm bg-[#f1eef4] p-[3px]" role="tablist" aria-label="Lists">
        <button v-for="tab in tabs" :key="tab" role="tab" class="inline-flex items-center gap-[6px] rounded-sm px-[12px] py-[6px] text-sm" :class="activeTab === tab ? 'bg-white font-semibold text-[#35004b] shadow-[0_1px_2px_rgb(34_24_42/12%)]' : 'text-[#675e70] hover:text-[#22182a]'" :aria-selected="activeTab === tab" @click="activeTab = tab">
          <LogIn v-if="tab === 'Arrivals'" :size="14" /><LogOut v-else-if="tab === 'Departures'" :size="14" /><Package v-else :size="14" />
          {{ tab }} <span class="tabular-nums text-[#8a8093]">{{ counts[tab] }}</span>
        </button>
      </div>
      <label class="ml-auto flex w-[min(320px,100%)] items-center gap-[8px] rounded-sm border border-[#e6e0eb] bg-white px-[12px] py-[7px] focus-within:border-[#35004b]"><span class="sr-only">Search</span><input v-model="search" class="w-full bg-transparent text-sm outline-none" placeholder="Guest, room or confirmation no." /></label>
    </div>

    <div class="mt-[16px] overflow-x-auto rounded-sm border border-[#e6e0eb] bg-white">
      <table class="w-full min-w-[680px] border-collapse text-left text-sm">
        <thead class="bg-[#f7f5f9] text-sm text-[#675e70]">
          <tr>
            <th class="p-[10px_14px] font-semibold">Room</th>
            <th class="p-[10px_14px] font-semibold">Guest</th>
            <th class="p-[10px_14px] font-semibold">Party</th>
            <th class="p-[10px_14px] font-semibold">{{ activeTab === 'Arrivals' ? 'Arriving' : activeTab === 'Departures' ? 'Status' : 'Leaving' }}</th>
            <th class="p-[10px_14px]"><span class="sr-only">Action</span></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="item in rows" :key="item.id" class="border-t border-[#e6e0eb]">
            <td class="p-[10px_14px] text-lg font-bold tabular-nums">{{ item.room || '—' }}</td>
            <td class="p-[10px_14px]"><span class="font-semibold">{{ item.guest }}</span><span class="block text-xs text-[#8a8093]">{{ item.id }}</span></td>
            <td class="p-[10px_14px] text-[#675e70]">{{ partySize(item) }}</td>
            <td class="p-[10px_14px] text-[#675e70]">
              <template v-if="activeTab === 'Arrivals'">{{ item.arrivalTime || 'Time not given' }}<span v-if="item.status === 'In house'" class="ml-[6px] rounded-xs bg-[#e8eef7] px-[5px] text-xs font-semibold text-[#36588a]">Checked in</span></template>
              <template v-else-if="activeTab === 'Departures'">{{ item.status === 'Checked out' ? 'Checked out' : 'Still in room' }}</template>
              <template v-else>{{ formatHotelDate(item.checkOut, { day: 'numeric', month: 'short' }) }}</template>
            </td>
            <td class="p-[10px_14px] text-right">
              <button class="inline-flex min-h-[34px] items-center rounded-sm border px-[12px] text-sm font-semibold disabled:cursor-default" :class="canCreate(item) ? 'border-[#35004b] bg-[#35004b] text-white hover:bg-[#4a0a66]' : 'border-[#e6e0eb] bg-white text-[#8a8093]'" :disabled="!canCreate(item)" @click="createTask(item)">{{ buttonLabel(item) }}</button>
            </td>
          </tr>
          <tr v-if="!rows.length"><td colspan="5" class="p-[40px_16px] text-center text-[#675e70]">No {{ activeTab.toLowerCase() }} {{ activeTab === 'In house' ? 'guests' : 'today' }}.</td></tr>
        </tbody>
      </table>
    </div>
  </section>
</template>
