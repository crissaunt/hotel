<script setup lang="ts">
import { computed, nextTick, ref } from 'vue'
import { ArrowRight, BedDouble, Check, CircleAlert, DoorOpen, X } from '@lucide/vue'
import { reservations } from '@/features/front-office/stores/reservations'
import { housekeepingRooms as floorRooms } from '@/features/housekeeping/stores/housekeeping'
import { api } from '@/api/frontOffice'
import { roomIdFor, saveAndReload } from '@/features/front-office/stores/frontOfficeData'
import { addBellTask } from '@/features/front-office/stores/bell'
import { formatHotelDate } from '@/utils/time'

const selectedReservationId = ref('')
const destinationRoom = ref('')
const transferReason = ref('')
const otherReason = ref('')
const transferError = ref('')
const transferNotice = ref('')

const inHouseGuests = computed(() => reservations.value.filter((reservation) => reservation.status === 'In house' && reservation.room !== 'Unassigned'))
const selectedGuest = computed(() => inHouseGuests.value.find((reservation) => reservation.id === selectedReservationId.value) || null)

function roomType(roomNumber: string) {
  return floorRooms.value.find((room) => room.number === roomNumber)?.type || '—'
}

// A guest can only move into a vacant, clean room that nobody else holds for the rest of their stay.
const vacantRooms = computed(() => floorRooms.value.filter((room) => {
  const guest = selectedGuest.value
  if (!guest || room.number === guest.room || room.statusCode !== 'VC') return false
  return !reservations.value.some((reservation) => reservation.id !== guest.id
    && reservation.room === room.number
    && !['Cancelled', 'No show', 'Checked out'].includes(reservation.status)
    && guest.checkIn < reservation.checkOut
    && guest.checkOut > reservation.checkIn)
}).map((room) => room.number))

function formatDate(value: string) {
  return formatHotelDate(value, { day: 'numeric', month: 'short' })
}
function nights(checkIn: string, checkOut: string) {
  return Math.max(0, Math.round((Date.parse(`${checkOut}T00:00:00Z`) - Date.parse(`${checkIn}T00:00:00Z`)) / 86_400_000))
}
// In-house guests in room order, so the list reads like the room rack.
const guestList = computed(() => [...inHouseGuests.value].sort((a, b) => a.room.localeCompare(b.room, undefined, { numeric: true })))

// The move dialog opens for one guest; focus returns to that guest's button when it closes.
const showTransfer = ref(false)
const transferDialog = ref<HTMLElement | null>(null)
let transferOpener: HTMLElement | null = null
async function openTransfer(reservationId: string) {
  transferOpener = document.activeElement instanceof HTMLElement ? document.activeElement : null
  selectedReservationId.value = reservationId
  selectGuest()
  showTransfer.value = true
  await nextTick()
  transferDialog.value?.querySelector<HTMLElement>('button[aria-pressed], select')?.focus()
}
function closeTransfer() {
  showTransfer.value = false
  void nextTick(() => transferOpener?.focus())
}
// Rooms of the guest's own type come first; a different type is a change of room category.
const sameTypeRooms = computed(() => vacantRooms.value.filter((room) => selectedGuest.value && roomType(room) === roomType(selectedGuest.value.room)))
const otherTypeRooms = computed(() => vacantRooms.value.filter((room) => !sameTypeRooms.value.includes(room)))

function selectGuest() {
  destinationRoom.value = ''
  transferReason.value = ''
  otherReason.value = ''
  transferError.value = ''
  transferNotice.value = ''
}

async function transferGuest() {
  transferError.value = ''
  transferNotice.value = ''
  const guest = selectedGuest.value
  if (!guest?.apiId) {
    transferError.value = 'Choose an in-house guest first.'
    return
  }
  if (!destinationRoom.value || !vacantRooms.value.includes(destinationRoom.value)) {
    transferError.value = 'Choose a vacant room for the guest’s full remaining stay.'
    return
  }
  const reason = transferReason.value === 'Other' ? otherReason.value.trim() : transferReason.value
  if (!reason) {
    transferError.value = 'Choose a reason for the room transfer.'
    return
  }
  const roomId = roomIdFor(destinationRoom.value)
  if (!roomId) return
  const oldRoom = guest.room
  const newRoom = destinationRoom.value
  const reservationId = guest.apiId
  // The server moves the stay, marks the old room dirty and the new one occupied.
  transferError.value = await saveAndReload(() => api.transferRoom(reservationId, roomId, reason))
  if (transferError.value) return
  // The bell desk moves the guest's luggage. Bell tasks live in the app only.
  addBellTask({ kind: 'Room move', room: newRoom, fromRoom: oldRoom, guest: guest.guest, reservationId: guest.id, note: `Room transfer: ${reason}` })
  showTransfer.value = false
  transferNotice.value = `${guest.guest} has been transferred from room ${oldRoom} to room ${newRoom}. Room ${oldRoom} is now waiting for housekeeping, and the bell desk has a task to move the luggage.`
  selectedReservationId.value = ''
  destinationRoom.value = ''
  transferReason.value = ''
  otherReason.value = ''
}

