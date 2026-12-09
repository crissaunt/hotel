<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { BedDouble, Building, CalendarDays, CalendarRange, Check, ChevronDown, ChevronLeft, ChevronRight, CircleAlert, Info, LayoutGrid, List, Search, Table, X } from '@lucide/vue'
import { useRouter } from 'vue-router'
import { can } from '@/features/auth/session'
import { blockOn, roomDiscrepancies } from '@/features/front-office/roomBoard'
import type { Reservation } from '@/features/front-office/stores/reservations'
import RoomDiary from '@/features/front-office/components/RoomDiary.vue'
import RoomAvailabilityGrid from '@/features/front-office/components/RoomAvailabilityGrid.vue'
import RoomFloorPlan from '@/features/front-office/components/RoomFloorPlan.vue'
import RoomDiscrepancies from '@/features/front-office/components/RoomDiscrepancies.vue'
import RoomTypeSummary from '@/features/front-office/components/RoomTypeSummary.vue'
import { dateKey, housekeepingCleaningRooms, housekeepingReadyRooms, housekeepingRooms, reservations } from '@/features/front-office/stores/reservations'
import { guestServiceRequests, housekeepingRooms as floorRooms, maintenanceRequests, roomStatusCode, roomStatusCodes, type GuestServiceRequest } from '@/features/housekeeping/stores/housekeeping'
import { api } from '@/api/frontOffice'
import { saveAndReload } from '@/features/front-office/stores/frontOfficeData'
import { businessDate } from '@/features/front-office/stores/nightAudit'
import { formatHotelDate } from '@/utils/time'

type RoomStatus = 'Available' | 'Reserved' | 'Cleaning' | 'Dirty' | 'Pick up' | 'Inspection' | 'Occupied' | 'Out of service' | 'Out of order'
type Room = {
  number: string
  type: string
  floor: number
  status: RoomStatus
}

function formatDate(value: string) {
  return formatHotelDate(value, { day: 'numeric', month: 'short', year: 'numeric' })
}

const today = businessDate.value

// Rooms come from the API (via the housekeeping store); their status is the server's combined room status.
const rooms = computed<Room[]>(() => floorRooms.value.map((room) => ({ number: room.number, type: room.type, floor: room.floor, status: 'Available' })))
// Order of the house status bar and filter chips: sellable first, then in use, then housekeeping, then blocked.
const roomStatuses: RoomStatus[] = ['Available', 'Reserved', 'Occupied', 'Inspection', 'Cleaning', 'Pick up', 'Dirty', 'Out of service', 'Out of order']
// Out of service (OOS) follows an open maintenance job, so it is not set by hand; Out of order (OOO) is.
const roomUpdatableStatuses: RoomStatus[] = ['Available', 'Occupied', 'Cleaning', 'Dirty', 'Pick up', 'Inspection', 'Out of order']
type RoomFilter = 'All rooms' | RoomStatus
const activeFilter = ref<RoomFilter>('All rooms')
const activeRoomType = ref('All room types')
// Rack, floor plan and list show the rooms on the chosen date; the diary and availability look two weeks ahead.
type ViewMode = 'rack' | 'floor' | 'list' | 'diary' | 'availability' | 'types' | 'discrepancies'
const VIEWS: { key: ViewMode; label: string; icon: typeof List }[] = [
  { key: 'rack', label: 'Rack', icon: LayoutGrid }, { key: 'floor', label: 'Floor plan', icon: Building }, { key: 'list', label: 'List', icon: List },
  { key: 'diary', label: 'Diary', icon: CalendarRange }, { key: 'availability', label: 'Availability', icon: Table }, { key: 'types', label: 'Room types', icon: BedDouble },
  { key: 'discrepancies', label: 'Discrepancies', icon: CircleAlert },
]
const viewMode = ref<ViewMode>('rack')
const discrepancyCount = computed(() => roomDiscrepancies(floorRooms.value, reservations.value, today).length)
const dateMode = ref<'today' | 'specific' | 'range'>('today')
const specificDate = ref(today)
const rangeStart = ref(today)
const rangeEnd = ref(today)
const search = ref('')
const selectedRoom = ref<Room | null>(null)
const roomStatusError = ref('')
const roomNotice = ref('')
const showCodes = ref(false)
const page = ref(1)
const LIST_PAGE_SIZE = 20

const dateWindow = computed(() => {
  if (dateMode.value === 'specific') return { from: specificDate.value || today, to: specificDate.value || today }
  if (dateMode.value === 'range') {
    const start = rangeStart.value || today
    const end = rangeEnd.value || start
    return start <= end ? { from: start, to: end } : { from: end, to: start }
  }
  return { from: today, to: today }
})
const dateHeading = computed(() => {
  if (dateMode.value === 'today') return `Today, ${formatHotelDate(today, { weekday: 'long', day: 'numeric', month: 'long' })}`
  if (dateWindow.value.from === dateWindow.value.to) return formatHotelDate(dateWindow.value.from, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })
  return `${formatDate(dateWindow.value.from)} to ${formatDate(dateWindow.value.to)}`
})

// Date stepper: one day at a time, a calendar on the date itself, or a range.
function shiftDate(value: string, days: number) {
  const date = new Date(`${value}T12:00:00`)
  date.setDate(date.getDate() + days)
  return dateKey(date)
}
const shownDate = computed(() => dateMode.value === 'specific' ? specificDate.value || today : today)
const shownDateLabel = computed(() => {
  const label = formatHotelDate(shownDate.value, { weekday: 'short', day: 'numeric', month: 'short', year: shownDate.value.slice(0, 4) === today.slice(0, 4) ? undefined : 'numeric' })
  return shownDate.value === today ? `Today, ${label}` : label
})
function showDay(value: string) {
  if (!value) return
  if (value === today) {
    dateMode.value = 'today'
    specificDate.value = today
  } else {
    specificDate.value = value
    dateMode.value = 'specific'
  }
}
function stepDay(days: number) {
  showDay(shiftDate(shownDate.value, days))
}
const dayInput = ref<HTMLInputElement | null>(null)
function openDayPicker() {
  const input = dayInput.value
  if (!input) return
  try { input.showPicker() } catch { input.focus() }
}
function toggleRange() {
  if (dateMode.value === 'range') {
    showDay(rangeStart.value || today)
    return
  }
  rangeStart.value = shownDate.value
  rangeEnd.value = shiftDate(shownDate.value, 1)
  dateMode.value = 'range'
}

