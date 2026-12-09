<script setup lang="ts">
import { computed, ref } from 'vue'
import { BellRing, Check, CircleAlert, ClipboardCheck, DoorOpen, LoaderCircle, LogIn, LogOut, MessageSquare, Plus, Printer, UsersRound } from '@lucide/vue'
import { api } from '@/api/frontOffice'
import { peso } from '@/utils/money'
import { formatHotelDate, formatHotelTime } from '@/utils/time'
import { reservations, type Reservation } from '@/features/front-office/stores/reservations'
import { property, saveAndReload } from '@/features/front-office/stores/frontOfficeData'
import { nextDate } from '@/features/front-office/stores/nightAudit'
import { arrivalsDue, departuresDue, inHouseList, isLateArrival, isPreRegistered, preRegistrationList, undeliveredMessages, wakeUpCallsOn } from '@/features/front-office/deskBoard'
import GuestDocumentPrint from '@/features/front-office/documents/GuestDocumentPrint.vue'
import { buildRegistrationCard } from '@/features/front-office/documents/guestDocuments'
import { usePrintDocument } from '@/features/front-office/documents/usePrintDocument'

/**
 * The desk's working lists for the business date: who is arriving, tomorrow's arrivals to prepare,
 * who is in house, who is leaving, and the wake-up calls and messages still to handle.
 * Opening a guest hands the booking back to the desk view, which runs check-in, the stay and checkout.
 */
const props = defineProps<{ today: string }>()
const emit = defineEmits<{ open: [reservation: Reservation]; checkout: [reservation: Reservation]; walkIn: [] }>()

type Tab = 'arrivals' | 'pre-registration' | 'in-house' | 'departures' | 'messages'
const tab = ref<Tab>('arrivals')
const tomorrow = computed(() => nextDate(props.today))
const arrivals = computed(() => arrivalsDue(reservations.value, props.today))
const preRegistration = computed(() => preRegistrationList(reservations.value, tomorrow.value))
const inHouse = computed(() => inHouseList(reservations.value))
const departures = computed(() => departuresDue(reservations.value, props.today))
const wakeUps = computed(() => wakeUpCallsOn(reservations.value, props.today))
const messages = computed(() => undeliveredMessages(reservations.value))
const wakeUpsToMake = computed(() => wakeUps.value.filter((call) => call.status === 'Scheduled').length)
const tabs = computed(() => [
  { key: 'arrivals' as const, label: 'Arrivals', icon: LogIn, count: arrivals.value.length },
  { key: 'pre-registration' as const, label: 'Pre-registration', icon: ClipboardCheck, count: preRegistration.value.filter((reservation) => !isPreRegistered(reservation)).length },
  { key: 'in-house' as const, label: 'In house', icon: UsersRound, count: inHouse.value.length },
  { key: 'departures' as const, label: 'Departures', icon: LogOut, count: departures.value.length },
  { key: 'messages' as const, label: 'Messages & wake-ups', icon: BellRing, count: messages.value.length + wakeUpsToMake.value },
])

const notice = ref('')
const error = ref('')
const savingId = ref<string | null>(null)
async function run(key: string, change: () => Promise<unknown>, done: string) {
  savingId.value = key
  error.value = await saveAndReload(change)
  savingId.value = null
  notice.value = error.value ? '' : done
}

function shortDate(value: string) {
  return formatHotelDate(value, { day: 'numeric', month: 'short' })
}
function arrivalTime(reservation: Reservation) {
  return (reservation.expectedArrivalTime || reservation.arrivalTime || '').slice(0, 5)
}
function roomText(reservation: Reservation) {
  return reservation.room === 'Unassigned' ? '' : reservation.room
}
function folioBalance(reservation: Reservation) {
  return Math.round(((reservation.serverFolios?.A?.balance || 0) + (reservation.serverFolios?.B?.balance || 0)) * 100) / 100
}
function unread(reservation: Reservation) {
  return (reservation.guestMessages || []).filter((message) => !message.deliveredAt).length
}
const standardCheckout = computed(() => (property.value?.check_out_time || '12:00').slice(0, 5))

