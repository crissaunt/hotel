<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { ArrowRight, DoorOpen, Luggage, Plus, X } from '@lucide/vue'
import { RouterLink } from 'vue-router'
import { reservations } from '@/features/front-office/stores/reservations'
import { addBellTask, advanceBellTask, bellStaffMembers, bellTasks, type BellTask, type BellTaskKind, type BellTaskStatus } from '@/features/front-office/stores/bell'
import { formatHotelTime } from '@/utils/time'

type Filter = 'Open' | BellTaskStatus | 'All'
const filters: Filter[] = ['Open', 'Pending', 'In progress', 'Done', 'All']
const activeFilter = ref<Filter>('Open')
const kinds: BellTaskKind[] = ['Arrival', 'Departure', 'Room move', 'Delivery', 'Other']

const now = ref(Date.now())
let ticker = 0
onMounted(() => { ticker = window.setInterval(() => { now.value = Date.now() }, 30000) })
onUnmounted(() => window.clearInterval(ticker))

const shown = computed(() => bellTasks.value.filter((task) => activeFilter.value === 'All'
  || (activeFilter.value === 'Open' ? task.status !== 'Done' : task.status === activeFilter.value)))
const countFor = (filter: Filter) => bellTasks.value.filter((task) => filter === 'All' || (filter === 'Open' ? task.status !== 'Done' : task.status === filter)).length

function age(task: BellTask) {
  const minutes = Math.max(0, Math.floor((now.value - new Date(task.createdAt).getTime()) / 60000))
  if (minutes < 1) return 'just now'
  return minutes < 60 ? `${minutes} min ago` : `${Math.floor(minutes / 60)} h ${minutes % 60} min ago`
}
const statusClass: Record<BellTaskStatus, string> = {
  Pending: 'bg-[#fbf0de] text-[#8a5306]',
  'In progress': 'bg-[#e8eef7] text-[#36588a]',
  Done: 'bg-[#e6f3ec] text-[#1f7a55]',
}
const actionLabel = (task: BellTask) => task.status === 'Pending' ? 'Start' : task.status === 'In progress' ? 'Done' : ''

// New task: pick an in-house room and the guest fills in; or type a room for anything else.
const inHouse = computed(() => reservations.value.filter((item) => item.status === 'In house' && item.room)
  .sort((a, b) => a.room.localeCompare(b.room, undefined, { numeric: true })))
const showForm = ref(false)
const formError = ref('')
const form = ref({ kind: 'Delivery' as BellTaskKind, room: '', guest: '', bags: '', note: '', assignedTo: '' })
function openForm() {
  form.value = { kind: 'Delivery', room: '', guest: '', bags: '', note: '', assignedTo: '' }
  formError.value = ''
  showForm.value = true
}
function pickRoom(room: string) {
  form.value.room = room
  const stay = inHouse.value.find((item) => item.room === room)
  if (stay) form.value.guest = stay.guest
}
function saveTask() {
  if (!form.value.room.trim() || !form.value.guest.trim()) {
    formError.value = 'Enter the room and the guest.'
    return
  }
  const bags = Number(form.value.bags)
  addBellTask({
    kind: form.value.kind,
    room: form.value.room.trim(),
    guest: form.value.guest.trim(),
    bags: bags > 0 ? bags : undefined,
    note: form.value.note.trim() || undefined,
    assignedTo: form.value.assignedTo,
    reservationId: inHouse.value.find((item) => item.room === form.value.room.trim())?.id,
  })
  showForm.value = false
  activeFilter.value = 'Open'
}

const field = 'mt-1 block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none'
</script>

