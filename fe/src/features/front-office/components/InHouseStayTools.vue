<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { ArrowRightLeft, CalendarRange, Check, Clock4, LoaderCircle, MessageSquare } from '@lucide/vue'
import { api } from '@/api/frontOffice'
import { peso } from '@/utils/money'
import { formatHotelDate, formatHotelTime } from '@/utils/time'
import { reservations, type Reservation } from '@/features/front-office/stores/reservations'
import { property, rateForRoomType, saveAndReload } from '@/features/front-office/stores/frontOfficeData'
import { nextDate } from '@/features/front-office/stores/nightAudit'
import { housekeepingRooms } from '@/features/housekeeping/stores/housekeeping'
import { remainingNights, roomMoveKind } from '@/features/front-office/deskBoard'

/**
 * Changes to a stay already in progress: a new departure date (extend or shorten), a move to another room
 * (same type, upgrade or downgrade), a late check-out, and messages left for the guest.
 */
const props = defineProps<{ reservation: Reservation; today: string }>()
const emit = defineEmits<{ notice: [message: string] }>()

type Tool = 'departure' | 'move' | 'late' | 'message'
const tool = ref<Tool | null>(null)
const error = ref('')
const saving = ref(false)
function toggle(next: Tool) {
  tool.value = tool.value === next ? null : next
  error.value = ''
}
watch(() => props.reservation.id, () => { tool.value = null })
async function save(change: () => Promise<unknown>, done: string) {
  saving.value = true
  error.value = await saveAndReload(change)
  saving.value = false
  if (error.value) return false
  emit('notice', done)
  tool.value = null
  return true
}
const longDate = (value: string) => formatHotelDate(value, { weekday: 'short', day: 'numeric', month: 'short' })
const dayCount = (from: string, to: string) => Math.round((new Date(`${to}T12:00:00Z`).getTime() - new Date(`${from}T12:00:00Z`).getTime()) / 86400000)

// Extend or shorten: any date after today. Leaving today is a check-out.
const departure = ref('')
watch(tool, (open) => { if (open === 'departure') departure.value = props.reservation.checkOut })
const departureChange = computed(() => departure.value ? dayCount(props.reservation.checkOut, departure.value) : 0)
function saveDeparture() {
  const id = props.reservation.apiId
  if (!id) return
  if (!departure.value || departure.value <= props.today) return void (error.value = 'Choose a date after today. To leave today, check the guest out.')
  if (!departureChange.value) return void (error.value = 'The guest already leaves on that date.')
  const nights = Math.abs(departureChange.value)
  void save(() => api.changeDeparture(id, departure.value), departureChange.value > 0
    ? `${props.reservation.guest}’s stay extended by ${nights} night${nights === 1 ? '' : 's'}, now leaving ${longDate(departure.value)}.`
    : `${props.reservation.guest}’s stay shortened by ${nights} night${nights === 1 ? '' : 's'}, now leaving ${longDate(departure.value)}.`)
}

// Move room: a vacant, clean room free for the rest of the stay. A different type is an upgrade or downgrade.
const MOVE_REASONS = ['Guest request', 'Maintenance problem in the room', 'Noise or disturbance', 'Complimentary upgrade', 'Paid upgrade', 'Downgrade at guest’s request', 'Other'] as const
const moveRoom = ref('')
const moveReason = ref('')
const moveNote = ref('')
const moveRate = ref<'keep' | 'new'>('keep')
const currentType = computed(() => props.reservation.roomType || housekeepingRooms.value.find((room) => room.number === props.reservation.room)?.type || '')
function isFree(number: string) {
  return !reservations.value.some((other) => other.id !== props.reservation.id && other.room === number
    && !['Cancelled', 'No show', 'Checked out', 'Waitlisted', 'Refused'].includes(other.status)
    && props.today < other.checkOut && props.reservation.checkOut > other.checkIn)
}
const moveOptions = computed(() => housekeepingRooms.value
  .filter((room) => room.id && room.number !== props.reservation.room && !room.outOfService && room.statusCode !== 'OOO' && room.statusCode !== 'OOS'
    && room.occupancy !== 'Occupied' && !['Dirty', 'Cleaning', 'Inspection', 'Pick up'].includes(room.taskState) && isFree(room.number))
  .map((room) => ({ ...room, kind: roomMoveKind(currentType.value, rateForRoomType(currentType.value), room.type, rateForRoomType(room.type)) }))
  .sort((a, b) => Number(a.kind !== 'Same type') - Number(b.kind !== 'Same type') || a.number.localeCompare(b.number, undefined, { numeric: true })))