// Pre-registration: block a room and get the registration card ready the day before, so check-in only needs a signature.
const { printDocument, printError, printGuestDocument } = usePrintDocument()
function printCard(reservation: Reservation) {
  const info = property.value
  if (!info) return void (printError.value = 'Hotel settings are still loading. Try again in a moment.')
  void printGuestDocument(() => buildRegistrationCard(reservation, info))
}
function blockRoom(reservation: Reservation) {
  const id = reservation.apiId
  if (!id) return
  void run(`room-${reservation.id}`, async () => {
    await api.autoAssignRoom(id)
    await api.updateReservation(id, { pre_arrival_room_blocked: true })
  }, `A room is blocked for ${reservation.guest}.`)
}
function markPrepared(reservation: Reservation, prepared: boolean) {
  const id = reservation.apiId
  if (!id) return
  void run(`card-${reservation.id}`, () => api.updateReservation(id, { pre_arrival_registration_prepared: prepared }), prepared ? `${reservation.guest}’s registration card is ready.` : `${reservation.guest}’s registration card is marked not ready.`)
}

function setWakeUp(callId: number | undefined, status: 'Completed' | 'Cancelled', guest: string) {
  if (!callId) return
  void run(`call-${callId}`, () => api.updateWakeUpCall(callId, status), status === 'Completed' ? `Wake-up call for ${guest} done.` : `Wake-up call for ${guest} cancelled.`)
}
function deliver(messageId: number, guest: string) {
  void run(`message-${messageId}`, () => api.deliverGuestMessage(messageId), `Message handed to ${guest}.`)
}
</script>