<template>
  <section class="text-[#22182a]">
    <header class="flex flex-wrap items-end justify-between gap-[12px]">
      <div>
        <h1 class="mt-1 text-3xl font-bold tracking-[-0.02em] text-[#35004b]">Bell desk</h1>
        <p class="mt-1 text-sm text-[#675e70]">Bags up, bag collection, room moves and deliveries. Room moves appear here when a guest is transferred.</p>
      </div>
      <div class="flex flex-wrap gap-[8px]">
        <RouterLink to="/bell-desk/arrivals" class="inline-flex min-h-[38px] items-center gap-[6px] rounded-sm border border-[#35004b] px-[14px] text-sm font-semibold text-[#35004b] hover:bg-[#f1e9f5]"><DoorOpen :size="16" /> Arrivals &amp; departures</RouterLink>
        <RouterLink to="/luggage" class="inline-flex min-h-[38px] items-center gap-[6px] rounded-sm border border-[#35004b] px-[14px] text-sm font-semibold text-[#35004b] hover:bg-[#f1e9f5]"><Luggage :size="16" /> Luggage storage</RouterLink>
        <button class="inline-flex min-h-[38px] items-center gap-[6px] rounded-sm bg-[#35004b] px-[14px] text-sm font-semibold text-white hover:bg-[#4a0a66]" @click="openForm"><Plus :size="16" /> New task</button>
      </div>
    </header>

    <div class="mt-[20px] flex flex-wrap gap-[6px]" role="group" aria-label="Filter tasks">
      <button v-for="filter in filters" :key="filter" class="inline-flex items-center gap-[7px] rounded-[999px] border bg-white p-[5px_12px] text-sm" :class="activeFilter === filter ? 'border-[#35004b] bg-[#f1e9f5] font-semibold text-[#35004b]' : 'border-[#e6e0eb] text-[#22182a] hover:border-[#cbbfd6]'" :aria-pressed="activeFilter === filter" @click="activeFilter = filter">{{ filter }} <span class="tabular-nums text-[#8a8093]">{{ countFor(filter) }}</span></button>
    </div>

    <div class="mt-[16px] overflow-x-auto rounded-sm border border-[#e6e0eb] bg-white">
      <table class="w-full min-w-[820px] border-collapse text-left text-sm">
        <thead class="bg-[#f7f5f9] text-sm text-[#675e70]">
          <tr><th class="p-[10px_14px] font-semibold">Task</th><th class="p-[10px_14px] font-semibold">Room</th><th class="p-[10px_14px] font-semibold">Guest</th><th class="p-[10px_14px] font-semibold">Assigned to</th><th class="p-[10px_14px] font-semibold">Status</th><th class="p-[10px_14px]"><span class="sr-only">Action</span></th></tr>
        </thead>
        <tbody>
          <tr v-for="task in shown" :key="task.id" class="border-t border-[#e6e0eb] align-top">
            <td class="p-[10px_14px]"><span class="font-semibold">{{ task.kind }}</span><span v-if="task.bags" class="text-[#675e70]"> · {{ task.bags }} {{ task.bags === 1 ? 'bag' : 'bags' }}</span><span class="block text-xs text-[#8a8093]">{{ task.id }} · {{ age(task) }}</span><span v-if="task.note" class="mt-[2px] block text-sm text-[#675e70]">{{ task.note }}</span></td>
            <td class="p-[10px_14px] font-bold tabular-nums"><span v-if="task.fromRoom" class="inline-flex items-center gap-[4px]">{{ task.fromRoom }} <ArrowRight :size="14" class="text-[#8a8093]" /> </span>{{ task.room }}</td>
            <td class="p-[10px_14px]">{{ task.guest }}</td>
            <td class="p-[10px_14px]">
              <label class="sr-only" :for="`assign-${task.id}`">Assigned to</label>
              <select :id="`assign-${task.id}`" v-model="task.assignedTo" class="rounded-sm border border-[#e6e0eb] bg-white px-[8px] py-[5px] text-sm disabled:bg-[#f7f5f9]" :disabled="task.status === 'Done'">
                <option value="Unassigned">Unassigned</option>
                <option v-for="person in bellStaffMembers" :key="person.id" :value="person.name">{{ person.name }}</option>
              </select>
            </td>
            <td class="p-[10px_14px]"><span class="rounded-xs px-[6px] py-[2px] text-xs font-semibold" :class="statusClass[task.status]">{{ task.status }}</span><span v-if="task.doneAt" class="mt-[2px] block text-xs text-[#8a8093]">at {{ formatHotelTime(task.doneAt, { hour: '2-digit', minute: '2-digit' }) }}</span></td>
            <td class="p-[10px_14px] text-right"><button v-if="task.status !== 'Done'" class="inline-flex min-h-[32px] items-center rounded-sm border border-[#35004b] px-[12px] text-sm font-semibold text-[#35004b] hover:bg-[#f1e9f5]" @click="advanceBellTask(task)">{{ actionLabel(task) }}</button></td>
          </tr>
          <tr v-if="!shown.length"><td colspan="6" class="p-[40px_16px] text-center text-[#675e70]">No tasks here.</td></tr>
        </tbody>
      </table>
    </div>
    <p class="mt-[10px] text-xs text-[#8a8093]">Bell tasks are kept in this browser only and reset when the page reloads.</p>

    <div v-if="showForm" class="fixed inset-0 z-[60] flex items-center justify-center bg-[rgb(34_24_42_/_32%)] p-[16px]" @click.self="showForm = false">
      <section class="w-[min(100%,480px)] rounded-sm border border-[#e6e0eb] bg-white p-[22px] shadow-[0_18px_55px_rgb(34_24_42/18%)]" role="dialog" aria-modal="true" aria-labelledby="bell-task-title">
        <header class="flex items-start justify-between"><h2 id="bell-task-title" class="text-xl font-bold text-[#35004b]">New bell task</h2><button class="rounded-sm p-[6px] text-[#675e70] hover:bg-[#f7f5f9]" aria-label="Close" @click="showForm = false"><X :size="18" /></button></header>
        <div class="mt-[14px] grid gap-[12px] sm:grid-cols-2">
          <label class="block text-sm font-semibold text-[#675e70]">Task<select v-model="form.kind" :class="field"><option v-for="kind in kinds" :key="kind">{{ kind }}</option></select></label>
          <label class="block text-sm font-semibold text-[#675e70]">Room<input v-model="form.room" :class="field" list="bell-in-house-rooms" placeholder="e.g. 204" @change="pickRoom(form.room)" /><datalist id="bell-in-house-rooms"><option v-for="stay in inHouse" :key="stay.id" :value="stay.room">{{ stay.guest }}</option></datalist></label>
          <label class="block text-sm font-semibold text-[#675e70] sm:col-span-2">Guest<input v-model="form.guest" :class="field" /></label>
          <label class="block text-sm font-semibold text-[#675e70]">Bags<input v-model="form.bags" type="number" min="0" :class="field" /></label>
          <label class="block text-sm font-semibold text-[#675e70]">Assign to<select v-model="form.assignedTo" :class="field"><option value="">Unassigned</option><option v-for="person in bellStaffMembers" :key="person.id" :value="person.name">{{ person.name }}</option></select></label>
          <label class="block text-sm font-semibold text-[#675e70] sm:col-span-2">Note<input v-model="form.note" :class="field" placeholder="e.g. Fragile, guest waiting in lobby" /></label>
        </div>
        <p v-if="formError" role="alert" class="mt-[12px] text-sm text-[#8f1d31]">{{ formError }}</p>
        <footer class="mt-[18px] flex justify-end gap-[8px]"><button class="min-h-[38px] rounded-sm border border-[#e6e0eb] px-[14px] text-sm hover:bg-[#f7f5f9]" @click="showForm = false">Cancel</button><button class="min-h-[38px] rounded-sm bg-[#35004b] px-[14px] text-sm font-semibold text-white hover:bg-[#4a0a66]" @click="saveTask">Create task</button></footer>
      </section>
    </div>
  </section>
</template>