function roomStatusFor(room: Room): RoomStatus {
  const floorRoom = floorRooms.value.find((item) => item.number === room.number)
  const serverCode = floorRoom?.statusCode
  // For today the server's combined code (from the database) decides blocked and occupied,
  // so the board, the badge and the room panel always agree.
  if (serverCode && dateWindow.value.from === today && dateWindow.value.to === today) {
    if (serverCode === 'OOO') return 'Out of order'
    if (serverCode === 'OOS') return 'Out of service'
    if (serverCode === 'OI' || serverCode === 'OC' || serverCode === 'OD') return 'Occupied'
  } else {
    const block = floorRoom ? blockOn(floorRoom, dateWindow.value.from) : undefined
    if (floorRoom?.outOfService || block?.kind === 'Out of order') return 'Out of order'
    if (block?.kind === 'Out of service') return 'Out of service'
    const checkedInStay = reservations.value.find((reservation) => reservation.room === room.number
      && reservation.status === 'In house'
      && reservation.checkIn <= dateWindow.value.to
      && reservation.checkOut > dateWindow.value.from)
    if (checkedInStay) return 'Occupied'
  }
  if (housekeepingCleaningRooms.value.includes(room.number) || floorRoom?.taskState === 'Cleaning') return 'Cleaning'
  if (housekeepingRooms.value.includes(room.number) || floorRoom?.taskState === 'Dirty') return 'Dirty'
  if (floorRoom?.taskState === 'Pick up') return 'Pick up'
  if (floorRoom?.taskState === 'Inspection') return 'Inspection'
  const reservation = reservations.value.find((item) => item.room === room.number
    && !['Cancelled', 'No show', 'Checked out'].includes(item.status)
    && item.checkIn <= dateWindow.value.to && item.checkOut > dateWindow.value.from)
  if (reservation) return 'Reserved'
  if (housekeepingReadyRooms.value.includes(room.number)) return 'Available'
  return 'Available'
}

function roomReservationFor(room: Room) {
  return reservations.value.find((reservation) => reservation.room === room.number
    && !['Cancelled', 'No show', 'Checked out'].includes(reservation.status)
    && reservation.checkIn <= dateWindow.value.to && reservation.checkOut > dateWindow.value.from)
}
function roomGuestFor(room: Room) {
  return roomReservationFor(room)?.guest || '—'
}
function roomStayDatesFor(room: Room) {
  const reservation = roomReservationFor(room)
  return reservation ? `${formatDate(reservation.checkIn)} – ${formatDate(reservation.checkOut)}` : ''
}
// What a rack slot says under the number: who is in it, or what kind of room it is.
function slotDetail(room: Room) {
  const status = roomStatusFor(room)
  return status === 'Occupied' || status === 'Reserved' ? roomGuestFor(room) : room.type
}

const statusByRoom = computed(() => new Map(rooms.value.map((room) => [room.number, roomStatusFor(room)])))
const counts = computed(() => {
  const statuses = [...statusByRoom.value.values()]
  return Object.fromEntries([
    ['total', rooms.value.length],
    ...roomStatuses.map((status) => [status, statuses.filter((item) => item === status).length]),
  ]) as Record<'total' | RoomStatus, number>
})

const roomTypes = computed(() => ['All room types', ...new Set(rooms.value.map((room) => room.type))])

const filteredRooms = computed(() => {
  const query = search.value.trim().toLowerCase()
  return rooms.value
    .filter((room) => activeFilter.value === 'All rooms' || statusByRoom.value.get(room.number) === activeFilter.value)
    .filter((room) => activeRoomType.value === 'All room types' || room.type === activeRoomType.value)
    .filter((room) => !query || [room.number, room.type, roomGuestFor(room), statusByRoom.value.get(room.number) || ''].some((value) => value.toLowerCase().includes(query)))
    .sort((a, b) => a.number.localeCompare(b.number, undefined, { numeric: true }))
})

// The rack groups rooms by floor, like the slotted board a front desk used to keep on the wall.
const floorsOnRack = computed(() => {
  const byFloor = new Map<number, Room[]>()
  for (const room of filteredRooms.value) byFloor.set(room.floor, [...(byFloor.get(room.floor) || []), room])
  return [...byFloor.entries()].sort(([a], [b]) => a - b).map(([floor, floorList]) => {
    const types = [...new Set(rooms.value.filter((room) => room.floor === floor).map((room) => room.type))]
    const ready = floorList.filter((room) => statusByRoom.value.get(room.number) === 'Available').length
    return { floor, rooms: floorList, types: types.join(' and '), ready }
  })
})

const listRooms = computed(() => filteredRooms.value.slice((page.value - 1) * LIST_PAGE_SIZE, page.value * LIST_PAGE_SIZE))
const pageCount = computed(() => Math.max(1, Math.ceil(filteredRooms.value.length / LIST_PAGE_SIZE)))
watch(pageCount, (totalPages) => {
  if (page.value > totalPages) page.value = totalPages
})
watch([activeFilter, activeRoomType, search, dateMode], () => { page.value = 1 })

function setFilter(filter: RoomFilter) {
  activeFilter.value = activeFilter.value === filter ? 'All rooms' : filter
}

/** One colour family per status, shared by the slot bar, the status bar and the filter chips. */
const statusTone: Record<RoomStatus, string> = {
  Available: '[--tone:#1f7a55] [--tone-soft:#e6f3ec]',
  Reserved: '[--tone:#1d6e78] [--tone-soft:#e3f1f3]',
  Occupied: '[--tone:#36588a] [--tone-soft:#e8eef7]',
  Inspection: '[--tone:#6a4a9c] [--tone-soft:#efe9f7]',
  Cleaning: '[--tone:#a8650a] [--tone-soft:#fbf0de]',
  'Pick up': '[--tone:#a8650a] [--tone-soft:#fbf0de]',
  Dirty: '[--tone:#9a5a00] [--tone-soft:#fcebd2]',
  'Out of service': '[--tone:#b4233c] [--tone-soft:#fbe7ea]',
  'Out of order': '[--tone:#7a1426] [--tone-soft:#f6dde2]',
}
const statusHint: Record<RoomStatus, string> = {
  Available: 'Clean and empty. Can be given to a guest.',
  Reserved: 'Held for a booking that has not checked in yet.',
  Occupied: 'A guest is checked in.',
  Inspection: 'Cleaned. Waiting for a supervisor to inspect.',
  Cleaning: 'Housekeeping is cleaning the room now.',
  'Pick up': 'Needs a quick touch-up before it can be sold.',
  Dirty: 'Guest has left. Needs cleaning.',
  'Out of service': 'Has an open maintenance job. Close the job before selling the room.',
  'Out of order': 'Taken out of inventory. Do not sell.',
}

const drawerClose = ref<HTMLButtonElement | null>(null)
let lastTrigger: HTMLElement | null = null
function openRoom(room: Room, event?: Event) {
  lastTrigger = (event?.currentTarget as HTMLElement) || null
  selectedRoom.value = { ...room, status: roomStatusFor(room) }
  roomStatusError.value = ''
  nextTick(() => drawerClose.value?.focus())
}
function closeRoom() {
  selectedRoom.value = null
  nextTick(() => lastTrigger?.focus())
}
function onKeydown(event: KeyboardEvent) {
  if (event.key === 'Escape' && selectedRoom.value) closeRoom()
}
onMounted(() => window.addEventListener('keydown', onKeydown))
onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown))

