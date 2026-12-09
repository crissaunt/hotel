<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import { housekeepingDeskApi, type ApiLostAndFoundItem, type LostFoundCategory, type LostFoundStatus } from '@/api/housekeepingDesk'
import { apiErrorMessage } from '@/api/http'
import { businessDate } from '@/features/front-office/stores/nightAudit'
import { housekeepingRooms } from '@/features/housekeeping/stores/housekeeping'
import { formatHotelDate } from '@/utils/time'

const emit = defineEmits<{ changed: [] }>()

const CATEGORIES: LostFoundCategory[] = ['Electronics', 'Clothing', 'Documents', 'Jewellery', 'Other']
const STATUSES: LostFoundStatus[] = ['Stored', 'Claimed', 'Disposed']

const items = ref<ApiLostAndFoundItem[]>([])
const statusFilter = ref<LostFoundStatus>('Stored')
const search = ref('')
const error = ref('')
const notice = ref('')

// Log an item.
const roomId = ref<number | null>(null)
const location = ref('')
const storageLocation = ref('')
const category = ref<LostFoundCategory>('Other')
const quantity = ref(1)
const description = ref('')
const foundOn = ref(businessDate.value)
const foundByName = ref('')

// Claim or dispose a row.
const actingId = ref<number | null>(null)
const actingKind = ref<'claim' | 'dispose' | null>(null)
const claimedBy = ref('')
const claimNote = ref('')

async function load() {
  error.value = ''
  try {
    items.value = await housekeepingDeskApi.lostAndFound.list({ status: statusFilter.value, search: search.value.trim() || undefined })
  } catch (cause) {
    error.value = apiErrorMessage(cause, 'The lost-and-found list could not be loaded.')
  }
}

let timer: ReturnType<typeof setTimeout> | undefined
watch(search, () => {
  clearTimeout(timer)
  timer = setTimeout(load, 300)
})
watch(statusFilter, load)

async function log() {
  error.value = ''
  notice.value = ''
  if (!location.value.trim()) return (error.value = 'Say where the item was found.')
  if (!description.value.trim()) return (error.value = 'Describe the item.')
  if (!foundByName.value.trim()) return (error.value = 'Name who found it.')
  try {
    const item = await housekeepingDeskApi.lostAndFound.create({
      room_id: roomId.value ?? undefined,
      location: location.value.trim(),
      storage_location: storageLocation.value.trim(),
      category: category.value,
      quantity: quantity.value,
      description: description.value.trim(),
      found_on: foundOn.value,
      found_by_name: foundByName.value.trim(),
    })
    notice.value = `${item.item_number} logged.`
    roomId.value = null
    location.value = ''
    storageLocation.value = ''
    description.value = ''
    quantity.value = 1
    await load()
    emit('changed')
  } catch (cause) {
    error.value = apiErrorMessage(cause, 'The item could not be logged.')
  }
}

function startAction(item: ApiLostAndFoundItem, kind: 'claim' | 'dispose') {
  actingId.value = item.id
  actingKind.value = kind
  claimedBy.value = ''
  claimNote.value = ''
  error.value = ''
}

function cancelAction() {
  actingId.value = null
  actingKind.value = null
}

async function confirmAction(item: ApiLostAndFoundItem) {
  error.value = ''
  notice.value = ''
  try {
    if (actingKind.value === 'claim') {
      if (!claimedBy.value.trim()) return (error.value = 'Name who is collecting the item.')
      await housekeepingDeskApi.lostAndFound.claim(item.id, claimedBy.value.trim(), claimNote.value.trim() || undefined)
      notice.value = `${item.item_number} claimed.`
    } else {
      if (!claimNote.value.trim()) return (error.value = 'Give the reason for disposing of the item.')
      await housekeepingDeskApi.lostAndFound.dispose(item.id, claimNote.value.trim())
      notice.value = `${item.item_number} disposed of.`
    }
    cancelAction()
    await load()
    emit('changed')
  } catch (cause) {
    error.value = apiErrorMessage(cause, 'The change could not be saved.')
  }
}

function dateLabel(value: string) {
  return formatHotelDate(value, { day: 'numeric', month: 'short', year: 'numeric' })
}

onMounted(load)
</script>