const transferHistory = computed(() => reservations.value.flatMap((reservation) => [...(reservation.roomTransferHistory || [])].reverse().map((transfer, index) => ({
  key: `${reservation.id}-${index}`,
  guest: reservation.guest,
  ...transfer,
}))))
</script>

<template>
  <section class="text-[var(--ink)] [--plum:#35004b] [--plum-soft:#f1e9f5] [--ink:#22182a] [--muted:#675e70] [--line:#e6e0eb] [--canvas:#f7f5f9] [&_button:focus-visible]:outline-2 [&_button:focus-visible]:outline-[var(--plum)] [&_button:focus-visible]:outline-offset-2 [&_select:focus-visible]:outline-2 [&_select:focus-visible]:outline-[var(--plum)] [&_input:focus-visible]:outline-2 [&_input:focus-visible]:outline-[var(--plum)]">
    <header class="border-b border-[var(--line)] pb-[14px]">
      <h1 class="text-2xl leading-[1.2] font-bold tracking-[-0.015em] text-[var(--plum)]">Room transfer</h1>
      <p class="mt-[2px] max-w-[70ch] text-sm text-[var(--muted)]">Move an in-house guest to another room. Dates, charges and payments stay on the same reservation.</p>
    </header>

    <div v-if="transferNotice" role="status" class="mt-[16px] flex items-start gap-[8px] rounded-sm bg-[#e6f3ec] px-[14px] py-[10px] text-sm text-[#17603f]">
      <Check :size="16" class="mt-[2px] shrink-0" aria-hidden="true" />
      <span>{{ transferNotice }}</span>
    </div>

    <!-- In-house guests: one row each, Move room on the right. -->
    <section class="mt-[20px]" aria-labelledby="transfer-guests-title">
      <h2 id="transfer-guests-title" class="flex items-baseline gap-[8px] text-base font-semibold">In-house guests <span class="text-sm font-normal text-[var(--muted)] tabular-nums">{{ guestList.length }}</span></h2>
      <div v-if="guestList.length" class="mt-[10px] overflow-x-auto rounded-sm border border-[var(--line)] bg-white">
        <table class="w-full min-w-[760px] border-collapse text-left text-sm">
          <thead class="bg-[var(--canvas)] text-xs font-semibold tracking-[0.02em] text-[var(--muted)] uppercase">
            <tr>
              <th scope="col" class="px-[14px] py-[9px]">Guest</th>
              <th scope="col" class="px-[14px] py-[9px] text-right">Room</th>
              <th scope="col" class="px-[14px] py-[9px]">Room type</th>
              <th scope="col" class="px-[14px] py-[9px]">Stay</th>
              <th scope="col" class="px-[14px] py-[9px] text-right">Nights</th>
              <th scope="col" class="px-[14px] py-[9px] text-right">Actions</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="reservation in guestList" :key="reservation.id" class="border-t border-[var(--line)] hover:bg-[#fbfafc]">
              <td class="max-w-[300px] px-[14px] py-[12px]"><p class="truncate text-base font-semibold" :title="reservation.guest">{{ reservation.guest }}</p></td>
              <td class="px-[14px] py-[12px] text-right text-lg font-bold tabular-nums">{{ reservation.room }}</td>
              <td class="px-[14px] py-[12px] whitespace-nowrap">{{ roomType(reservation.room) }}</td>
              <td class="px-[14px] py-[12px] font-semibold whitespace-nowrap tabular-nums">{{ formatDate(reservation.checkIn) }} <span class="font-normal text-[var(--muted)]">→</span> {{ formatDate(reservation.checkOut) }}</td>
              <td class="px-[14px] py-[12px] text-right tabular-nums">{{ nights(reservation.checkIn, reservation.checkOut) }}</td>
              <td class="px-[14px] py-[10px] text-right">
                <button type="button" class="inline-flex min-h-[34px] items-center gap-[6px] rounded-sm bg-[var(--plum)] px-[12px] text-sm font-semibold whitespace-nowrap text-white hover:bg-[#4a0a66]" aria-haspopup="dialog" @click="openTransfer(reservation.id)"><DoorOpen :size="14" aria-hidden="true" /> Move room</button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <div v-else class="mt-[10px] rounded-sm border border-dashed border-[var(--line)] bg-white px-[16px] py-[40px] text-center">
        <BedDouble :size="22" class="mx-auto text-[#a79aaf]" aria-hidden="true" />
        <p class="mt-[8px] text-base font-semibold">No in-house guests to transfer</p>
        <p class="mt-[2px] text-sm text-[var(--muted)]">Guests appear here after they check in at the front desk.</p>
      </div>
    </section>

    <!-- History -->
    <section class="mt-[32px]" aria-labelledby="transfer-history-title">
      <h2 id="transfer-history-title" class="flex items-baseline gap-[8px] text-base font-semibold">Room transfers <span class="text-sm font-normal text-[var(--muted)] tabular-nums">{{ transferHistory.length }}</span></h2>
      <div v-if="transferHistory.length" class="mt-[10px] overflow-x-auto rounded-sm border border-[var(--line)] bg-white">
        <table class="w-full min-w-[640px] border-collapse text-left text-sm">
          <thead class="bg-[var(--canvas)] text-xs font-semibold tracking-[0.02em] text-[var(--muted)] uppercase">
            <tr>
              <th scope="col" class="px-[14px] py-[9px]">Date</th>
              <th scope="col" class="px-[14px] py-[9px]">Guest</th>
              <th scope="col" class="px-[14px] py-[9px] text-right">From</th>
              <th scope="col" class="px-[14px] py-[9px] text-right">To</th>
              <th scope="col" class="px-[14px] py-[9px]">Reason</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="transfer in transferHistory" :key="transfer.key" class="border-t border-[var(--line)]">
              <td class="px-[14px] py-[11px] whitespace-nowrap tabular-nums">{{ formatDate(transfer.date) }}</td>
              <td class="px-[14px] py-[11px] font-semibold whitespace-nowrap">{{ transfer.guest }}</td>
              <td class="px-[14px] py-[11px] text-right font-bold tabular-nums text-[var(--muted)]">{{ transfer.fromRoom }}</td>
              <td class="px-[14px] py-[11px] text-right font-bold tabular-nums">{{ transfer.toRoom }}</td>
              <td class="px-[14px] py-[11px] text-[var(--muted)]">{{ transfer.reason }}</td>
            </tr>
          </tbody>
        </table>
      </div>
      <p v-else class="mt-[10px] text-sm text-[var(--muted)]">No room transfers yet.</p>
    </section>

    <!-- Move room: pick the new room and the reason for one guest. -->
    <div v-if="showTransfer && selectedGuest" class="fixed inset-0 z-[60] flex items-start justify-center overflow-y-auto bg-[rgb(24_34_39_/_38%)] p-[16px] pt-[8vh]" @click.self="closeTransfer" @keydown.esc="closeTransfer">
      <section ref="transferDialog" class="w-[min(100%,_620px)] rounded-[10px] border border-[#e8e0ef] bg-white shadow-[0_24px_70px_rgb(35_25_45_/_24%)]" role="dialog" aria-modal="true" aria-labelledby="transfer-title">
        <header class="flex items-start justify-between gap-[12px] border-b border-[var(--line)] px-[22px] py-[16px]">
          <div>
            <h2 id="transfer-title" class="text-lg font-semibold text-[var(--plum)]">Move {{ selectedGuest.guest }}</h2>
            <p class="mt-[2px] flex items-center gap-[6px] text-sm text-[var(--muted)]">Room <b class="text-[var(--ink)] tabular-nums">{{ selectedGuest.room }}</b> {{ roomType(selectedGuest.room) }} <ArrowRight :size="14" aria-hidden="true" /> <b v-if="destinationRoom" class="text-[var(--plum)] tabular-nums">{{ destinationRoom }}</b><span v-else>new room</span></p>
            <p class="mt-[2px] text-sm text-[var(--muted)]">Staying {{ formatDate(selectedGuest.checkIn) }} → {{ formatDate(selectedGuest.checkOut) }}</p>
          </div>
          <button type="button" class="rounded-sm p-1.5 text-[#84908f] hover:bg-[#f1f3ef]" aria-label="Close room transfer" @click="closeTransfer"><X :size="16" /></button>
        </header>

        <div class="px-[22px] py-[18px]">
          <p class="text-sm font-semibold text-[var(--muted)]">New room</p>
          <p class="mt-[2px] text-xs text-[#8c858f]">Vacant, clean rooms free for the guest’s whole remaining stay.</p>
          <template v-if="vacantRooms.length">
            <div v-if="sameTypeRooms.length" class="mt-[10px]">
              <p class="text-xs font-semibold text-[var(--muted)]">Same type: {{ roomType(selectedGuest.room) }}</p>
              <div class="mt-[6px] grid grid-cols-[repeat(auto-fill,minmax(96px,1fr))] gap-[8px]">
              <button
                v-for="room in sameTypeRooms"
                :key="room"
                type="button"
                :aria-pressed="destinationRoom === room"
                class="flex flex-col items-start rounded-sm border px-[12px] py-[8px] text-left transition-colors"
                :class="destinationRoom === room ? 'border-[var(--plum)] bg-[var(--plum-soft)] text-[var(--plum)] ring-1 ring-[var(--plum)]' : 'border-[var(--line)] bg-white text-[var(--ink)] hover:border-[#c9b8d6]'"
                @click="destinationRoom = room"
              >
                <span class="text-lg leading-tight font-bold tabular-nums">{{ room }}</span>
                <span class="text-xs text-[var(--muted)]">{{ roomType(room) }}</span>
              </button>
              </div>
            </div>
            <div v-if="otherTypeRooms.length" class="mt-[12px]">
              <p class="text-xs font-semibold text-[var(--muted)]">Other room types</p>
              <div class="mt-[6px] grid grid-cols-[repeat(auto-fill,minmax(96px,1fr))] gap-[8px]">
              <button
                v-for="room in otherTypeRooms"
                :key="room"
                type="button"
                :aria-pressed="destinationRoom === room"
                class="flex flex-col items-start rounded-sm border px-[12px] py-[8px] text-left transition-colors"
                :class="destinationRoom === room ? 'border-[var(--plum)] bg-[var(--plum-soft)] text-[var(--plum)] ring-1 ring-[var(--plum)]' : 'border-[var(--line)] bg-white text-[var(--ink)] hover:border-[#c9b8d6]'"
                @click="destinationRoom = room"
              >
                <span class="text-lg leading-tight font-bold tabular-nums">{{ room }}</span>
                <span class="text-xs text-[var(--muted)]">{{ roomType(room) }}</span>
              </button>
              </div>
            </div>
          </template>
          <p v-else class="mt-[10px] rounded-sm bg-[#fbf0de] px-[12px] py-[10px] text-sm text-[#8a5306]">No vacant, clean room is free for this guest’s whole remaining stay.</p>

          <label class="mt-[18px] block text-sm font-semibold text-[var(--muted)]">
            Reason
            <select v-model="transferReason" class="mt-[6px] block h-[40px] w-full rounded-sm border border-[var(--line)] bg-white px-[10px] text-sm font-normal text-[var(--ink)] focus:border-[var(--plum)] focus:shadow-[0_0_0_3px_var(--plum-soft)] focus:outline-none">
              <option value="">Why is this guest moving?</option>
              <option>Guest request</option>
              <option>Room issue</option>
              <option>Room upgrade</option>
              <option>Operational reason</option>
              <option>Other</option>
            </select>
          </label>
          <label v-if="transferReason === 'Other'" class="mt-[10px] block text-sm font-semibold text-[var(--muted)]">
            Transfer details
            <input v-model="otherReason" class="mt-[6px] block h-[40px] w-full rounded-sm border border-[var(--line)] bg-white px-[10px] text-sm font-normal text-[var(--ink)] focus:border-[var(--plum)] focus:shadow-[0_0_0_3px_var(--plum-soft)] focus:outline-none" placeholder="Why is the guest moving?" />
          </label>
          <p v-if="transferError" role="alert" class="mt-[10px] flex items-center gap-[6px] text-sm text-[#a25454]"><CircleAlert :size="14" aria-hidden="true" /> {{ transferError }}</p>
        </div>

        <footer class="flex flex-col gap-[10px] border-t border-[var(--line)] px-[22px] py-[14px] sm:flex-row sm:items-center sm:justify-between">
          <p class="text-xs text-[#8c858f]">Room {{ selectedGuest.room }} goes to housekeeping as dirty, and the bell desk gets a task to move the luggage.</p>
          <div class="flex shrink-0 gap-[8px]">
            <button type="button" class="h-[40px] rounded-sm border border-[var(--line)] bg-white px-[14px] text-sm hover:bg-[var(--canvas)]" @click="closeTransfer">Cancel</button>
            <button type="button" class="inline-flex h-[40px] items-center gap-[6px] rounded-sm bg-[var(--plum)] px-[16px] text-sm font-semibold text-white hover:enabled:bg-[#4a0a66] disabled:cursor-not-allowed disabled:opacity-45" :disabled="!destinationRoom || !transferReason || (transferReason === 'Other' && !otherReason.trim())" @click="transferGuest"><DoorOpen :size="16" aria-hidden="true" /> Move guest</button>
          </div>
        </footer>
      </section>
    </div>
  </section>
</template>