function serviceRequestFor(roomNumber: string) {
  return floorRooms.value.find((item) => item.number === roomNumber)?.serviceRequest
}
function showNotice(message: string) {
  roomNotice.value = message
  window.setTimeout(() => { roomNotice.value = '' }, 4500)
}
// DND / MUR are guest requests, so they can only be set while a guest is in the room.
async function setServiceRequest(code: GuestServiceRequest | null) {
  const floorRoom = floorRooms.value.find((item) => item.number === selectedRoom.value?.number)
  if (!floorRoom?.id) return
  const roomId = floorRoom.id
  roomStatusError.value = await saveAndReload(() => api.updateRoom(roomId, { service_request: code }))
  if (roomStatusError.value) return
  showNotice(code ? `Room ${floorRoom.number} marked ${guestServiceRequests.find((item) => item.code === code)?.label.toLowerCase()}.` : `Guest request cleared for room ${floorRoom.number}.`)
}

const router = useRouter()
const panelRoom = computed(() => floorRooms.value.find((item) => item.number === selectedRoom.value?.number))
const HOLDING_STAYS = ['Pending', 'Confirmed', 'Clash', 'In house']
const upcomingStays = computed(() => reservations.value
  .filter((reservation) => reservation.room === selectedRoom.value?.number && HOLDING_STAYS.includes(reservation.status) && reservation.checkOut > today)
  .sort((a, b) => a.checkIn.localeCompare(b.checkIn)).slice(0, 5))
const panelBlocks = computed(() => (panelRoom.value?.blocks || []).filter((block) => block.endsOn > today))

// Room notes: anything the desk should know about the room itself (connecting door, view, a fault being watched).
const notesDraft = ref('')
watch(() => selectedRoom.value?.number, () => {
  notesDraft.value = panelRoom.value?.notes || ''
  blockDraft.value = { kind: 'Out of order', startsOn: shownDate.value, lastNight: shownDate.value, reason: '' }
  assignReason.value = ''
  showBlockForm.value = false
})
async function saveNotes() {
  const roomId = panelRoom.value?.id
  if (!roomId) return
  roomStatusError.value = await saveAndReload(() => api.updateRoom(roomId, { notes: notesDraft.value.trim() || '' }))
  if (!roomStatusError.value) showNotice(`Notes saved for room ${panelRoom.value?.number}.`)
}

// Room blocking: house use, out of order or out of service for a run of nights, with a reason.
const showBlockForm = ref(false)
const blockDraft = ref({ kind: 'Out of order' as 'House use' | 'Out of order' | 'Out of service', startsOn: today, lastNight: today, reason: '' })
const blockSaving = ref(false)
async function saveBlock() {
  const roomId = panelRoom.value?.id
  const draft = blockDraft.value
  if (!roomId) return
  if (!draft.startsOn || !draft.lastNight || draft.lastNight < draft.startsOn) return void (roomStatusError.value = 'Choose the first and last night of the block.')
  if (!draft.reason.trim()) return void (roomStatusError.value = 'Give a reason for the block.')
  blockSaving.value = true
  roomStatusError.value = ''
  let affected: string[] = []
  roomStatusError.value = await saveAndReload(async () => {
    affected = (await api.createRoomBlock(roomId, { kind: draft.kind, starts_on: draft.startsOn, ends_on: shiftDate(draft.lastNight, 1), reason: draft.reason.trim() })).affected_reservations
  }, 'The room could not be blocked for those dates.')
  blockSaving.value = false
  if (roomStatusError.value) return
  showBlockForm.value = false
  showNotice(affected.length ? `Room ${panelRoom.value?.number} blocked. Move these bookings to another room: ${affected.join(', ')}.` : `Room ${panelRoom.value?.number} blocked (${draft.kind.toLowerCase()}).`)
}
async function releaseBlock(blockId: number) {
  roomStatusError.value = await saveAndReload(() => api.releaseRoomBlock(blockId), 'The block could not be released.')
  if (!roomStatusError.value) showNotice(`Block released. Room ${panelRoom.value?.number} can be sold again.`)
}

// Room assignment: arrivals on the date shown that have no room yet, if this room is free for their whole stay.
const UPGRADE_REASONS = ['Complimentary upgrade', 'Booked room type not available', 'Paid upgrade', 'Guest request · rate unchanged'] as const
const assignReason = ref('')
const assignSaving = ref<string | null>(null)
function roomFreeFor(reservation: Reservation) {
  const room = panelRoom.value
  if (!room) return false
  const blocked = (room.blocks || []).some((block) => block.startsOn < reservation.checkOut && block.endsOn > reservation.checkIn)
  return !blocked && !room.outOfService && !reservations.value.some((other) => other.id !== reservation.id && other.room === room.number
    && HOLDING_STAYS.includes(other.status) && other.checkIn < reservation.checkOut && other.checkOut > reservation.checkIn)
}
const assignCandidates = computed(() => {
  const room = panelRoom.value
  if (!room || !can('manage-reservations')) return []
  const date = dateWindow.value.from
  return reservations.value
    .filter((reservation) => ['Pending', 'Confirmed'].includes(reservation.status) && reservation.room === 'Unassigned' && reservation.checkIn <= date && reservation.checkOut > date && roomFreeFor(reservation))
    .sort((a, b) => Number(a.roomType !== room.type) - Number(b.roomType !== room.type) || a.checkIn.localeCompare(b.checkIn) || a.guest.localeCompare(b.guest))
    .slice(0, 8)
})
async function assignHere(reservation: Reservation) {
  const room = panelRoom.value
  if (!room?.id || !reservation.apiId) return
  const otherType = reservation.roomType !== room.type
  if (otherType && !assignReason.value) return void (roomStatusError.value = `Room ${room.number} is a ${room.type}, not ${reservation.roomType}. Choose an upgrade reason first.`)
  const roomId = room.id
  const reservationId = reservation.apiId
  assignSaving.value = reservation.id
  roomStatusError.value = await saveAndReload(() => api.assignRoom(reservationId, roomId, otherType ? assignReason.value : undefined), 'The room could not be assigned.')
  assignSaving.value = null
  if (!roomStatusError.value) showNotice(`Room ${room.number} assigned to ${reservation.guest} (${reservation.id}).`)
}
function openBookingAtDesk(reservation: Reservation) {
  void router.push({ path: '/front-desk', query: { tab: 'desk', open: reservation.id } })
}
function openRoomByNumber(number: string, event?: Event) {
  const room = rooms.value.find((item) => item.number === number)
  if (room) openRoom(room, event)
}
async function setRoomStatus(status: RoomStatus) {
  if (!selectedRoom.value) return
  const floorRoom = floorRooms.value.find((item) => item.number === selectedRoom.value?.number)
  if (!floorRoom?.id) return
  roomStatusError.value = ''
  if (status === 'Reserved') return
  const hasOpenMaintenance = maintenanceRequests.value.some((request) => request.room === floorRoom.number && request.status !== 'Completed')
  if (hasOpenMaintenance && status !== 'Out of order') {
    roomStatusError.value = 'This room has an open maintenance request. Close the request in Housekeeping & Maintenance first.'
    return
  }
  const changes: Parameters<typeof api.updateRoom>[1] = { is_out_of_service: status === 'Out of order' }
  if (status === 'Occupied') Object.assign(changes, { housekeeping_occupancy: 'Occupied', housekeeping_status: 'Clean' })
  else if (status === 'Cleaning' || status === 'Dirty' || status === 'Pick up' || status === 'Inspection') Object.assign(changes, { housekeeping_occupancy: 'Vacant', housekeeping_status: status })
  else if (status === 'Available') Object.assign(changes, { housekeeping_occupancy: 'Vacant', housekeeping_status: 'Clean' })
  const roomId = floorRoom.id
  roomStatusError.value = await saveAndReload(() => api.updateRoom(roomId, changes))
  if (roomStatusError.value) return
  showNotice(`Room ${floorRoom.number} set to ${status.toLowerCase()}.`)
  closeRoom()
}
</script>

