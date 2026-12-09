<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { reservations } from '@/features/front-office/stores/reservations'
import { api } from '@/api/frontOffice'
import { saveAndReload } from '@/features/front-office/stores/frontOfficeData'
import { housekeepingInspections, housekeepingPublicSpaces, housekeepingRooms, type HousekeepingRoom, type HousekeepingTaskState, guestServiceRequestClass, guestServiceRequests, roomStatusCode, roomStatusCodeClass, roomStatusCodes } from '@/features/housekeeping/stores/housekeeping'
import { hotelTimeKey } from '@/utils/time'

type FloorTab = 'Rooms' | 'Public spaces' | 'Inspections'
const activeTab = ref<FloorTab>('Rooms')
const roomToFinish = ref<HousekeepingRoom | null>(null)
const roomToInspect = ref<HousekeepingRoom | null>(null)
const inspectionForm = ref({ score: '' as number | '', inspector: 'Adwoa Manu', note: '' })
const search = ref('')
const statusFilter = ref('All statuses')
const floorFilter = ref('All floors')
const tabs: FloorTab[] = ['Rooms', 'Public spaces', 'Inspections']
const statusOptions = ['All statuses', 'Occupied', 'Cleaning', 'Dirty', 'Pick up', 'Vacant', 'Inspection', 'Do not disturb', 'Make up room']
const floorOptions = computed(() => ['All floors', ...[...new Set(housekeepingRooms.value.map((room) => room.floor))].sort((a, b) => a - b).map((floor) => `Floor ${floor}`)])
const inHouseRooms = computed(() => new Set(reservations.value.filter((stay) => stay.status === 'In house').map((stay) => stay.room)))
function displayStatus(room: HousekeepingRoom) {
  if (room.taskState !== 'Clean') return room.taskState
  return inHouseRooms.value.has(room.number) || room.occupancy === 'Occupied' ? 'Occupied' : 'Vacant'
}
const filteredRooms = computed(() => housekeepingRooms.value.filter((room) => {
  const query = search.value.trim().toLowerCase()
  const status = displayStatus(room)
  const floor = floorFilter.value === 'All floors' || floorFilter.value === `Floor ${room.floor}`
  const request = guestServiceRequests.find((item) => item.code === room.serviceRequest)?.label
  return floor
    && (statusFilter.value === 'All statuses' || status === statusFilter.value || request === statusFilter.value)
    && (!query || room.number.toLowerCase().includes(query))
  // Make up room (MUR) requests go to the top of the board: the guest is waiting for them.
}).sort((a, b) => Number(b.serviceRequest === 'MUR') - Number(a.serviceRequest === 'MUR')))
// A Do not disturb (DND) room is skipped: housekeeping does not enter until the guest lifts it.
function isDnd(room: HousekeepingRoom) {
  return room.serviceRequest === 'DND'
}
const inspectionQueue = computed(() => housekeepingRooms.value.filter((room) => room.taskState === 'Inspection'))