<template>
  <div class="grid gap-6 lg:grid-cols-[340px_1fr]">
    <form class="space-y-4 rounded-md border border-slate-200 p-4" @submit.prevent="log">
      <h2 class="text-sm font-semibold text-slate-900">Log an item</h2>

      <label class="block text-sm">
        <span class="font-medium text-slate-700">Room</span>
        <select v-model="roomId" class="mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5">
          <option :value="null">Not in a room</option>
          <option v-for="room in housekeepingRooms.filter((r) => r.id !== undefined)" :key="room.id" :value="room.id">{{ room.number }}</option>
        </select>
      </label>
      <label class="block text-sm">
        <span class="font-medium text-slate-700">Where it was found</span>
        <input v-model="location" class="mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5" placeholder="Pool deck, lift lobby" />
      </label>
      <label class="block text-sm">
        <span class="font-medium text-slate-700">Where it is kept</span>
        <input v-model="storageLocation" class="mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5" placeholder="Front office safe" />
      </label>
      <div class="grid grid-cols-2 gap-3">
        <label class="block text-sm">
          <span class="font-medium text-slate-700">Category</span>
          <select v-model="category" class="mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5">
            <option v-for="item in CATEGORIES" :key="item" :value="item">{{ item }}</option>
          </select>
        </label>
        <label class="block text-sm">
          <span class="font-medium text-slate-700">Quantity</span>
          <input v-model.number="quantity" type="number" min="1" class="mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5" />
        </label>
      </div>
      <label class="block text-sm">
        <span class="font-medium text-slate-700">Description</span>
        <textarea v-model="description" rows="2" class="mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5"></textarea>
      </label>
      <div class="grid grid-cols-2 gap-3">
        <label class="block text-sm">
          <span class="font-medium text-slate-700">Date found</span>
          <input v-model="foundOn" type="date" :max="businessDate" class="mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5" />
        </label>
        <label class="block text-sm">
          <span class="font-medium text-slate-700">Found by</span>
          <input v-model="foundByName" class="mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5" />
        </label>
      </div>

      <p v-if="error" class="rounded-md bg-red-50 px-3 py-2 text-sm text-red-700" role="alert">{{ error }}</p>
      <p v-if="notice" class="rounded-md bg-emerald-50 px-3 py-2 text-sm text-emerald-800">{{ notice }}</p>

      <button type="submit" class="w-full rounded-md bg-slate-900 px-3 py-2 text-sm font-medium text-white">Log item</button>
    </form>

    <div class="space-y-3">
      <div class="flex flex-wrap items-center gap-2">
        <input v-model="search" type="search" placeholder="Search items" class="min-w-[220px] flex-1 rounded-md border border-slate-300 px-3 py-1.5 text-sm" />
        <select v-model="statusFilter" class="rounded-md border border-slate-300 px-2 py-1.5 text-sm">
          <option v-for="item in STATUSES" :key="item" :value="item">{{ item }}</option>
        </select>
      </div>

      <p v-if="!items.length" class="py-8 text-center text-sm text-slate-500">No {{ statusFilter.toLowerCase() }} items.</p>
      <ul v-else class="divide-y divide-slate-100 rounded-md border border-slate-200">
        <li v-for="item in items" :key="item.id" class="space-y-2 p-3 text-sm">
          <div class="flex flex-wrap items-baseline justify-between gap-2">
            <p class="font-medium text-slate-900">{{ item.item_number }} · {{ item.description }}</p>
            <p class="text-xs text-slate-500">{{ dateLabel(item.found_on) }} · found by {{ item.found_by_name }}</p>
          </div>
          <p class="text-slate-600">
            {{ item.quantity }} × {{ item.category }} · {{ item.room_number ? `Room ${item.room_number}` : item.location }} · kept at {{ item.storage_location || 'the desk' }}
          </p>
          <p v-if="item.status !== 'Stored'" class="text-xs text-slate-500">
            {{ item.status }}<span v-if="item.claimed_by"> to {{ item.claimed_by }}</span>{{ item.claim_note ? ` · ${item.claim_note}` : '' }}
          </p>

          <div v-if="item.status === 'Stored'">
            <div v-if="actingId === item.id" class="space-y-2 rounded-md bg-slate-50 p-3">
              <template v-if="actingKind === 'claim'">
                <input v-model="claimedBy" placeholder="Collected by (name)" class="w-full rounded-md border border-slate-300 px-2 py-1.5" />
                <input v-model="claimNote" placeholder="Note, such as the ID shown (optional)" class="w-full rounded-md border border-slate-300 px-2 py-1.5" />
              </template>
              <template v-else>
                <input v-model="claimNote" placeholder="Reason for disposal (required)" class="w-full rounded-md border border-slate-300 px-2 py-1.5" />
              </template>
              <div class="flex gap-2">
                <button type="button" class="rounded-md bg-slate-900 px-3 py-1.5 text-xs font-medium text-white" @click="confirmAction(item)">
                  {{ actingKind === 'claim' ? 'Confirm claim' : 'Confirm disposal' }}
                </button>
                <button type="button" class="rounded-md border border-slate-300 px-3 py-1.5 text-xs" @click="cancelAction">Cancel</button>
              </div>
            </div>
            <div v-else class="flex gap-2">
              <button type="button" class="rounded-md border border-slate-300 px-3 py-1.5 text-xs font-medium hover:bg-slate-50" @click="startAction(item, 'claim')">Claim</button>
              <button type="button" class="rounded-md border border-slate-300 px-3 py-1.5 text-xs font-medium hover:bg-slate-50" @click="startAction(item, 'dispose')">Dispose</button>
            </div>
          </div>
        </li>
      </ul>
    </div>
  </div>
</template>