const chosenMove = computed(() => moveOptions.value.find((room) => room.number === moveRoom.value))
const newTypeRate = computed(() => chosenMove.value ? rateForRoomType(chosenMove.value.type) : 0)
watch(moveRoom, () => { moveRate.value = 'keep' })
function saveMove() {
  const id = props.reservation.apiId
  const room = chosenMove.value
  if (!id) return
  if (!room?.id) return void (error.value = 'Choose the room the guest is moving to.')
  if (!moveReason.value) return void (error.value = 'Choose why the guest is moving.')
  if (moveReason.value === 'Other' && !moveNote.value.trim()) return void (error.value = 'Describe the reason for the move.')
  const reason = [room.kind === 'Same type' ? '' : `${room.kind} to ${room.type}`, moveReason.value === 'Other' ? '' : moveReason.value, moveNote.value.trim()].filter(Boolean).join(': ')
  const roomId = room.id
  const reprice = room.kind !== 'Same type' && moveRate.value === 'new' && newTypeRate.value > 0
  const nights = remainingNights(props.today, props.reservation.checkOut)
  void save(async () => {
    await api.transferRoom(id, roomId, reason)
    if (reprice && nights.length) await api.setNightlyRates(id, nights.map((date) => ({ date, amount: newTypeRate.value })))
  }, `${props.reservation.guest} moved from room ${props.reservation.room} to ${room.number}${reprice ? ` at ${peso(newTypeRate.value)} a night` : ''}. Room ${props.reservation.room} goes to housekeeping.`)
    .then((done) => { if (done) { moveRoom.value = ''; moveReason.value = ''; moveNote.value = '' } })
}

// Late check-out: a time after the standard check-out on the departure day, with an optional fee.
const standardCheckout = computed(() => (property.value?.check_out_time || '12:00').slice(0, 5))
const lateTime = ref('14:00')
const lateFee = ref<number | ''>('')
watch(tool, (open) => {
  if (open !== 'late') return
  lateTime.value = props.reservation.lateCheckoutTime || '14:00'
  lateFee.value = ''
})
function saveLate() {
  const id = props.reservation.apiId
  if (!id) return
  if (!lateTime.value || lateTime.value <= standardCheckout.value) return void (error.value = `Choose a time after the standard check-out at ${standardCheckout.value}.`)
  const fee = Number(lateFee.value) || 0
  if (fee < 0) return void (error.value = 'The fee cannot be negative.')
  void save(() => api.arrangeLateCheckout(id, lateTime.value, fee), `${props.reservation.guest} may stay until ${lateTime.value} on ${longDate(props.reservation.checkOut)}${fee ? `. ${peso(fee)} posted to the folio` : ''}.`)
}
function withdrawLate() {
  const id = props.reservation.apiId
  if (!id) return
  void save(() => api.arrangeLateCheckout(id, null), `Late check-out for ${props.reservation.guest} withdrawn.`)
}