function timestamp() {
  return hotelTimeKey()
}
// Room states are saved to the API; the reload refreshes every screen that shows room status.
const roomError = ref('')
async function saveRoomState(room: HousekeepingRoom, state: HousekeepingTaskState) {
  if (!room.id) return
  const roomId = room.id
  roomError.value = await saveAndReload(() => api.updateRoom(roomId, { housekeeping_status: state }))
}
function markDirty(room: HousekeepingRoom) {
  return saveRoomState(room, 'Dirty')
}
function updatePublicSpace(space: typeof housekeepingPublicSpaces.value[number], state: HousekeepingTaskState) {
  space.taskState = state
  space.updatedAt = timestamp()
}
// A clean room that only needs a quick touch-up before it can be sold (PU).
function markPickUp(room: HousekeepingRoom) {
  return saveRoomState(room, 'Pick up')
}
function startRoom(room: HousekeepingRoom) {
  return saveRoomState(room, 'Cleaning')
}
function finishRoom(room: HousekeepingRoom) {
  return saveRoomState(room, 'Inspection')
}
async function confirmFinishRoom() {
  if (!roomToFinish.value) return
  await finishRoom(roomToFinish.value)
  roomToFinish.value = null
}
function inspectRoom(room: HousekeepingRoom) {
  roomToInspect.value = room
  inspectionForm.value = { score: '', inspector: 'Adwoa Manu', note: '' }
}
async function confirmInspection() {
  const score = Number(inspectionForm.value.score)
  if (!roomToInspect.value || inspectionForm.value.score === '' || !Number.isFinite(score) || score < 0 || score > 100) return
  const room = roomToInspect.value
  housekeepingInspections.value.unshift({
    id: `INS-${Date.now().toString(36).toUpperCase()}`,
    room: room.number,
    score,
    inspector: inspectionForm.value.inspector.trim() || 'Unassigned',
    inspectedAt: new Date().toISOString(),
    note: inspectionForm.value.note.trim(),
  })
  // A passed inspection makes the room clean (ready to sell); a failed one sends it back to dirty.
  await saveRoomState(room, score >= 80 ? 'Clean' : 'Dirty')
  roomToInspect.value = null
}
function statusClass(status: string) {
  return {
    Occupied: 'bg-[#dcf7eb] text-[#207a50]',
    Cleaning: 'bg-[#e1eeff] text-[#3971b9]',
    Dirty: 'bg-[#fff0c2] text-[#916b18]',
    Vacant: 'bg-[#f1edf5] text-[#777080]',
    Inspection: 'bg-[#f0e5ff] text-[#7351a4]',
    'Pick up': 'bg-[#fdf1d9] text-[#7a5d16]',
    Clean: 'bg-[#dcf7eb] text-[#207a50]',
  }[status] || 'bg-[#f1edf5] text-[#777080]'
}
function dotClass(status: string) {
  return {
    Occupied: 'bg-[#42c98a]', Cleaning: 'bg-[#5890e2]', Dirty: 'bg-[#eeae3e]',
    Vacant: 'bg-[#b7a7c9]', Inspection: 'bg-[#9b6bd1]', 'Pick up': 'bg-[#d9a441]', Clean: 'bg-[#42c98a]',
  }[status] || 'bg-[#b7a7c9]'
}
</script>

