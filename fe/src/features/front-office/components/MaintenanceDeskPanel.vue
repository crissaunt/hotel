<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { housekeepingDeskApi, type MaintenanceCategory, type MaintenancePriority } from '@/api/housekeepingDesk'
import { saveAndReload } from '@/features/front-office/stores/frontOfficeData'
import { housekeepingRooms, maintenanceRequests } from '@/features/housekeeping/stores/housekeeping'
import { formatHotelTime } from '@/utils/time'

const CATEGORIES: MaintenanceCategory[] = ['Electrical', 'HVAC', 'Plumbing', 'Carpentry', 'Appliance', 'General']
const PRIORITIES: MaintenancePriority[] = ['Low', 'Normal', 'High']
const OCCUPIED = ['OC', 'OD', 'OI']

const mode = ref<'room' | 'area'>('room')
const roomId = ref<number | null>(null)
const areaName = ref('')
const category = ref<MaintenanceCategory>('General')
const priority = ref<MaintenancePriority>('Normal')
const description = ref('')
const blocksRoom = ref(true)
const blocksTouched = ref(false)
const error = ref('')
const notice = ref('')
const saving = ref(false)
const filter = ref<'open' | 'completed'>('open')

const rooms = computed(() => [...housekeepingRooms.value].filter((room) => room.id !== undefined).sort((a, b) => a.number.localeCompare(b.number, undefined, { numeric: true })))

// Taking a room out of service is the default for a vacant room, and off for one with a guest in it.
watch(roomId, (id) => {
  if (blocksTouched.value) return
  const room = housekeepingRooms.value.find((item) => item.id === id)
  blocksRoom.value = !(room?.statusCode && OCCUPIED.includes(room.statusCode))
})

const hint = computed(() => {
  const room = housekeepingRooms.value.find((item) => item.id === roomId.value)
  if (mode.value === 'area') return 'Areas are not rooms, so they never change room status.'
  if (!room) return 'Pick a room to see whether it can be taken out of service.'
  return room.statusCode && OCCUPIED.includes(room.statusCode)
    ? 'This room has a guest in it. Leave it in service unless the guest must move.'
    : 'Vacant rooms are taken out of service by default until the repair is signed off.'
})

const listed = computed(() => maintenanceRequests.value.filter((request) => (filter.value === 'open' ? request.status !== 'Completed' : request.status === 'Completed')))

function resetForm() {
  roomId.value = null
  areaName.value = ''
  category.value = 'General'
  priority.value = 'Normal'
  description.value = ''
  blocksTouched.value = false
  blocksRoom.value = true
}

async function submit() {
  error.value = ''
  notice.value = ''
  if (mode.value === 'room' && roomId.value === null) return (error.value = 'Choose the room.')
  if (mode.value === 'area' && !areaName.value.trim()) return (error.value = 'Name the area.')
  if (!description.value.trim()) return (error.value = 'Describe the problem.')

  const body = mode.value === 'room'
    ? { room_id: roomId.value ?? undefined, category: category.value, priority: priority.value, description: description.value.trim(), blocks_room: blocksRoom.value }
    : { area_name: areaName.value.trim(), category: category.value, priority: priority.value, description: description.value.trim(), blocks_room: false }

  saving.value = true
  const problem = await saveAndReload(() => housekeepingDeskApi.maintenance.create(body), 'The request could not be saved.')
  saving.value = false
  if (problem) return (error.value = problem)
  notice.value = 'Request reported.'
  resetForm()
}

function requestRoom(request: { room: string }) {
  return request.room || 'No room'
}