// Messages: taken for the guest at the desk, handed over later.
const messageFrom = ref('')
const messageContact = ref('')
const messageText = ref('')
const messages = computed(() => [...(props.reservation.guestMessages || [])].reverse())
const waiting = computed(() => messages.value.filter((message) => !message.deliveredAt).length)
function saveMessage() {
  const id = props.reservation.apiId
  if (!id) return
  if (!messageFrom.value.trim() || !messageText.value.trim()) return void (error.value = 'Enter who the message is from and the message.')
  void save(() => api.takeGuestMessage(id, { from_name: messageFrom.value.trim(), from_contact: messageContact.value.trim() || null, message: messageText.value.trim() }), `Message for ${props.reservation.guest} saved. Hand it over when the guest is reached.`)
    .then((done) => { if (done) { messageFrom.value = ''; messageContact.value = ''; messageText.value = '' } })
}
async function deliver(messageId: number) {
  error.value = await saveAndReload(() => api.deliverGuestMessage(messageId))
  if (!error.value) emit('notice', `Message handed to ${props.reservation.guest}.`)
}
const toolButton = 'inline-flex items-center justify-center gap-[6px] whitespace-nowrap rounded-sm border px-[12px] py-[7px] text-sm font-medium'
const field = 'mt-[6px] block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none'
</script>