<template>
  <section class="mt-[20px] rounded-sm border border-(--line) bg-white" aria-label="Front desk board">
    <nav class="flex gap-[2px] overflow-x-auto border-b border-(--line) px-[8px]" aria-label="Desk lists">
      <button v-for="item in tabs" :key="item.key" type="button" class="-mb-px inline-flex items-center gap-[7px] border-b-2 px-[12px] py-[11px] text-sm font-semibold whitespace-nowrap" :class="tab === item.key ? 'border-(--plum) text-(--plum)' : 'border-transparent text-(--muted) hover:text-(--ink)'" :aria-current="tab === item.key ? 'page' : undefined" @click="tab = item.key; notice = ''; error = ''">
        <component :is="item.icon" :size="15" aria-hidden="true" />{{ item.label }}<span class="rounded-[999px] px-[7px] text-xs tabular-nums" :class="item.count ? 'bg-(--plum-soft) text-(--plum)' : 'bg-(--canvas) text-(--muted)'">{{ item.count }}</span>
      </button>
    </nav>

    <p v-if="notice" role="status" class="m-[12px_14px_0] flex items-center gap-[8px] rounded-sm bg-[#e6f3ec] px-[12px] py-[8px] text-sm text-[#17603f]"><Check :size="15" aria-hidden="true" />{{ notice }}</p>
    <p v-if="error || printError" role="alert" class="m-[12px_14px_0] rounded-sm bg-[#fbe7ea] px-[12px] py-[8px] text-sm text-[#8f1d31]">{{ error || printError }}</p>

    <div class="overflow-x-auto p-[4px_0_6px] [&_table]:w-full [&_table]:border-collapse [&_table]:text-left [&_table]:text-sm [&_th]:px-[14px] [&_th]:py-[8px] [&_th]:text-xs [&_th]:font-semibold [&_th]:tracking-[0.02em] [&_th]:text-(--muted) [&_th]:uppercase [&_td]:border-t [&_td]:border-(--line) [&_td]:px-[14px] [&_td]:py-[10px] [&_td]:align-middle">
      <!-- Arrivals: due today, and late arrivals still expected. -->
      <template v-if="tab === 'arrivals'">
        <div class="flex flex-wrap items-center justify-between gap-[8px] px-[14px] pt-[10px]">
          <p class="text-sm text-(--muted)">Guests due to check in on {{ shortDate(today) }}, earliest first.</p>
          <button type="button" class="inline-flex items-center gap-[6px] rounded-sm border border-(--line) px-[12px] py-[7px] text-sm font-semibold text-(--plum) hover:border-(--plum) hover:bg-(--plum-soft)" aria-haspopup="dialog" @click="emit('walkIn')"><Plus :size="15" aria-hidden="true" /> Walk-in</button>
        </div>
        <table v-if="arrivals.length" class="min-w-[760px]">
          <thead><tr><th>Guest</th><th>Expected</th><th>Room</th><th>Stay</th><th>Ready</th><th class="text-right"><span class="sr-only">Action</span></th></tr></thead>
          <tbody>
            <tr v-for="reservation in arrivals" :key="reservation.id">
              <td><p class="font-semibold">{{ reservation.guest }}<span v-if="reservation.isVip" class="ml-[6px] rounded-xs bg-[#f3e8ff] px-[5px] text-xs font-semibold text-[#6a3d9a]">VIP</span></p><p class="text-xs text-(--muted)">{{ reservation.id }}<template v-if="reservation.groupReference"> · Group {{ reservation.groupReference }}</template></p></td>
              <td class="tabular-nums"><span v-if="isLateArrival(reservation, today)" class="rounded-xs bg-[#fbe7ea] px-[6px] py-[1px] text-xs font-semibold text-[#b4233c]">Late · due {{ shortDate(reservation.checkIn) }}</span><template v-else>{{ arrivalTime(reservation) }}</template></td>
              <td><b v-if="roomText(reservation)" class="tabular-nums">{{ roomText(reservation) }}</b><span v-else class="font-semibold text-[#a8650a]">Not assigned</span><span class="block text-xs text-(--muted)">{{ reservation.roomType }}</span></td>
              <td class="whitespace-nowrap tabular-nums">{{ shortDate(reservation.checkIn) }} → {{ shortDate(reservation.checkOut) }}</td>
              <td><span v-if="reservation.preArrival?.registrationPrepared" class="text-sm text-[#1f7a55]">Card ready</span><span v-else class="text-sm text-(--muted)">—</span><span v-if="reservation.status === 'Pending'" class="block text-xs font-semibold text-[#a8650a]">Deposit pending</span></td>
              <td class="text-right"><button type="button" class="inline-flex min-h-[34px] items-center gap-[6px] rounded-sm bg-(--plum) px-[12px] text-sm font-semibold whitespace-nowrap text-white hover:bg-[#4a0a66]" @click="emit('open', reservation)"><LogIn :size="14" aria-hidden="true" /> Check in</button></td>
            </tr>
          </tbody>
        </table>
        <p v-else class="px-[14px] py-[24px] text-center text-sm text-(--muted)">No more arrivals today.</p>
      </template>

      <!-- Pre-registration: tomorrow's arrivals, prepared tonight. -->
      <template v-else-if="tab === 'pre-registration'">
        <p class="px-[14px] pt-[10px] text-sm text-(--muted)">Arrivals on {{ formatHotelDate(tomorrow, { weekday: 'long', day: 'numeric', month: 'short' }) }}. Block a room and print each registration card so the guest only signs on arrival.</p>
        <table v-if="preRegistration.length" class="min-w-[760px]">
          <thead><tr><th>Guest</th><th>Expected</th><th>Room</th><th>Registration card</th><th class="text-right">Status</th></tr></thead>
          <tbody>
            <tr v-for="reservation in preRegistration" :key="reservation.id">
              <td><p class="font-semibold">{{ reservation.guest }}</p><p class="text-xs text-(--muted)">{{ reservation.id }} · {{ reservation.roomType }}<template v-if="reservation.specialRequests"> · {{ reservation.specialRequests }}</template></p></td>
              <td class="tabular-nums">{{ arrivalTime(reservation) }}</td>
              <td>
                <b v-if="roomText(reservation)" class="tabular-nums">{{ roomText(reservation) }}</b>
                <button v-else type="button" class="inline-flex min-h-[32px] items-center gap-[6px] rounded-sm border border-(--line) px-[10px] text-sm font-semibold text-(--plum) hover:border-(--plum) disabled:opacity-60" :disabled="savingId === `room-${reservation.id}`" @click="blockRoom(reservation)"><LoaderCircle v-if="savingId === `room-${reservation.id}`" :size="13" class="animate-spin" /><DoorOpen v-else :size="14" aria-hidden="true" /> Block a room</button>
              </td>
              <td>
                <div class="flex flex-wrap items-center gap-[10px]">
                  <button type="button" class="inline-flex min-h-[32px] items-center gap-[6px] rounded-sm border border-(--line) px-[10px] text-sm font-medium text-(--plum) hover:border-(--plum)" @click="printCard(reservation)"><Printer :size="14" aria-hidden="true" /> Print</button>
                  <label class="inline-flex items-center gap-[6px] text-sm"><input type="checkbox" class="accent-(--plum)" :checked="reservation.preArrival?.registrationPrepared" :disabled="savingId === `card-${reservation.id}`" @change="markPrepared(reservation, ($event.target as HTMLInputElement).checked)" /> Ready</label>
                </div>
              </td>
              <td class="text-right"><span v-if="isPreRegistered(reservation)" class="inline-flex items-center gap-[4px] text-sm font-semibold text-[#1f7a55]"><Check :size="14" aria-hidden="true" /> Pre-registered</span><span v-else class="text-sm text-[#a8650a]">To prepare</span></td>
            </tr>
          </tbody>
        </table>
        <p v-else class="px-[14px] py-[24px] text-center text-sm text-(--muted)">No arrivals tomorrow.</p>
      </template>

      <!-- In-house guests -->
      <template v-else-if="tab === 'in-house'">
        <table v-if="inHouse.length" class="min-w-[760px]">
          <thead><tr><th>Room</th><th>Guest</th><th>Departs</th><th class="text-right">Balance</th><th>Notes</th><th class="text-right"><span class="sr-only">Action</span></th></tr></thead>
          <tbody>
            <tr v-for="reservation in inHouse" :key="reservation.id">
              <td><b class="text-base tabular-nums">{{ reservation.room }}</b><span class="block text-xs text-(--muted)">{{ reservation.roomType }}</span></td>
              <td><p class="font-semibold">{{ reservation.guest }}</p><p class="text-xs text-(--muted)">{{ reservation.billingPerson }}</p></td>
              <td class="whitespace-nowrap tabular-nums">{{ shortDate(reservation.checkOut) }}<span v-if="reservation.checkOut <= today" class="ml-[6px] rounded-xs bg-[#fbe7ea] px-[5px] text-xs font-semibold text-[#b4233c]">{{ reservation.checkOut < today ? 'Overdue' : 'Today' }}</span><span v-if="reservation.lateCheckoutTime" class="block text-xs text-(--muted)">Late check-out {{ reservation.lateCheckoutTime }}</span></td>
              <td class="text-right font-semibold tabular-nums" :class="folioBalance(reservation) > 0.005 ? 'text-[#8f1d31]' : 'text-[#1f7a55]'">{{ folioBalance(reservation) > 0.005 ? peso(folioBalance(reservation)) : 'Settled' }}</td>
              <td class="text-sm"><span v-if="unread(reservation)" class="inline-flex items-center gap-[4px] font-semibold text-(--plum)"><MessageSquare :size="13" aria-hidden="true" />{{ unread(reservation) }} message{{ unread(reservation) === 1 ? '' : 's' }}</span><span v-else class="text-(--muted)">—</span></td>
              <td class="text-right"><button type="button" class="inline-flex min-h-[34px] items-center rounded-sm border border-(--line) px-[12px] text-sm font-semibold whitespace-nowrap text-(--plum) hover:border-(--plum) hover:bg-(--plum-soft)" @click="emit('open', reservation)">Open stay</button></td>
            </tr>
          </tbody>
        </table>
        <p v-else class="px-[14px] py-[24px] text-center text-sm text-(--muted)">No guests in house.</p>
      </template>

      <!-- Departures: due out today or overdue. -->
      <template v-else-if="tab === 'departures'">
        <p class="px-[14px] pt-[10px] text-sm text-(--muted)">Standard check-out is {{ standardCheckout }}. Agreed late check-outs are listed last.</p>
        <table v-if="departures.length" class="min-w-[760px]">
          <thead><tr><th>Room</th><th>Guest</th><th>Leaves</th><th class="text-right">Balance</th><th class="text-right"><span class="sr-only">Action</span></th></tr></thead>
          <tbody>
            <tr v-for="reservation in departures" :key="reservation.id">
              <td><b class="text-base tabular-nums">{{ reservation.room }}</b></td>
              <td><p class="font-semibold">{{ reservation.guest }}</p><p class="text-xs text-(--muted)">{{ reservation.billingPerson }}</p></td>
              <td class="tabular-nums"><span v-if="reservation.checkOut < today" class="inline-flex items-center gap-[4px] font-semibold text-[#b4233c]"><CircleAlert :size="13" aria-hidden="true" /> Overdue since {{ shortDate(reservation.checkOut) }}</span><span v-else-if="reservation.lateCheckoutTime" class="font-semibold text-(--plum)">Late check-out {{ reservation.lateCheckoutTime }}</span><template v-else>{{ standardCheckout }}</template></td>
              <td class="text-right font-semibold tabular-nums" :class="folioBalance(reservation) > 0.005 ? 'text-[#8f1d31]' : 'text-[#1f7a55]'">{{ folioBalance(reservation) > 0.005 ? `${peso(folioBalance(reservation))} due` : 'Settled' }}</td>
              <td class="text-right"><button type="button" class="inline-flex min-h-[34px] items-center gap-[6px] rounded-sm bg-(--plum) px-[12px] text-sm font-semibold whitespace-nowrap text-white hover:bg-[#4a0a66]" @click="emit('checkout', reservation)"><LogOut :size="14" aria-hidden="true" /> Check out</button></td>
            </tr>
          </tbody>
        </table>
        <p v-else class="px-[14px] py-[24px] text-center text-sm text-(--muted)">No departures left today.</p>
      </template>

      <!-- Messages waiting for guests, and today's wake-up calls. -->
      <template v-else>
        <div class="grid gap-[16px] p-[10px_14px] lg:grid-cols-2">
          <section aria-labelledby="desk-messages-title">
            <h3 id="desk-messages-title" class="text-sm font-semibold">Messages to hand over</h3>
            <ul v-if="messages.length" class="mt-[6px] divide-y divide-(--line)">
              <li v-for="entry in messages" :key="entry.message.id" class="flex items-start justify-between gap-[12px] py-[9px] text-sm">
                <div class="min-w-0"><p><b>Room {{ entry.reservation.room }}</b> · {{ entry.reservation.guest }}</p><p class="mt-[2px]">{{ entry.message.message }}</p><p class="mt-[2px] text-xs text-(--muted)">From {{ entry.message.from }}<template v-if="entry.message.contact"> ({{ entry.message.contact }})</template> · {{ formatHotelTime(entry.message.takenAt, { hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }) }}<template v-if="entry.message.takenBy"> · taken by {{ entry.message.takenBy }}</template></p></div>
                <button type="button" class="shrink-0 rounded-sm border border-(--line) px-[10px] py-[5px] text-sm font-semibold text-(--plum) hover:border-(--plum) disabled:opacity-60" :disabled="savingId === `message-${entry.message.id}`" @click="deliver(entry.message.id, entry.reservation.guest)">Delivered</button>
              </li>
            </ul>
            <p v-else class="mt-[6px] text-sm text-(--muted)">No messages waiting. Take one from a guest’s stay panel.</p>
          </section>
          <section aria-labelledby="desk-wakeups-title">
            <h3 id="desk-wakeups-title" class="text-sm font-semibold">Wake-up calls today</h3>
            <ul v-if="wakeUps.length" class="mt-[6px] divide-y divide-(--line)">
              <li v-for="call in wakeUps" :key="call.id ?? `${call.reservation.id}-${call.time}`" class="flex items-center justify-between gap-[12px] py-[9px] text-sm" :class="call.status !== 'Scheduled' ? 'text-(--muted)' : ''">
                <p><b class="tabular-nums">{{ call.time }}</b> · Room {{ call.reservation.room }} · {{ call.reservation.guest }}<template v-if="call.note"> · {{ call.note }}</template></p>
                <div v-if="call.status === 'Scheduled'" class="flex shrink-0 gap-[6px]">
                  <button type="button" class="rounded-sm bg-(--plum) px-[10px] py-[5px] text-sm font-semibold text-white hover:bg-[#4a0a66] disabled:opacity-60" :disabled="savingId === `call-${call.id}`" @click="setWakeUp(call.id, 'Completed', call.reservation.guest)">Done</button>
                  <button type="button" class="rounded-sm px-[8px] py-[5px] text-sm text-(--muted) hover:bg-(--canvas) disabled:opacity-60" :disabled="savingId === `call-${call.id}`" @click="setWakeUp(call.id, 'Cancelled', call.reservation.guest)">Cancel</button>
                </div>
                <span v-else class="shrink-0 text-xs font-semibold">{{ call.status }}</span>
              </li>
            </ul>
            <p v-else class="mt-[6px] text-sm text-(--muted)">No wake-up calls today. Book one from a guest’s stay panel.</p>
          </section>
        </div>
      </template>
    </div>
    <GuestDocumentPrint :document="printDocument" />
  </section>
</template>