function reportedAt(value: string) {
  return value ? formatHotelTime(value, { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' }) : '—'
}
</script>

<template>
  <div class="grid gap-6 lg:grid-cols-[360px_1fr]">
    <form class="space-y-4 rounded-md border border-slate-200 p-4" @submit.prevent="submit">
      <h2 class="text-sm font-semibold text-slate-900">Report a problem</h2>

      <div class="flex gap-4 text-sm">
        <label class="flex items-center gap-2"><input v-model="mode" type="radio" value="room" /> Room</label>
        <label class="flex items-center gap-2"><input v-model="mode" type="radio" value="area" /> Area</label>
      </div>

      <label v-if="mode === 'room'" class="block text-sm">
        <span class="font-medium text-slate-700">Room</span>
        <select v-model="roomId" class="mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5">
          <option :value="null">Choose a room</option>
          <option v-for="room in rooms" :key="room.id" :value="room.id">{{ room.number }} · {{ room.type }}</option>
        </select>
      </label>
      <label v-else class="block text-sm">
        <span class="font-medium text-slate-700">Area</span>
        <input v-model="areaName" class="mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5" placeholder="Lobby, pool deck, corridor 3" />
      </label>

      <div class="grid grid-cols-2 gap-3">
        <label class="block text-sm">
          <span class="font-medium text-slate-700">Category</span>
          <select v-model="category" class="mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5">
            <option v-for="item in CATEGORIES" :key="item" :value="item">{{ item }}</option>
          </select>
        </label>
        <label class="block text-sm">
          <span class="font-medium text-slate-700">Priority</span>
          <select v-model="priority" class="mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5">
            <option v-for="item in PRIORITIES" :key="item" :value="item">{{ item }}</option>
          </select>
        </label>
      </div>

      <label class="block text-sm">
        <span class="font-medium text-slate-700">Description</span>
        <textarea v-model="description" rows="3" class="mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5"></textarea>
      </label>

      <label v-if="mode === 'room'" class="flex items-start gap-2 text-sm">
        <input v-model="blocksRoom" type="checkbox" class="mt-1" @change="blocksTouched = true" />
        <span>
          <span class="font-medium text-slate-700">Take the room out of service until it's fixed</span>
          <span class="block text-xs text-slate-500">{{ hint }}</span>
        </span>
      </label>

      <p v-if="error" class="rounded-md bg-red-50 px-3 py-2 text-sm text-red-700" role="alert">{{ error }}</p>
      <p v-if="notice" class="rounded-md bg-emerald-50 px-3 py-2 text-sm text-emerald-800">{{ notice }}</p>

      <button type="submit" class="w-full rounded-md bg-slate-900 px-3 py-2 text-sm font-medium text-white disabled:opacity-50" :disabled="saving">
        {{ saving ? 'Saving…' : 'Report problem' }}
      </button>
    </form>

    <div class="space-y-3">
      <div class="flex gap-2 text-sm">
        <button type="button" class="rounded-md px-3 py-1.5" :class="filter === 'open' ? 'bg-slate-900 text-white' : 'border border-slate-300'" @click="filter = 'open'">Open</button>
        <button type="button" class="rounded-md px-3 py-1.5" :class="filter === 'completed' ? 'bg-slate-900 text-white' : 'border border-slate-300'" @click="filter = 'completed'">Completed</button>
      </div>
      <p v-if="!listed.length" class="py-8 text-center text-sm text-slate-500">No {{ filter }} requests.</p>
      <table v-else class="w-full text-sm">
        <thead class="text-left text-xs uppercase tracking-wide text-slate-500">
          <tr>
            <th class="py-2 pr-3">Request</th>
            <th class="py-2 pr-3">Room or area</th>
            <th class="py-2 pr-3">Category</th>
            <th class="py-2 pr-3">Priority</th>
            <th class="py-2 pr-3">Status</th>
            <th class="py-2 pr-3">Reported</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <tr v-for="request in listed" :key="request.id">
            <td class="py-2 pr-3 font-medium text-slate-900">{{ request.id }}</td>
            <td class="py-2 pr-3 text-slate-700">
              {{ requestRoom(request) }}
              <span v-if="request.blocksRoom" class="ml-1 rounded bg-red-50 px-1.5 text-xs text-red-700">Out of service</span>
            </td>
            <td class="py-2 pr-3 text-slate-600">{{ request.category }}</td>
            <td class="py-2 pr-3 text-slate-600">{{ request.priority }}</td>
            <td class="py-2 pr-3 text-slate-700">{{ request.status }}</td>
            <td class="py-2 pr-3 text-slate-500">{{ reportedAt(request.reportedAt) }}<span v-if="request.reportedBy" class="block text-xs">{{ request.reportedBy }}</span></td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</template>