<template>
  <section class="space-y-4">
    <header>
      <p class="text-sm leading-[1.4] font-medium text-[#675e70]">Housekeeping &amp; Maintenance <span class="px-1 text-[#c3bcc9]">/</span> Floor</p>
      <h1 class="mt-1 font-serif text-3xl font-medium tracking-[-0.035em] text-[#30243e]">Floor operations</h1>
    </header>
    <p v-if="roomError" class="rounded-md border border-[#f0d4d4] bg-[#fdf3f3] px-3 py-2 text-xs text-[#a25454]" role="alert">{{ roomError }}</p>

    <div class="overflow-hidden rounded-lg border border-[#e6e9ed] bg-white">
      <nav class="flex flex-wrap gap-1 border-b border-[#e8ebef] bg-[#f8fafc] p-2" aria-label="Housekeeping areas">
        <button v-for="tab in tabs" :key="tab" class="rounded-md px-3 py-2 text-xs font-medium" :class="activeTab === tab ? 'border border-[#e2e6eb] bg-white text-[#26323c] shadow-sm' : 'text-[#697681] hover:bg-white'" @click="activeTab = tab">{{ tab }}</button>
      </nav>

      <div v-if="activeTab === 'Rooms'" class="p-2.5">
        <div class="mb-2 grid gap-2 sm:grid-cols-[minmax(150px,1fr)_minmax(140px,1fr)_minmax(130px,1fr)_auto]">
          <label class="flex min-h-[38px] w-[min(320px,100%)] items-center gap-[8px] border border-[#e6e0eb] rounded-sm bg-white px-[10px] text-[#675e70] focus-within:border-[#35004b] focus-within:shadow-[0_0_0_3px_#f1e9f5] [&_input]:w-full [&_input]:border-0 [&_input]:bg-transparent [&_input]:text-sm [&_input]:text-[#22182a] [&_input]:outline-none"><span aria-hidden="true">⌕</span><span class="sr-only">Search room numbers</span><input v-model="search" placeholder="Search room numbers..." /></label>
          <select v-model="statusFilter" class="w-full appearance-none border border-[#ece7ee] rounded-sm bg-white p-[8px_30px_8px_10px] text-[#22182a] text-sm outline-none focus:border-[#b79bcf] focus:shadow-[0_0_0_2px_#8c69ab1a]"><option v-for="status in statusOptions" :key="status" :value="status">{{ status === 'All statuses' ? 'Filter by status' : status }}</option></select>
          <select v-model="floorFilter" class="w-full appearance-none border border-[#ece7ee] rounded-sm bg-white p-[8px_30px_8px_10px] text-[#22182a] text-sm outline-none focus:border-[#b79bcf] focus:shadow-[0_0_0_2px_#8c69ab1a]"><option v-for="floor in floorOptions" :key="floor" :value="floor">{{ floor === 'All floors' ? 'Filter by floor' : floor }}</option></select>
          <span class="self-center text-xs text-[#687681]">Filtered: {{ filteredRooms.length }}</span>
        </div>

        <div class="mb-2 flex flex-wrap items-center gap-1.5 text-xs text-[#6c777d]"><span class="font-semibold text-[#4d5a61]">Room status codes:</span><span v-for="item in roomStatusCodes" :key="item.code" class="inline-flex items-center gap-1 rounded-full border border-[#eceee9] bg-white px-1.5 py-0.5" :title="item.meaning"><b class="rounded px-1 font-semibold" :class="roomStatusCodeClass(item.code)">{{ item.code }}</b>{{ item.label }}</span><span class="ml-1 font-semibold text-[#4d5a61]">Guest requests:</span><span v-for="item in guestServiceRequests" :key="item.code" class="inline-flex items-center gap-1 rounded-full border border-[#eceee9] bg-white px-1.5 py-0.5" :title="item.meaning"><b class="rounded px-1 font-semibold" :class="guestServiceRequestClass(item.code)">{{ item.code }}</b>{{ item.label }}</span></div>
        <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-5 2xl:grid-cols-7">
          <article v-for="room in filteredRooms" :key="room.number" class="rounded-xl border border-[#e7e9ed] bg-white p-2 shadow-[0_1px_3px_rgba(35,45,55,0.04)]">
            <div class="flex items-start justify-between"><div><h2 class="flex items-center gap-1.5 text-xs font-semibold leading-4 text-[#222c33]">{{ room.number }}<b class="rounded px-1 py-0.5 text-xs font-semibold leading-none" :class="roomStatusCodeClass(roomStatusCode(room.number))">{{ roomStatusCode(room.number) }}</b><b v-if="room.serviceRequest" class="rounded px-1 py-0.5 text-xs font-semibold leading-none" :class="guestServiceRequestClass(room.serviceRequest)" :title="guestServiceRequests.find((item) => item.code === room.serviceRequest)?.label">{{ room.serviceRequest }}</b></h2><p class="text-xs text-[#818b93]">F{{ room.floor }} · {{ room.type }}</p></div><span v-if="room.alert" class="text-sm leading-4 text-[#4c5660]">!</span></div>
            <div class="mt-2 inline-flex items-center gap-1 rounded-full px-1.5 py-0.5 text-xs" :class="statusClass(displayStatus(room))"><i class="size-2 rounded-full" :class="dotClass(displayStatus(room))" />{{ displayStatus(room) }}</div>
            <p class="mt-1.5 text-xs text-[#929aa1]">{{ room.updatedAt }}</p>
            <div class="mt-2 grid grid-cols-2 gap-1"><button class="rounded-md bg-[#fff1bf] px-1 py-2 text-xs font-medium text-[#79601c] hover:bg-[#ffe99c]" @click="markDirty(room)">Dirty</button><button class="rounded-md bg-[#dfebff] px-1 py-2 text-xs font-medium text-[#345995] hover:bg-[#cbdcff]" :disabled="room.taskState === 'Cleaning' || isDnd(room)" :title="isDnd(room) ? 'Guest asked not to be disturbed' : undefined" @click="startRoom(room)">{{ room.taskState === 'Cleaning' ? 'Started' : 'Start' }}</button><button class="rounded-md bg-[#d9f8e9] px-1 py-2 text-xs font-medium text-[#246b4c] hover:bg-[#c6f2dc]" :disabled="room.taskState === 'Clean' || room.taskState === 'Inspection' || isDnd(room)" @click="roomToFinish = room">Done</button><button class="rounded-md bg-[#f2e3ff] px-1 py-2 text-xs font-medium text-[#67418a] hover:bg-[#e8d2ff]" :disabled="room.taskState !== 'Inspection'" @click="inspectRoom(room)">Inspect</button><button class="col-span-2 rounded-md border border-[#f0e2bd] bg-[#fffaf0] px-1 py-1.5 text-xs font-medium text-[#7a5d16] hover:bg-[#fdf1d9]" :disabled="room.taskState !== 'Clean' || isDnd(room)" title="Clean room that needs a quick touch-up before it is sold" @click="markPickUp(room)">Pick up</button></div>
            <p v-if="isDnd(room)" class="mt-1 text-xs text-[#8f3b3b]">Do not disturb: skip this room.</p><p v-else-if="room.serviceRequest === 'MUR'" class="mt-1 text-xs text-[#2f5f8a]">Guest asked for the room to be made up.</p>
          </article>
        </div>
      </div>

      <div v-else-if="activeTab === 'Public spaces'" class="grid grid-cols-2 gap-2 p-3 sm:grid-cols-4">
        <article v-for="space in housekeepingPublicSpaces" :key="space.name" class="rounded-xl border border-[#e7e9ed] p-3">
          <h2 class="text-xs font-semibold text-[#26323c]">{{ space.name }}</h2><span class="mt-2 inline-flex rounded-full px-2 py-1 text-xs" :class="statusClass(space.taskState)">{{ space.taskState }}</span><p class="mt-2 text-xs text-[#929aa1]">{{ space.updatedAt }}</p>
          <div class="mt-3 grid grid-cols-2 gap-1"><button class="rounded-md bg-[#fff1bf] px-2 py-2 text-xs text-[#79601c]" @click="updatePublicSpace(space, 'Dirty')">Dirty</button><button class="rounded-md bg-[#dfebff] px-2 py-2 text-xs text-[#345995]" @click="updatePublicSpace(space, 'Cleaning')">Start</button><button class="rounded-md bg-[#d9f8e9] px-2 py-2 text-xs text-[#246b4c]" @click="updatePublicSpace(space, 'Inspection')">Done</button><button class="rounded-md bg-[#f2e3ff] px-2 py-2 text-xs text-[#67418a]" @click="updatePublicSpace(space, 'Clean')">Inspect</button></div>
        </article>
      </div>

      <div v-else class="overflow-x-auto p-3">
        <table class="w-full min-w-[420px] border-collapse text-left"><thead class="bg-[#f8fafc] text-xs uppercase tracking-[0.08em] text-[#818b93]"><tr><th class="px-3 py-2">Room</th><th class="px-3 py-2">Floor</th><th class="px-3 py-2">Task</th><th class="px-3 py-2">Updated</th><th class="px-3 py-2">Action</th></tr></thead><tbody><tr v-for="room in inspectionQueue" :key="room.number" class="border-t border-[#edf0f3] text-xs text-[#46515a]"><td class="px-3 py-2 font-medium">{{ room.number }}</td><td class="px-3 py-2">Floor {{ room.floor }}</td><td class="px-3 py-2">Ready for inspection</td><td class="px-3 py-2">{{ room.updatedAt }}</td><td class="px-3 py-2"><button class="rounded-md bg-[#f2e3ff] px-3 py-1.5 text-xs font-medium text-[#67418a]" @click="inspectRoom(room)">Inspect</button></td></tr><tr v-if="inspectionQueue.length === 0"><td colspan="5" class="px-3 py-10 text-center text-xs text-[#818b93]">No rooms waiting for inspection.</td></tr></tbody></table>
      </div>
    </div>

    <div v-if="roomToFinish" class="fixed inset-0 z-[60] flex items-center justify-center overflow-y-auto bg-[rgb(24_34_39_/_38%)] p-[16px]" @click.self="roomToFinish = null">
      <section class="w-[min(100%,460px)] border border-[#e6e0eb] rounded-sm bg-white p-[22px] text-[#22182a] shadow-[0_18px_55px_rgb(34_24_42/18%)] max-[420px]:p-[18px] max-w-[430px] text-left" role="dialog" aria-modal="true" aria-labelledby="finish-room-title">
        <header class="flex items-start justify-between gap-3">
          <h2 id="finish-room-title" class="text-base font-semibold text-[#30243e]">Finish room {{ roomToFinish.number }}?</h2>
          <button class="rounded-md p-1 text-[#8c858f] hover:bg-[#f4f0f5]" aria-label="Close confirmation" @click="roomToFinish = null">×</button>
        </header>
        <p class="mt-3 text-xs text-[#727d84]">Nothing comes off stock.</p>
        <footer class="mt-5 flex justify-end gap-2">
          <button class="inline-flex min-h-[38px] items-center justify-center gap-[6px] border border-[#e6e0eb] rounded-sm bg-white px-[14px] text-sm font-medium text-[#22182a] hover:bg-[#f7f5f9]" @click="roomToFinish = null">Cancel</button>
          <button class="inline-flex min-h-[38px] items-center justify-center gap-[6px] border border-[#35004b] rounded-sm bg-[#35004b] px-[14px] text-sm font-semibold whitespace-nowrap text-white hover:enabled:bg-[#4a0a66] disabled:cursor-not-allowed disabled:opacity-[.45] in-data-shell:border-[#35004b] in-data-shell:bg-[#35004b] in-data-shell:text-white in-data-shell:enabled:hover:border-[#4a0a66] in-data-shell:enabled:hover:bg-[#4a0a66]" @click="confirmFinishRoom">Finish</button>
        </footer>
      </section>
    </div>

    <div v-if="roomToInspect" class="fixed inset-0 z-[60] flex items-center justify-center overflow-y-auto bg-[rgb(24_34_39_/_38%)] p-[16px]" @click.self="roomToInspect = null">
      <section class="w-[min(100%,460px)] border border-[#e6e0eb] rounded-sm bg-white p-[22px] text-[#22182a] shadow-[0_18px_55px_rgb(34_24_42/18%)] max-[420px]:p-[18px] max-w-[430px] text-left" role="dialog" aria-modal="true" aria-labelledby="inspect-room-title">
        <header class="flex items-start justify-between gap-3"><div><p class="text-sm leading-[1.4] font-medium text-[#675e70]">Room inspection</p><h2 id="inspect-room-title" class="mt-1 font-serif text-xl text-[#30243e]">Inspect room {{ roomToInspect.number }}</h2></div><button class="rounded-md p-1 text-[#8c858f]" aria-label="Close inspection" @click="roomToInspect = null">×</button></header>
        <div class="mt-4 grid gap-3 sm:grid-cols-2"><label class="block text-sm font-semibold text-[#675e70]">Score (0–100)<input v-model.number="inspectionForm.score" class="block h-[40px] w-full border border-[#e6e0eb] rounded-sm bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none mt-1" type="number" min="0" max="100" placeholder="Enter score" /></label><label class="block text-sm font-semibold text-[#675e70]">Inspector<input v-model="inspectionForm.inspector" class="block h-[40px] w-full border border-[#e6e0eb] rounded-sm bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none mt-1" /></label><label class="block text-sm font-semibold text-[#675e70] sm:col-span-2">Notes<textarea v-model="inspectionForm.note" class="block h-[40px] w-full border border-[#e6e0eb] rounded-sm bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none mt-1 min-h-20 py-2" placeholder="Optional inspection notes" /></label></div>
        <p class="mt-2 text-xs text-[#82909a]">Passing the inspection marks the room clean and ready to sell.</p><footer class="mt-5 flex justify-end gap-2"><button class="inline-flex min-h-[38px] items-center justify-center gap-[6px] border border-[#e6e0eb] rounded-sm bg-white px-[14px] text-sm font-medium text-[#22182a] hover:bg-[#f7f5f9]" @click="roomToInspect = null">Cancel</button><button class="inline-flex min-h-[38px] items-center justify-center gap-[6px] border border-[#35004b] rounded-sm bg-[#35004b] px-[14px] text-sm font-semibold whitespace-nowrap text-white hover:enabled:bg-[#4a0a66] disabled:cursor-not-allowed disabled:opacity-[.45] in-data-shell:border-[#35004b] in-data-shell:bg-[#35004b] in-data-shell:text-white in-data-shell:enabled:hover:border-[#4a0a66] in-data-shell:enabled:hover:bg-[#4a0a66]" :disabled="inspectionForm.score === '' || inspectionForm.score < 0 || inspectionForm.score > 100" @click="confirmInspection">Save inspection</button></footer>
      </section>
    </div>
  </section>
</template>