<template>
  <section class="[--plum:#35004b] [--plum-soft:#f1e9f5] [--ink:#22182a] [--muted:#675e70] [--line:#e6e0eb] [--canvas:#f7f5f9] text-[var(--ink)] [&_button:focus-visible]:outline-2 [&_button:focus-visible]:outline-[var(--plum)] [&_button:focus-visible]:outline-offset-[2px] [&_select:focus-visible]:outline-2 [&_select:focus-visible]:outline-[var(--plum)] [&_select:focus-visible]:outline-offset-[2px] [&_input:focus-visible]:outline-2 [&_input:focus-visible]:outline-[var(--plum)] [&_input:focus-visible]:outline-offset-[2px]">
    <header class="flex flex-wrap items-center justify-between gap-[16px]">
      <h1 class="text-3xl font-bold tracking-[-0.02em] text-[var(--plum)] leading-[1.15] max-[640px]:text-2xl">Manage Rooms</h1>
      <div class="flex flex-wrap items-center gap-[10px]">
        <div v-if="dateMode !== 'range'" class="inline-flex items-stretch overflow-hidden border border-[var(--line)] rounded-sm bg-white [&>button]:flex [&>button]:items-center [&>button]:px-[9px] [&>button]:text-[var(--muted)] [&>button:hover]:bg-[var(--canvas)] [&>button:hover]:text-[var(--ink)]" role="group" aria-label="Date shown">
          <button aria-label="Previous day" @click="stepDay(-1)"><ChevronLeft :size="17" /></button>
          <button class="relative flex! cursor-pointer items-center gap-[8px] border-x border-x-[var(--line)] px-[14px]! py-[7px] text-sm font-semibold whitespace-nowrap text-[var(--ink)]! tabular-nums [&_svg]:text-[var(--plum)] [&_input]:pointer-events-none [&_input]:absolute [&_input]:inset-0 [&_input]:opacity-0" aria-label="Choose a date" @click="openDayPicker"><CalendarDays :size="16" aria-hidden="true" />{{ shownDateLabel }}<input ref="dayInput" type="date" tabindex="-1" aria-hidden="true" :value="shownDate" @change="showDay(($event.target as HTMLInputElement).value)" /></button>
          <button aria-label="Next day" @click="stepDay(1)"><ChevronRight :size="17" /></button>
        </div>
        <div v-else class="flex items-center gap-[8px] text-sm text-[var(--muted)]" role="group" aria-label="Date range">
          <label class="[&_input]:border [&_input]:border-[var(--line)] [&_input]:rounded-sm [&_input]:bg-white [&_input]:p-[6px_10px] [&_input]:text-sm [&_input]:text-[var(--ink)]"><span class="sr-only">From</span><input v-model="rangeStart" type="date" /></label>
          <span>to</span>
          <label class="[&_input]:border [&_input]:border-[var(--line)] [&_input]:rounded-sm [&_input]:bg-white [&_input]:p-[6px_10px] [&_input]:text-sm [&_input]:text-[var(--ink)]"><span class="sr-only">To</span><input v-model="rangeEnd" type="date" :min="rangeStart" /></label>
        </div>
        <button v-if="dateMode === 'specific'" class="rounded-sm px-[10px] py-[7px] text-sm font-medium whitespace-nowrap text-[var(--plum)] hover:bg-[var(--plum-soft)] aria-pressed:bg-[var(--plum-soft)]" @click="showDay(today)">Back to today</button>
        <button class="rounded-sm px-[10px] py-[7px] text-sm font-medium whitespace-nowrap text-[var(--plum)] hover:bg-[var(--plum-soft)] aria-pressed:bg-[var(--plum-soft)]" :aria-pressed="dateMode === 'range'" @click="toggleRange">{{ dateMode === 'range' ? 'Single day' : 'Date range' }}</button>
        <span class="h-[24px] w-px bg-[var(--line)] max-sm:hidden" aria-hidden="true" />
        <div class="inline-flex rounded-sm bg-[var(--canvas)] p-[3px] [&_button]:inline-flex [&_button]:items-center [&_button]:gap-[6px] [&_button]:rounded-sm [&_button]:px-[12px] [&_button]:py-[6px] [&_button]:text-sm [&_button]:text-[var(--muted)] [&_button:hover]:text-[var(--ink)] [&_button[aria-pressed=true]]:bg-white [&_button[aria-pressed=true]]:font-semibold [&_button[aria-pressed=true]]:text-[var(--plum)] [&_button[aria-pressed=true]]:shadow-[0_1px_2px_rgb(34_24_42/12%)]" role="group" aria-label="Layout">
          <button v-for="view in VIEWS" :key="view.key" :aria-pressed="viewMode === view.key" @click="viewMode = view.key"><component :is="view.icon" :size="15" aria-hidden="true" /> {{ view.label }}<span v-if="view.key === 'discrepancies' && discrepancyCount" class="rounded-[999px] bg-[#b4233c] px-[6px] text-xs font-bold text-white tabular-nums">{{ discrepancyCount }}</span></button>
        </div>
      </div>
    </header>

    <div v-if="roomNotice" role="status" aria-live="polite" class="mt-[16px] flex items-center gap-[8px] rounded-sm bg-[#e6f3ec] p-[10px_14px] text-sm text-[#17603f]"><Check :size="16" />{{ roomNotice }}</div>

    <!-- House status: the whole hotel as one bar. Each part filters the rack. -->
    <div class="mt-[22px] flex h-[14px] gap-[3px]" role="group" aria-label="Rooms by status">
      <template v-for="status in roomStatuses" :key="`bar-${status}`">
        <button v-if="counts[status]" class="min-w-[8px] rounded-xs bg-[var(--tone)] transition-[opacity] duration-150 ease-[ease] motion-reduce:transition-none grow-[var(--room-count)]" :class="[statusTone[status], activeFilter !== 'All rooms' && activeFilter !== status ? 'opacity-[.22]' : '']" :style="{ '--room-count': counts[status] }" :aria-label="`${counts[status]} ${status}`" :title="`${counts[status]} ${status}`" @click="setFilter(status)" />
      </template>
    </div>
    <div class="mt-[12px] flex flex-wrap gap-[6px]" role="group" aria-label="Filter rooms by status">
      <button class="inline-flex items-center gap-[7px] border border-[var(--line)] rounded-[999px] bg-white p-[5px_12px] text-sm text-[var(--ink)] [&_i]:w-[9px] [&_i]:h-[9px] [&_i]:rounded-xs [&_i]:bg-[var(--tone,_var(--plum))] [&_span]:text-[var(--muted)] [&_span]:tabular-nums hover:enabled:border-[#cbbfd6] disabled:opacity-[.45] disabled:cursor-default aria-pressed:border-[var(--plum)] aria-pressed:bg-[var(--plum-soft)] aria-pressed:font-semibold [&[aria-pressed=true]_span]:text-[var(--plum)]" :aria-pressed="activeFilter === 'All rooms'" @click="activeFilter = 'All rooms'">All rooms <span>{{ counts.total }}</span></button>
      <button v-for="status in roomStatuses" :key="status" class="inline-flex items-center gap-[7px] border border-[var(--line)] rounded-[999px] bg-white p-[5px_12px] text-sm text-[var(--ink)] [&_i]:w-[9px] [&_i]:h-[9px] [&_i]:rounded-xs [&_i]:bg-[var(--tone,_var(--plum))] [&_span]:text-[var(--muted)] [&_span]:tabular-nums hover:enabled:border-[#cbbfd6] disabled:opacity-[.45] disabled:cursor-default aria-pressed:border-[var(--plum)] aria-pressed:bg-[var(--plum-soft)] aria-pressed:font-semibold [&[aria-pressed=true]_span]:text-[var(--plum)]" :class="statusTone[status]" :aria-pressed="activeFilter === status" :disabled="!counts[status] && activeFilter !== status" :title="statusHint[status]" @click="setFilter(status)"><i aria-hidden="true" />{{ status }} <span>{{ counts[status] }}</span></button>
    </div>

    <div class="mt-[20px] flex flex-wrap items-center gap-[10px]">
      <label class="flex flex-[1_1_260px] max-w-[380px] items-center gap-[8px] border border-[var(--line)] rounded-sm bg-white p-[8px_12px] text-[var(--muted)] [&_input]:min-w-0 [&_input]:flex-1 [&_input]:bg-transparent [&_input]:text-sm [&_input]:text-[var(--ink)] [&_input]:outline-none focus-within:border-[var(--plum)] focus-within:shadow-[0_0_0_3px_var(--plum-soft)]"><Search :size="16" aria-hidden="true" /><span class="sr-only">Search rooms</span><input v-model="search" placeholder="Room number, guest, or status" /><button v-if="search" aria-label="Clear search" @click="search = ''"><X :size="14" /></button></label>
      <label class="relative inline-flex items-center text-[var(--muted)] [&_select]:appearance-none [&_select]:border [&_select]:border-[var(--line)] [&_select]:rounded-sm [&_select]:bg-white [&_select]:p-[8px_34px_8px_12px] [&_select]:text-sm [&_select]:text-[var(--ink)] [&_svg]:absolute [&_svg]:right-[10px] [&_svg]:pointer-events-none"><span class="sr-only">Room type</span><select v-model="activeRoomType"><option v-for="type in roomTypes" :key="type">{{ type }}</option></select><ChevronDown :size="15" aria-hidden="true" /></label>
      <button class="ml-[auto] inline-flex items-center gap-[6px] rounded-sm p-[8px_10px] text-sm text-[var(--plum)] hover:bg-[var(--plum-soft)] aria-expanded:bg-[var(--plum-soft)] max-[640px]:ml-[0]" :aria-expanded="showCodes" aria-controls="status-codes" @click="showCodes = !showCodes"><Info :size="15" /> Status codes</button>
    </div>
    <dl v-if="showCodes" id="status-codes" class="mt-[10px] grid grid-cols-[repeat(auto-fill,_minmax(280px,_1fr))] gap-[8px_24px] rounded-sm bg-[var(--canvas)] p-[14px_16px] [&_div]:flex [&_div]:gap-[10px] [&_div]:text-sm [&_div]:leading-[1.45] [&_div]:text-[var(--muted)] [&_dt]:flex-[none] [&_dt]:w-[38px] [&_dt]:font-bold [&_dt]:tabular-nums [&_strong]:text-[var(--ink)] [&_strong]:font-semibold">
      <div v-for="item in roomStatusCodes" :key="item.code"><dt class="text-[var(--plum)]">{{ item.code }}</dt><dd><strong>{{ item.label }}.</strong> {{ item.meaning }}</dd></div>
      <div v-for="item in guestServiceRequests" :key="item.code"><dt class="text-[#b4233c]">{{ item.code }}</dt><dd><strong>{{ item.label }}.</strong> {{ item.meaning }}</dd></div>
    </dl>

    <!-- Rack view -->
    <div v-if="viewMode === 'rack'" class="mt-[24px] flex flex-col gap-[26px]">
      <section v-for="floor in floorsOnRack" :key="floor.floor" :aria-labelledby="`floor-${floor.floor}`">
        <h2 :id="`floor-${floor.floor}`" class="flex items-baseline gap-[10px] border-b border-b-[var(--line)] pb-[8px] text-base font-[650] text-[var(--ink)] [&_span]:text-sm [&_span]:font-normal [&_span]:text-[var(--muted)] [&_small]:ml-[auto] [&_small]:text-sm [&_small]:font-medium [&_small]:text-[#1f7a55] [&_small]:tabular-nums">Floor {{ floor.floor }} <span>{{ floor.types }}</span><small>{{ floor.ready }} ready</small></h2>
        <ul class="mt-[12px] grid grid-cols-[repeat(auto-fill,_minmax(118px,_1fr))] gap-[8px] max-[640px]:grid-cols-[repeat(auto-fill,_minmax(96px,_1fr))]">
          <li v-for="room in floor.rooms" :key="room.number">
            <button class="relative flex w-full min-h-[84px] flex-col border rounded-sm bg-white p-[9px_10px] text-left transition-[border-color,background-color] duration-120 ease-[ease] hover:bg-[var(--tone-soft)]" :class="[statusTone[statusByRoom.get(room.number)!], selectedRoom?.number === room.number ? 'border-[var(--plum)] hover:border-[var(--plum)] shadow-[0_0_0_2px_var(--plum)]' : 'border-[var(--line)] hover:border-[var(--tone)]']" :aria-label="`Room ${room.number}, ${room.type}, ${statusByRoom.get(room.number)}`" @click="openRoom(room, $event)">
              <span class="flex items-baseline justify-between gap-[6px]"><span class="text-xl font-bold tracking-[-0.02em] text-[var(--ink)] tabular-nums leading-[1.1] max-[640px]:text-lg">{{ room.number }}</span><span class="rounded-xs bg-[var(--tone-soft,var(--canvas))] p-[1px_5px] text-xs font-[650] text-[var(--tone,var(--muted))] tabular-nums">{{ roomStatusCode(room.number) }}</span></span>
              <span class="mt-[4px] overflow-hidden text-ellipsis whitespace-nowrap text-sm text-[var(--muted)]">{{ slotDetail(room) }}</span>
              <span class="mt-[auto] flex items-center gap-[6px] pt-[4px] text-xs font-semibold text-[var(--tone)]">{{ statusByRoom.get(room.number) }}<b v-if="serviceRequestFor(room.number)" class="rounded-xs bg-[#fbe7ea] p-[0_5px] text-xs font-bold text-[#b4233c]" :title="guestServiceRequests.find((item) => item.code === serviceRequestFor(room.number))?.label">{{ serviceRequestFor(room.number) }}</b></span>
            </button>
          </li>
        </ul>
      </section>
      <div v-if="!floorsOnRack.length" class="rounded-sm bg-[var(--canvas)] p-[40px_16px] text-center text-sm text-[var(--muted)] [&_button]:mt-[10px] [&_button]:rounded-sm [&_button]:bg-[var(--plum)] [&_button]:p-[8px_14px] [&_button]:text-sm [&_button]:text-white"><p>No rooms match.</p><button @click="activeFilter = 'All rooms'; activeRoomType = 'All room types'; search = ''">Show all rooms</button></div>
    </div>

    <!-- Floor plan -->
    <RoomFloorPlan v-else-if="viewMode === 'floor'" :rooms="filteredRooms.map((room) => floorRooms.find((item) => item.number === room.number)!).filter(Boolean)" :status="(number) => statusByRoom.get(number) || ''" :tone="(number) => statusTone[statusByRoom.get(number) || 'Available']" :detail="(number) => slotDetail(rooms.find((room) => room.number === number)!)" @open="openRoomByNumber" />

    <!-- Room diary: two weeks of bookings and blocks per room -->
    <RoomDiary v-else-if="viewMode === 'diary'" :rooms="filteredRooms.map((room) => floorRooms.find((item) => item.number === room.number)!).filter(Boolean)" :today="today" @open-room="openRoomByNumber" @open-booking="openBookingAtDesk" />

    <RoomAvailabilityGrid v-else-if="viewMode === 'availability'" :today="today" />
    <RoomTypeSummary v-else-if="viewMode === 'types'" :status="(number) => statusByRoom.get(number) || ''" />
    <RoomDiscrepancies v-else-if="viewMode === 'discrepancies'" :today="today" @notice="showNotice" />

    <!-- List view -->
    <div v-else class="mt-[20px] overflow-x-auto border border-[var(--line)] rounded-sm bg-white [&_table]:w-full [&_table]:min-w-[680px] [&_table]:border-collapse [&_table]:text-left [&_table]:text-sm [&_th]:bg-[var(--canvas)] [&_th]:p-[10px_14px] [&_th]:text-sm [&_th]:font-semibold [&_th]:text-[var(--muted)] [&_td]:border-t [&_td]:border-t-[var(--line)] [&_td]:p-[10px_14px] [&_td]:text-[var(--ink)]">
      <table>
        <thead><tr><th scope="col">Room</th><th scope="col">Floor</th><th scope="col">Type</th><th scope="col">Status</th><th scope="col">Guest</th><th scope="col">Stay</th></tr></thead>
        <tbody>
          <tr v-for="room in listRooms" :key="room.number">
            <td><button class="font-bold text-[var(--plum)] tabular-nums hover:underline" @click="openRoom(room, $event)">{{ room.number }}</button><span class="rounded-xs bg-[var(--tone-soft,var(--canvas))] p-[1px_5px] text-xs font-[650] text-[var(--tone,var(--muted))] tabular-nums ml-2">{{ roomStatusCode(room.number) }}</span></td>
            <td>{{ room.floor }}</td>
            <td>{{ room.type }}</td>
            <td><span class="inline-flex items-center gap-[7px] text-sm font-semibold text-[var(--tone)] [&_i]:w-[9px] [&_i]:h-[9px] [&_i]:rounded-xs [&_i]:bg-[var(--tone)]" :class="statusTone[statusByRoom.get(room.number)!]"><i aria-hidden="true" />{{ statusByRoom.get(room.number) }}</span></td>
            <td>{{ statusByRoom.get(room.number) === 'Occupied' || statusByRoom.get(room.number) === 'Reserved' ? roomGuestFor(room) : '—' }}</td>
            <td>{{ roomStayDatesFor(room) || '—' }}</td>
          </tr>
          <tr v-if="!listRooms.length"><td colspan="6" class="rounded-sm bg-[var(--canvas)] p-[40px_16px] text-center text-sm text-[var(--muted)] [&_button]:mt-[10px] [&_button]:rounded-sm [&_button]:bg-[var(--plum)] [&_button]:p-[8px_14px] [&_button]:text-sm [&_button]:text-white"><p>No rooms match.</p></td></tr>
        </tbody>
      </table>
      <footer v-if="pageCount > 1" class="flex items-center justify-between border-t border-t-[var(--line)] p-[10px_14px] text-sm text-[var(--muted)] [&_button]:rounded-xs [&_button]:p-[5px] [&_button:hover:not(:disabled)]:bg-[var(--canvas)] [&_button:disabled]:opacity-[.35]">
        <span>Rooms {{ (page - 1) * LIST_PAGE_SIZE + 1 }}–{{ Math.min(page * LIST_PAGE_SIZE, filteredRooms.length) }} of {{ filteredRooms.length }}</span>
        <div><button aria-label="Previous page" :disabled="page <= 1" @click="page--"><ChevronLeft :size="16" /></button><button aria-label="Next page" :disabled="page >= pageCount" @click="page++"><ChevronRight :size="16" /></button></div>
      </footer>
    </div>
  </section>

  <!-- Room panel: opens beside the rack so the desk can still see the other rooms. -->
  <Transition
    enter-active-class="transition-[background-color] duration-200 ease-[ease] *:transition-[transform,translate] *:duration-220 *:ease-[cubic-bezier(.2,_.7,_.2,_1)] motion-reduce:*:transition-none"
    leave-active-class="transition-[background-color] duration-200 ease-[ease] *:transition-[transform,translate] *:duration-220 *:ease-[cubic-bezier(.2,_.7,_.2,_1)] motion-reduce:*:transition-none"
    enter-from-class="bg-transparent! *:translate-x-full"
    leave-to-class="bg-transparent! *:translate-x-full"
  >
    <div v-if="selectedRoom" class="[--plum:#35004b] [--plum-soft:#f1e9f5] [--ink:#22182a] [--muted:#675e70] [--line:#e6e0eb] [--canvas:#f7f5f9] fixed inset-0 z-[50] flex justify-end bg-[rgb(34_24_42_/_28%)] [&_button:focus-visible]:outline-2 [&_button:focus-visible]:outline-[var(--plum)] [&_button:focus-visible]:outline-offset-[2px] [&_select:focus-visible]:outline-2 [&_select:focus-visible]:outline-[var(--plum)] [&_select:focus-visible]:outline-offset-[2px] [&_input:focus-visible]:outline-2 [&_input:focus-visible]:outline-[var(--plum)] [&_input:focus-visible]:outline-offset-[2px]" @click.self="closeRoom">
      <aside class="flex w-[min(400px,_100%)] h-full flex-col bg-white text-[var(--ink)] shadow-[-12px_0_32px_rgb(34_24_42_/_18%)]" role="dialog" aria-modal="true" :aria-labelledby="`room-title-${selectedRoom.number}`">
        <header class="flex items-start justify-between gap-[12px] border-b border-b-[var(--line)] bg-[var(--tone-soft)] p-[22px_22px_18px]" :class="statusTone[selectedRoom.status]">
          <div>
            <p class="text-sm text-[var(--muted)]">Floor {{ selectedRoom.floor }}, {{ selectedRoom.type }}</p>
            <h2 :id="`room-title-${selectedRoom.number}`" class="mt-[2px] text-3xl font-bold tracking-[-0.02em] text-[var(--plum)] tabular-nums">Room {{ selectedRoom.number }}</h2>
            <p class="mt-[6px] flex items-center gap-[8px] text-sm font-semibold text-[var(--tone)] [&_i]:w-[10px] [&_i]:h-[10px] [&_i]:rounded-xs [&_i]:bg-[var(--tone)]"><i aria-hidden="true" />{{ selectedRoom.status }}<span class="rounded-xs bg-[var(--tone-soft,var(--canvas))] p-[1px_5px] text-xs font-[650] text-[var(--tone,var(--muted))] tabular-nums">{{ roomStatusCode(selectedRoom.number) }}</span></p>
          </div>
          <button ref="drawerClose" class="rounded-sm p-[6px] text-[var(--muted)] hover:bg-white hover:text-[var(--ink)]" aria-label="Close room panel" @click="closeRoom"><X :size="18" /></button>
        </header>
        <div class="flex-1 overflow-y-auto p-[18px_22px_28px]">
          <p class="text-sm leading-[1.5] text-[var(--muted)]">{{ statusHint[selectedRoom.status] }}</p>
          <dl class="mt-[16px] grid gap-[10px] [&_div]:flex [&_div]:justify-between [&_div]:gap-[12px] [&_div]:text-sm [&_dt]:text-[var(--muted)] [&_dd]:font-semibold [&_dd]:text-right">
            <div><dt>Guest</dt><dd>{{ roomGuestFor(selectedRoom) }}</dd></div>
            <div v-if="roomStayDatesFor(selectedRoom)"><dt>Stay</dt><dd>{{ roomStayDatesFor(selectedRoom) }}</dd></div>
          </dl>

          <h3 class="mt-[24px] text-sm font-[650] text-[var(--ink)]">Change status</h3>
          <div class="mt-[10px] grid grid-cols-[repeat(2,_minmax(0,_1fr))] gap-[8px]">
            <button v-for="status in roomUpdatableStatuses" :key="status" class="flex items-center gap-[8px] border border-[var(--line)] rounded-sm bg-white p-[9px_11px] text-left text-sm text-[var(--ink)] [&_i]:w-[9px] [&_i]:h-[9px] [&_i]:flex-[none] [&_i]:rounded-xs [&_i]:bg-[var(--tone,_var(--plum))] hover:border-[#cbbfd6] aria-pressed:border-[var(--plum)] aria-pressed:bg-[var(--plum-soft)] aria-pressed:font-semibold aria-pressed:text-[var(--plum)]" :class="statusTone[status]" :aria-pressed="selectedRoom.status === status" @click="setRoomStatus(status)"><i aria-hidden="true" />{{ status }}<Check v-if="selectedRoom.status === status" :size="15" class="ml-auto" /></button>
          </div>

          <template v-if="selectedRoom.status === 'Occupied'">
            <h3 class="mt-[24px] text-sm font-[650] text-[var(--ink)]">Guest request</h3>
            <div class="mt-[10px] grid gap-[8px] grid-cols-[1fr]">
              <button class="flex items-center gap-[8px] border border-[var(--line)] rounded-sm bg-white p-[9px_11px] text-left text-sm text-[var(--ink)] [&_i]:w-[9px] [&_i]:h-[9px] [&_i]:flex-[none] [&_i]:rounded-xs [&_i]:bg-[var(--tone,_var(--plum))] hover:border-[#cbbfd6] aria-pressed:border-[var(--plum)] aria-pressed:bg-[var(--plum-soft)] aria-pressed:font-semibold aria-pressed:text-[var(--plum)]" :aria-pressed="!serviceRequestFor(selectedRoom.number)" @click="setServiceRequest(null)">None</button>
              <button v-for="item in guestServiceRequests" :key="item.code" class="flex items-center gap-[8px] border border-[var(--line)] rounded-sm bg-white p-[9px_11px] text-left text-sm text-[var(--ink)] [&_i]:w-[9px] [&_i]:h-[9px] [&_i]:flex-[none] [&_i]:rounded-xs [&_i]:bg-[var(--tone,_var(--plum))] hover:border-[#cbbfd6] aria-pressed:border-[var(--plum)] aria-pressed:bg-[var(--plum-soft)] aria-pressed:font-semibold aria-pressed:text-[var(--plum)]" :aria-pressed="serviceRequestFor(selectedRoom.number) === item.code" :title="item.meaning" @click="setServiceRequest(item.code)"><b class="rounded-xs bg-[#fbe7ea] p-[0_5px] text-xs font-bold text-[#b4233c]">{{ item.code }}</b>{{ item.label }}</button>
            </div>
          </template>

          <dl v-if="panelRoom?.building || panelRoom?.view" class="mt-[12px] grid gap-[6px] text-sm [&_div]:flex [&_div]:justify-between [&_dt]:text-(--muted) [&_dd]:font-semibold">
            <div v-if="panelRoom?.building"><dt>Building</dt><dd>{{ panelRoom.building }}</dd></div>
            <div v-if="panelRoom?.view"><dt>View</dt><dd>{{ panelRoom.view }}</dd></div>
          </dl>

          <template v-if="assignCandidates.length">
            <h3 class="mt-[24px] text-sm font-[650] text-(--ink)">Assign an arrival</h3>
            <p class="mt-[4px] text-xs text-(--muted)">Bookings due {{ dateWindow.from === today ? 'today' : formatDate(dateWindow.from) }} with no room yet, for which this room is free.</p>
            <ul class="mt-[8px] divide-y divide-(--line) rounded-sm border border-(--line)">
              <li v-for="reservation in assignCandidates" :key="reservation.id" class="flex items-center justify-between gap-[8px] px-[10px] py-[8px] text-sm">
                <span class="min-w-0"><b class="block truncate">{{ reservation.guest }}</b><span class="text-xs text-(--muted)">{{ reservation.id }} · {{ reservation.roomType }}<b v-if="reservation.roomType !== selectedRoom.type" class="ml-1 text-[#6a4a9c]">upgrade</b></span></span>
                <button type="button" class="shrink-0 rounded-sm border border-(--line) px-[10px] py-[5px] text-sm font-semibold text-(--plum) hover:border-(--plum) disabled:opacity-60" :disabled="assignSaving === reservation.id" @click="assignHere(reservation)">Assign</button>
              </li>
            </ul>
            <label v-if="assignCandidates.some((reservation) => reservation.roomType !== selectedRoom?.type)" class="mt-[8px] block text-sm font-semibold text-(--muted)">Reason, for a different room type<select v-model="assignReason" class="mt-[6px] block h-[36px] w-full rounded-sm border border-(--line) bg-white px-[8px] text-sm font-normal text-(--ink)"><option value="">Choose a reason</option><option v-for="reason in UPGRADE_REASONS" :key="reason">{{ reason }}</option></select></label>
          </template>

          <h3 class="mt-[24px] text-sm font-[650] text-(--ink)">Coming up in this room</h3>
          <ul v-if="upcomingStays.length" class="mt-[8px] space-y-[6px] text-sm">
            <li v-for="reservation in upcomingStays" :key="reservation.id" class="flex justify-between gap-[8px]"><button type="button" class="truncate text-left font-semibold text-(--plum) hover:underline" @click="openBookingAtDesk(reservation)">{{ reservation.guest }}</button><span class="shrink-0 text-(--muted) tabular-nums">{{ formatDate(reservation.checkIn) }} – {{ formatDate(reservation.checkOut) }}</span></li>
          </ul>
          <p v-else class="mt-[6px] text-sm text-(--muted)">No bookings assigned to this room.</p>

          <h3 class="mt-[24px] text-sm font-[650] text-(--ink)">Blocks</h3>
          <ul v-if="panelBlocks.length" class="mt-[8px] space-y-[6px]">
            <li v-for="block in panelBlocks" :key="block.id" class="flex items-start justify-between gap-[8px] rounded-sm bg-(--canvas) px-[10px] py-[8px] text-sm">
              <span><b>{{ block.kind }}</b> · {{ formatDate(block.startsOn) }} to {{ formatDate(shiftDate(block.endsOn, -1)) }}<span class="block text-xs text-(--muted)">{{ block.reason }}</span></span>
              <button v-if="can('update-room-status')" type="button" class="shrink-0 text-sm font-semibold text-(--plum) hover:underline" @click="releaseBlock(block.id)">Release</button>
            </li>
          </ul>
          <p v-else class="mt-[6px] text-sm text-(--muted)">No blocks on this room.</p>
          <template v-if="can('update-room-status')">
            <button v-if="!showBlockForm" type="button" class="mt-[8px] text-sm font-semibold text-(--plum) hover:underline" @click="showBlockForm = true; roomStatusError = ''">Block this room</button>
            <form v-else class="mt-[8px] grid grid-cols-2 gap-[8px] rounded-sm border border-(--line) p-[10px] text-sm" @submit.prevent="saveBlock">
              <label class="col-span-2 block font-semibold text-(--muted)">Kind<select v-model="blockDraft.kind" class="mt-[4px] block h-[36px] w-full rounded-sm border border-(--line) bg-white px-[8px] font-normal text-(--ink)"><option>Out of order</option><option>Out of service</option><option>House use</option></select></label>
              <label class="block font-semibold text-(--muted)">First night<input v-model="blockDraft.startsOn" type="date" class="mt-[4px] block h-[36px] w-full rounded-sm border border-(--line) px-[6px] font-normal text-(--ink)" /></label>
              <label class="block font-semibold text-(--muted)">Last night<input v-model="blockDraft.lastNight" type="date" :min="blockDraft.startsOn" class="mt-[4px] block h-[36px] w-full rounded-sm border border-(--line) px-[6px] font-normal text-(--ink)" /></label>
              <label class="col-span-2 block font-semibold text-(--muted)">Reason<input v-model="blockDraft.reason" maxlength="200" class="mt-[4px] block h-[36px] w-full rounded-sm border border-(--line) px-[8px] font-normal text-(--ink)" placeholder="e.g. Aircon repair, staff use" /></label>
              <p class="col-span-2 text-xs text-(--muted)">Out of order: broken, not sellable. Out of service: sellable soon, minor work. House use: kept for staff or the hotel.</p>
              <div class="col-span-2 flex justify-end gap-[6px]"><button type="button" class="rounded-sm px-[10px] py-[6px] hover:bg-(--canvas)" @click="showBlockForm = false">Cancel</button><button type="submit" class="rounded-sm bg-(--plum) px-[12px] py-[6px] font-semibold text-white disabled:opacity-60" :disabled="blockSaving">Block room</button></div>
            </form>
          </template>

          <h3 class="mt-[24px] text-sm font-[650] text-(--ink)">Room notes</h3>
          <textarea v-model="notesDraft" rows="2" maxlength="1000" :readonly="!can('update-room-status')" class="mt-[8px] block w-full rounded-sm border border-(--line) px-[10px] py-[8px] text-sm" placeholder="e.g. Connecting door to 105, noisy aircon reported" />
          <button v-if="can('update-room-status') && notesDraft !== (panelRoom?.notes || '')" type="button" class="mt-[6px] rounded-sm bg-(--plum) px-[12px] py-[6px] text-sm font-semibold text-white" @click="saveNotes">Save notes</button>

          <p v-if="roomStatusError" role="alert" class="mt-[16px] rounded-sm bg-[#fbe7ea] p-[10px_12px] text-sm text-[#8f1d31]">{{ roomStatusError }}</p>
        </div>
      </aside>
    </div>
  </Transition>
</template>