<template>
  <section class="rounded-[8px] border border-[#e6e9e4] bg-white p-4" aria-label="Change this stay">
    <h3 class="text-base font-semibold text-[#30243e]">Change the stay</h3>
    <div class="mt-3 flex flex-wrap gap-2">
      <button type="button" :class="[toolButton, tool === 'departure' ? 'border-[#35004b] bg-[#f1e9f5] text-[#35004b]' : 'border-[#e6e0eb] bg-white text-[#35004b] hover:border-[#35004b]']" :aria-expanded="tool === 'departure'" @click="toggle('departure')"><CalendarRange :size="14" aria-hidden="true" /> Extend or shorten</button>
      <button type="button" :class="[toolButton, tool === 'move' ? 'border-[#35004b] bg-[#f1e9f5] text-[#35004b]' : 'border-[#e6e0eb] bg-white text-[#35004b] hover:border-[#35004b]']" :aria-expanded="tool === 'move'" @click="toggle('move')"><ArrowRightLeft :size="14" aria-hidden="true" /> Move room</button>
      <button type="button" :class="[toolButton, tool === 'late' ? 'border-[#35004b] bg-[#f1e9f5] text-[#35004b]' : 'border-[#e6e0eb] bg-white text-[#35004b] hover:border-[#35004b]']" :aria-expanded="tool === 'late'" @click="toggle('late')"><Clock4 :size="14" aria-hidden="true" /> Late check-out<span v-if="reservation.lateCheckoutTime" class="text-xs tabular-nums"> · {{ reservation.lateCheckoutTime }}</span></button>
      <button type="button" :class="[toolButton, tool === 'message' ? 'border-[#35004b] bg-[#f1e9f5] text-[#35004b]' : 'border-[#e6e0eb] bg-white text-[#35004b] hover:border-[#35004b]']" :aria-expanded="tool === 'message'" @click="toggle('message')"><MessageSquare :size="14" aria-hidden="true" /> Messages<span v-if="waiting" class="rounded-[999px] bg-[#35004b] px-[6px] text-xs text-white tabular-nums">{{ waiting }}</span></button>
    </div>

    <form v-if="tool === 'departure'" class="mt-4 rounded-sm border border-[#e6e9e4] bg-[#fbfcfa] p-3" @submit.prevent="saveDeparture">
      <p class="text-sm text-[#52616a]">Now leaving {{ longDate(reservation.checkOut) }}. A later date keeps the guest in room {{ reservation.room }} if it is free; an earlier one releases the unused nights.</p>
      <div class="mt-2 flex flex-wrap items-end gap-3">
        <label class="block text-sm font-semibold text-[#675e70]">New departure<input v-model="departure" type="date" :min="nextDate(today)" :class="field" /></label>
        <p v-if="departureChange" class="pb-[10px] text-sm font-semibold" :class="departureChange > 0 ? 'text-[#1f7a55]' : 'text-[#a8650a]'">{{ departureChange > 0 ? `+${departureChange}` : departureChange }} night{{ Math.abs(departureChange) === 1 ? '' : 's' }}</p>
        <button type="submit" class="ml-auto inline-flex min-h-[40px] items-center gap-[6px] rounded-sm bg-[#35004b] px-[14px] text-sm font-semibold text-white hover:bg-[#4a0a66] disabled:opacity-60" :disabled="saving"><LoaderCircle v-if="saving" :size="14" class="animate-spin" /><Check v-else :size="14" /> {{ departureChange < 0 ? 'Shorten stay' : 'Extend stay' }}</button>
      </div>
    </form>

    <form v-else-if="tool === 'move'" class="mt-4 rounded-sm border border-[#e6e9e4] bg-[#fbfcfa] p-3" @submit.prevent="saveMove">
      <p class="text-sm text-[#52616a]">Rooms that are vacant, clean and free until {{ longDate(reservation.checkOut) }}. The old room goes to housekeeping as dirty.</p>
      <div class="mt-2 grid gap-3 sm:grid-cols-2">
        <label class="block text-sm font-semibold text-[#675e70]">Move to<select v-model="moveRoom" :class="field"><option value="">Choose a room</option><option v-for="room in moveOptions" :key="room.number" :value="room.number">Room {{ room.number }} · {{ room.type }}{{ room.kind === 'Same type' ? '' : ` (${room.kind.toLowerCase()})` }}</option></select></label>
        <label class="block text-sm font-semibold text-[#675e70]">Reason<select v-model="moveReason" :class="field"><option value="">Choose a reason</option><option v-for="reason in MOVE_REASONS" :key="reason">{{ reason }}</option></select></label>
        <label class="block text-sm font-semibold text-[#675e70] sm:col-span-2">Note<input v-model="moveNote" maxlength="150" :class="field" :placeholder="moveReason === 'Other' ? 'Required: why the guest is moving' : 'Optional'" /></label>
      </div>
      <fieldset v-if="chosenMove && chosenMove.kind !== 'Same type'" class="mt-3 text-sm">
        <legend class="font-semibold text-[#675e70]">{{ chosenMove.kind }} from {{ currentType }} to {{ chosenMove.type }}: rate for the remaining nights</legend>
        <label class="mt-2 flex items-center gap-2"><input v-model="moveRate" type="radio" value="keep" class="accent-[#35004b]" /> Keep {{ peso(reservation.rate) }} a night</label>
        <label v-if="newTypeRate" class="mt-1 flex items-center gap-2"><input v-model="moveRate" type="radio" value="new" class="accent-[#35004b]" /> Use the {{ chosenMove.type }} rate, {{ peso(newTypeRate) }} a night</label>
      </fieldset>
      <p v-if="!moveOptions.length" class="mt-2 text-sm text-[#a8650a]">No room is vacant, clean and free for the rest of this stay.</p>
      <div class="mt-3 flex justify-end"><button type="submit" class="inline-flex min-h-[40px] items-center gap-[6px] rounded-sm bg-[#35004b] px-[14px] text-sm font-semibold text-white hover:bg-[#4a0a66] disabled:opacity-60" :disabled="saving || !moveOptions.length"><LoaderCircle v-if="saving" :size="14" class="animate-spin" /><ArrowRightLeft v-else :size="14" /> Move guest</button></div>
    </form>

    <form v-else-if="tool === 'late'" class="mt-4 rounded-sm border border-[#e6e9e4] bg-[#fbfcfa] p-3" @submit.prevent="saveLate">
      <p class="text-sm text-[#52616a]">Standard check-out is {{ standardCheckout }} on {{ longDate(reservation.checkOut) }}.<template v-if="reservation.lateCheckoutTime"> Agreed: until <b>{{ reservation.lateCheckoutTime }}</b>.</template> A fee is posted to the folio straight away.</p>
      <div class="mt-2 flex flex-wrap items-end gap-3">
        <label class="block text-sm font-semibold text-[#675e70]">Leave by<input v-model="lateTime" type="time" :min="standardCheckout" :class="field" /></label>
        <label class="block text-sm font-semibold text-[#675e70]">Fee (₱, optional)<input v-model.number="lateFee" type="number" min="0" step="0.01" :class="field" placeholder="0.00" /></label>
        <div class="ml-auto flex gap-2">
          <button v-if="reservation.lateCheckoutTime" type="button" class="min-h-[40px] rounded-sm border border-[#e6e0eb] bg-white px-[12px] text-sm text-[#22182a] hover:bg-[#f7f5f9] disabled:opacity-60" :disabled="saving" @click="withdrawLate">Withdraw</button>
          <button type="submit" class="inline-flex min-h-[40px] items-center gap-[6px] rounded-sm bg-[#35004b] px-[14px] text-sm font-semibold text-white hover:bg-[#4a0a66] disabled:opacity-60" :disabled="saving"><LoaderCircle v-if="saving" :size="14" class="animate-spin" /><Check v-else :size="14" /> {{ reservation.lateCheckoutTime ? 'Change' : 'Approve' }}</button>
        </div>
      </div>
    </form>

    <div v-else-if="tool === 'message'" class="mt-4 rounded-sm border border-[#e6e9e4] bg-[#fbfcfa] p-3">
      <form class="grid gap-3 sm:grid-cols-2" @submit.prevent="saveMessage">
        <label class="block text-sm font-semibold text-[#675e70]">From<input v-model="messageFrom" maxlength="150" :class="field" placeholder="Caller or visitor’s name" /></label>
        <label class="block text-sm font-semibold text-[#675e70]">Their phone (optional)<input v-model="messageContact" maxlength="100" :class="field" /></label>
        <label class="block text-sm font-semibold text-[#675e70] sm:col-span-2">Message<textarea v-model="messageText" rows="2" maxlength="1000" class="mt-[6px] block w-full rounded-sm border border-[#e6e0eb] bg-white px-[10px] py-[8px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:outline-none" /></label>
        <div class="flex justify-end sm:col-span-2"><button type="submit" class="inline-flex min-h-[40px] items-center gap-[6px] rounded-sm bg-[#35004b] px-[14px] text-sm font-semibold text-white hover:bg-[#4a0a66] disabled:opacity-60" :disabled="saving"><LoaderCircle v-if="saving" :size="14" class="animate-spin" /><MessageSquare v-else :size="14" /> Take message</button></div>
      </form>
      <ul v-if="messages.length" class="mt-3 divide-y divide-[#eceee9] border-t border-[#eceee9]">
        <li v-for="message in messages" :key="message.id" class="flex items-start justify-between gap-3 py-2 text-sm">
          <div class="min-w-0"><p class="text-[#30243e]">{{ message.message }}</p><p class="mt-0.5 text-xs text-[#8c9798]">From {{ message.from }}<template v-if="message.contact"> ({{ message.contact }})</template> · {{ formatHotelDate(message.takenAt, { day: 'numeric', month: 'short' }) }} {{ formatHotelTime(message.takenAt, { hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }) }}</p></div>
          <button v-if="!message.deliveredAt" type="button" class="shrink-0 rounded-sm border border-[#e6e0eb] bg-white px-[10px] py-[5px] text-sm font-semibold text-[#35004b] hover:border-[#35004b]" @click="deliver(message.id)">Delivered</button>
          <span v-else class="shrink-0 text-xs font-semibold text-[#1f7a55]">Delivered</span>
        </li>
      </ul>
    </div>

    <p v-if="error" role="alert" class="mt-3 text-sm text-[#a25454]">{{ error }}</p>
  </section>
</template>
