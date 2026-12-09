<script setup lang="ts">
import { peso } from '@/utils/money'
import { formatHotelDate, formatHotelTime, hotelDateKey, hotelTimeKey } from '@/utils/time'
import { computed, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import {
  Building2,
  CalendarDays,
  ChartNoAxesCombined,
  Check,
  ChevronDown,
  ChevronLeft,
  ChevronRight,
  CircleAlert,
  Printer,
  List,
  Plus,
  Search,
  UserRoundPlus,
  X,
} from '@lucide/vue'
import { dateKey, reservations, VAT_RATE, type Reservation, type ReservationStatus } from '@/features/front-office/stores/reservations'
import { CANCELLATION_DEADLINE_HOURS, hasWindowB, isGuaranteed, stayNights, windowSummaries } from '@/features/front-office/stores/folio'
import { businessDate, nextDate } from '@/features/front-office/stores/nightAudit'
import { assignmentRule, type AssignmentChoice } from '@/features/front-office/roomAssignment'
import { api } from '@/api/frontOffice'
import ReservationTraces from '@/features/messages/components/ReservationTraces.vue'
import GuestDocumentPrint from '@/features/front-office/documents/GuestDocumentPrint.vue'
import { buildConfirmationLetter, buildCreditNote, buildReservationCard, buildVoucher } from '@/features/front-office/documents/guestDocuments'
import { GUEST_TYPES, TRANSPORT_MODES } from '@/api/types'
import GuaranteeField from '@/features/front-office/components/GuaranteeField.vue'
import FolioDesk from '@/features/front-office/components/FolioDesk.vue'
import { usePrintDocument } from '@/features/front-office/documents/usePrintDocument'
import { property } from '@/features/front-office/stores/frontOfficeData'
import { apiErrorMessage } from '@/api/http'
import { companies, loadFrontOffice, rateForRoomType, roomIdFor, roomTypeIdFor } from '@/features/front-office/stores/frontOfficeData'
import { housekeepingRooms as propertyRooms } from '@/features/housekeeping/stores/housekeeping'
import { can } from '@/features/auth/session'

type GuestDraft = { assignment: AssignmentChoice; preferredBuilding: string; preferredFloor: number | null; firstName: string; lastName: string; room: string; roomType: string; checkIn: string; arrivalTime: string; checkOut: string; rate: number }

function dayDifference(start: string, end: string) {
  return Math.max(1, Math.round((new Date(`${end}T00:00:00`).getTime() - new Date(`${start}T00:00:00`).getTime()) / 86400000))
}
function currentTime() {
  return hotelTimeKey()
}

const today = businessDate.value

const route = useRoute()
const viewMode = ref<'table' | 'chart'>(route.path === '/calendar' ? 'chart' : 'table')
watch(() => route.path, (path) => { viewMode.value = path === '/calendar' ? 'chart' : 'table' })
const dateMode = ref<'all' | 'today' | 'specific' | 'range'>('all')
const dateFocus = ref<'Stay dates' | 'Arrivals' | 'Departures'>('Stay dates')
const specificDate = ref(today)
const rangeStart = ref(today)
const rangeEnd = ref(today)
const search = ref('')
const statusFilter = ref('All statuses')
const floorFilter = ref('All floors')
const purposeFilter = ref('All purposes')
const billingFilter = ref('All billing')
const showMoreFilters = ref(false)
const month = ref(new Date(`${hotelDateKey().slice(0, 7)}-01T12:00:00`))
const chartPeriod = ref<'Day' | 'Week' | 'Month'>('Month')
const chartDate = ref(today)
watch(chartDate, (value) => {
  if (value) month.value = new Date(`${value.slice(0, 7)}-01T12:00:00`)
})
const monthInput = computed({
  get: () => `${month.value.getFullYear()}-${String(month.value.getMonth() + 1).padStart(2, '0')}`,
  set: (value: string) => { if (value) { month.value = new Date(`${value}-01T00:00:00`); chartDate.value = `${value}-01` } },
})
const showCreate = ref(false)
const detailDraft = ref<Reservation | null>(null)
const detailTab = ref<'Reservation' | 'Billing' | 'Guest' | 'History'>('Reservation')
const detailError = ref('')
const cancellationNotice = ref('')
const folioNotice = ref('')
// Booking drawer: one colour per status, shared by the status pill and the stay strip in the header.
const DETAIL_STATUS: Partial<Record<ReservationStatus, { label: string; pill: string; bar: string }>> = {
  Pending: { label: 'Tentative', pill: 'border border-dashed border-[#35004b] text-[#35004b]', bar: '#9a7fae' },
  Confirmed: { label: 'Confirmed', pill: 'bg-[#f1e9f5] text-[#35004b]', bar: '#35004b' },
  Waitlisted: { label: 'Waitlisted', pill: 'bg-[#fbf0de] text-[#8a5300]', bar: '#c08a2e' },
  Clash: { label: 'Room clash', pill: 'bg-[#fbe7ea] text-[#b4233c]', bar: '#b4233c' },
  'In house': { label: 'In house', pill: 'bg-[#e8eef7] text-[#36588a]', bar: '#36588a' },
  'Checked out': { label: 'Checked out', pill: 'bg-[#efedf1] text-[#5d5566]', bar: '#a39bab' },
  Cancelled: { label: 'Cancelled', pill: 'bg-[#f6dde2] text-[#7a1426]', bar: '#c9a3ad' },
  'No show': { label: 'No show', pill: 'bg-[#f6dde2] text-[#7a1426]', bar: '#c9a3ad' },
}
const detailStatus = computed(() => (detailDraft.value && DETAIL_STATUS[storedDetail.value?.status ?? detailDraft.value.status]) || { label: detailDraft.value?.status || '', pill: 'bg-[#efedf1] text-[#5d5566]', bar: '#a39bab' })
// One segment per night, like the strip on the chart; long stays become one bar.
const detailNightSegments = computed(() => detailNights.value > 0 && detailNights.value <= 14 ? detailNights.value : 1)
function stripDay(value: string) {
  return { weekday: formatHotelDate(value, { weekday: 'short' }), day: formatHotelDate(value, { day: 'numeric', month: 'short' }) }
}
// The folio's real balance, per payer, from the saved stay (the estimate on the Reservation tab is only the rate maths).
const detailFolio = computed(() => {
  const stay = storedDetail.value
  if (!stay?.apiId) return null
  const sums = windowSummaries(stay)
  const windows = hasWindowB(stay) ? (['A', 'B'] as const) : (['A'] as const)
  const owing = windows.filter((window) => sums[window].balance > 0.005).map((window) => ({ window, payer: sums[window].payer, balance: sums[window].balance }))
  return { balance: owing.reduce((total, item) => total + item.balance, 0), owing }
})
const detailField = 'mt-1.5 block h-10 w-full rounded-sm border border-[#ddd5e4] bg-white px-2.5 text-sm font-normal text-[#22182a] tabular-nums focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none'
const detailLabel = 'block text-[13px] font-medium text-[#675e70]'
function showFolioNotice(message: string) {
  folioNotice.value = message
  window.setTimeout(() => { folioNotice.value = '' }, 4500)
}
const bookingKind = ref<'Reservation' | 'Walk-in' | 'Group booking'>('Reservation')
const bookingPaymentMode = ref<'Pay later' | 'Deposit' | 'Full payment'>('Pay later')
const bookingPaymentMethod = ref('Cash')
const bookingDepositAmount = ref('')
const companyPayer = ref(false)
const payerName = ref('')
const bookingVip = ref(false)
const vipHousekeepingNotes = ref('')
const vipComplimentaryItems = ref<string[]>([])
const vipOrderNotes = ref('')
const purpose = ref<'Leisure' | 'Business' | 'Group'>('Leisure')
const bookingSpecialRequests = ref('')
const { printDocument, printError, printGuestDocument } = usePrintDocument()
// Documents print what is saved, not unsaved edits in the open drawer.
const storedDetail = computed(() => reservations.value.find((reservation) => reservation.id === detailDraft.value?.id) || null)
function printFor(reservation: Reservation, kind: 'confirmation' | 'voucher' | 'card') {
  const info = property.value
  if (!info) { printError.value = 'Hotel settings are still loading. Try again in a moment.'; return }
  void printGuestDocument(() => (kind === 'confirmation' ? buildConfirmationLetter(reservation, info) : kind === 'voucher' ? buildVoucher(reservation, info) : buildReservationCard(reservation, info)))
}
const PAYMENT_GUARANTEES = ['Not required', 'Deposit received', 'Card pre-authorized', 'Company account'] as const
const cardInput = 'mt-1.5 block h-10 w-full border border-[#e6e0eb] rounded-sm bg-white px-2.5 text-sm font-normal text-[#22182a] focus:border-cthm-plum focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none'
const formError = ref('')
const guestDrafts = ref<GuestDraft[]>([])

const roomNumbers = computed(() => propertyRooms.value.map((room) => room.number))
const roomTypes = computed(() => [...new Set(propertyRooms.value.map((room) => room.type))].sort())
const floorOptions = ['All floors', 'Floor 1', 'Floor 2', 'Floor 3', 'Floor 4']
const dateWindow = computed(() => {
  if (dateMode.value === 'today') return { from: today, to: today }
  if (dateMode.value === 'specific') return { from: specificDate.value || today, to: specificDate.value || today }
  if (dateMode.value === 'range') {
    const start = rangeStart.value || today
    const end = rangeEnd.value || start
    return start <= end ? { from: start, to: end } : { from: end, to: start }
  }
  return null
})

const filteredReservations = computed(() => {
  const query = search.value.trim().toLowerCase()
  return reservations.value.filter((reservation) => {
    const matchesQuery = !query || [reservation.id, reservation.billingPerson, reservation.guest, reservation.room, reservationRoomType(reservation)].some((value) => value.toLowerCase().includes(query))
    const matchesStatus = statusFilter.value === 'All statuses' || reservation.status === statusFilter.value
    const matchesFloor = floorFilter.value === 'All floors' || reservation.room.startsWith(floorFilter.value.replace('Floor ', ''))
    const matchesPurpose = purposeFilter.value === 'All purposes' || reservation.purpose === purposeFilter.value
    const matchesBilling = billingFilter.value === 'All billing' || reservation.billingType === billingFilter.value
    const range = dateWindow.value
    const matchesDate = !range || (dateFocus.value === 'Arrivals'
      ? reservation.checkIn >= range.from && reservation.checkIn <= range.to
      : dateFocus.value === 'Departures'
        ? reservation.checkOut >= range.from && reservation.checkOut <= range.to
        : reservation.checkIn <= range.to && reservation.checkOut > range.from)
    return matchesQuery && matchesStatus && matchesFloor && matchesPurpose && matchesBilling && matchesDate
  }).sort((a, b) => a.checkIn.localeCompare(b.checkIn))
})
const arrivalsToday = computed(() => reservations.value.filter((reservation) => reservation.checkIn === today && !['Cancelled', 'No show'].includes(reservation.status)))
const departuresToday = computed(() => reservations.value.filter((reservation) => reservation.checkOut === today && !['Cancelled', 'No show', 'Checked out'].includes(reservation.status)))
const inHouseToday = computed(() => reservations.value.filter((reservation) => reservation.status === 'In house' && reservation.checkIn <= today && reservation.checkOut > today))

const daysInMonth = computed(() => new Date(month.value.getFullYear(), month.value.getMonth() + 1, 0).getDate())
const monthLabel = computed(() => formatHotelDate(`${month.value.getFullYear()}-${String(month.value.getMonth() + 1).padStart(2, '0')}-01`, { month: 'long', year: 'numeric' }))
const monthDays = computed(() => Array.from({ length: daysInMonth.value }, (_, index) => {
  const date = new Date(month.value.getFullYear(), month.value.getMonth(), index + 1)
  return { number: index + 1, weekday: formatHotelDate(dateKey(date), { weekday: 'short' }).slice(0, 1), key: dateKey(date) }
}))
const chartDays = computed(() => {
  if (chartPeriod.value === 'Month') return monthDays.value
  const anchor = new Date(`${chartDate.value}T12:00:00`)
  if (chartPeriod.value === 'Week') {
    const mondayOffset = (anchor.getDay() + 6) % 7
    anchor.setDate(anchor.getDate() - mondayOffset)
  }
  const count = chartPeriod.value === 'Week' ? 7 : 1
  return Array.from({ length: count }, (_, index) => {
    const date = new Date(anchor)
    date.setDate(anchor.getDate() + index)
    const key = dateKey(date)
    return { number: date.getDate(), weekday: formatHotelDate(key, { weekday: 'short' }).slice(0, 1), key }
  })
})
const chartRangeLabel = computed(() => {
  if (chartPeriod.value === 'Month') return monthLabel.value
  const first = chartDays.value[0]?.key
  const last = chartDays.value[chartDays.value.length - 1]?.key
  return first && last && first !== last
    ? `${formatHotelDate(first, { day: 'numeric', month: 'short' })} – ${formatHotelDate(last, { day: 'numeric', month: 'short', year: 'numeric' })}`
    : first ? formatHotelDate(first, { day: 'numeric', month: 'long', year: 'numeric' }) : ''
})
const chartStart = computed(() => chartDays.value[0]?.key || today)
const chartEnd = computed(() => chartDays.value.length ? nextDate(chartDays.value[chartDays.value.length - 1]!.key) : nextDate(today))
const chartRooms = computed(() => floorFilter.value === 'All floors'
  ? roomNumbers.value
  : roomNumbers.value.filter((room) => room.startsWith(floorFilter.value.replace('Floor ', ''))))
// The reservations chart groups room-number columns by room type.
const chartRoomGroups = computed(() => {
  const groups = new Map<string, typeof propertyRooms.value>()
  for (const room of propertyRooms.value.filter((item) => chartRooms.value.includes(item.number))) {
    groups.set(room.type, [...(groups.get(room.type) || []), room])
  }
  return [...groups.entries()].sort(([a], [b]) => a.localeCompare(b)).map(([type, rooms]) => ({ type, rooms: rooms.sort((a, b) => a.number.localeCompare(b.number)) }))
})
const chartRoomColumns = computed(() => chartRoomGroups.value.flatMap((group) => group.rooms))
function periodMove(offset: number) {
  if (chartPeriod.value === 'Month') {
    month.value = new Date(month.value.getFullYear(), month.value.getMonth() + offset, 1)
    chartDate.value = dateKey(month.value)
    return
  }
  const date = new Date(`${chartDate.value}T12:00:00`)
  date.setDate(date.getDate() + offset * (chartPeriod.value === 'Week' ? 7 : 1))
  chartDate.value = dateKey(date)
  month.value = new Date(date.getFullYear(), date.getMonth(), 1)
}
function setChartToday() {
  chartDate.value = today
  month.value = new Date(`${today.slice(0, 7)}-01T12:00:00`)
}
function setChartPeriod(period: 'Day' | 'Week' | 'Month') {
  chartPeriod.value = period
  if (period === 'Month') month.value = new Date(`${chartDate.value.slice(0, 7)}-01T12:00:00`)
}
const filtersActive = computed(() => Boolean(search.value) || statusFilter.value !== 'All statuses' || floorFilter.value !== 'All floors' || purposeFilter.value !== 'All purposes' || billingFilter.value !== 'All billing' || dateMode.value !== 'all')
function clearFilters() {
  search.value = ''; statusFilter.value = 'All statuses'; floorFilter.value = 'All floors'; purposeFilter.value = 'All purposes'; billingFilter.value = 'All billing'; dateMode.value = 'all'; dateFocus.value = 'Stay dates'
}
// Open the board with today in view, a few days in from the left.
const chartAssignedCount = computed(() => reservations.value.filter((reservation) => reservation.room !== 'Unassigned' && !['Cancelled', 'No show', 'Waitlisted', 'Refused'].includes(reservation.status) && reservation.checkIn < chartEnd.value && reservation.checkOut > chartStart.value).length)
function chartReservationAt(roomNumber: string, day: string) {
  return reservations.value.find((reservation) => reservation.room === roomNumber && !['Cancelled', 'No show', 'Waitlisted', 'Refused'].includes(reservation.status) && reservation.checkIn <= day && reservation.checkOut > day)
}
function chartReservationContinues(roomNumber: string, day: string) {
  const dayIndex = chartDays.value.findIndex((item) => item.key === day)
  if (dayIndex <= 0) return false
  const reservation = chartReservationAt(roomNumber, day)
  return Boolean(reservation && chartReservationAt(roomNumber, chartDays.value[dayIndex - 1]!.key)?.id === reservation.id)
}
function chartReservationSpan(roomNumber: string, day: string) {
  const reservation = chartReservationAt(roomNumber, day)
  if (!reservation) return 1
  return chartDays.value.filter((item) => item.key >= day && item.key < reservation.checkOut && chartReservationAt(roomNumber, item.key)?.id === reservation.id).length || 1
}
function chartReservationBlock(room: (typeof propertyRooms.value)[number], reservation: Reservation) {
  return room.blocks?.find((block) => block.startsOn < reservation.checkOut && block.endsOn > reservation.checkIn)
}
function chartBlockAt(room: (typeof propertyRooms.value)[number], day: string) {
  return room.blocks?.find((block) => block.startsOn <= day && block.endsOn > day)
}
function chartCell(room: (typeof propertyRooms.value)[number], day: string) {
  const reservation = chartReservationAt(room.number, day)
  const block = chartBlockAt(room, day)
  if (reservation && block) return { code: '!', label: `Conflict: ${reservation.guest} · ${block.kind} · ${block.reason}`, reservation, block }
  if (reservation) {
    const code = reservation.status === 'Pending' ? 'T' : reservation.status === 'In house' ? 'IH' : reservation.status === 'Clash' ? '!' : 'C'
    return { code, label: `${code} · ${reservation.guest} · ${reservation.status}`, reservation }
  }
  if (block) return { code: block.kind === 'House use' ? 'HU' : block.kind === 'Out of order' ? 'OO' : 'OOS', label: `${block.kind} · ${block.reason}`, block }
  if (room.statusCode === 'OOO') return { code: 'OO', label: 'Out of order' }
  if (room.statusCode === 'OOS') return { code: 'OOS', label: 'Out of service' }
  return { code: 'A', label: 'Available' }
}
function availableRoomCountAt(day: string) {
  const physicalOpen = chartRoomColumns.value.filter((room) => chartCell(room, day).code === 'A').length
  const unassignedHolds = reservations.value.filter((reservation) => reservation.room === 'Unassigned' && !['Cancelled', 'No show', 'Waitlisted', 'Refused', 'Checked out'].includes(reservation.status) && reservation.checkIn <= day && reservation.checkOut > day).length
  return Math.max(0, physicalOpen - unassignedHolds)
}
function openChartReservation(roomNumber: string, day: string) {
  const reservation = chartReservationAt(roomNumber, day)
  if (reservation) openReservation(reservation)
}
function releaseChartBlockAt(room: (typeof propertyRooms.value)[number], day: string) {
  const block = chartBlockAt(room, day)
  if (block) void releaseChartBlock(block.id)
}
const chartQueueReservations = computed(() => reservations.value.filter((reservation) =>
  ['Pending', 'Confirmed'].includes(reservation.status)
  && reservation.checkIn < chartEnd.value && reservation.checkOut > chartStart.value
  && (reservation.status === 'Pending' || reservation.room === 'Unassigned'))
  .sort((a, b) => a.checkIn.localeCompare(b.checkIn)))
const chartWaitlist = computed(() => reservations.value.filter((reservation) => reservation.status === 'Waitlisted' && reservation.checkIn < chartEnd.value && reservation.checkOut > chartStart.value).sort((a, b) => a.checkIn.localeCompare(b.checkIn)))
const chartGroups = computed(() => {
  const groups = new Map<string, Reservation[]>()
  reservations.value.filter((reservation) => reservation.purpose === 'Group' && reservation.checkIn < chartEnd.value && reservation.checkOut > chartStart.value && !['Cancelled', 'No show', 'Refused'].includes(reservation.status)).forEach((reservation) => {
    const name = reservation.billingPerson || reservation.guest || 'Group booking'
    groups.set(name, [...(groups.get(name) || []), reservation])
  })
  return [...groups.entries()].map(([name, stays]) => ({ name, stays: stays.sort((a, b) => a.checkIn.localeCompare(b.checkIn)), rooms: stays.length, inHouse: stays.filter((stay) => stay.status === 'In house').length }))
})
// --- Tape chart: rooms down, nights across. A stay is one strip from mid-arrival day to mid-departure day,
// so a departure and the next arrival share their turnover day the way they do on a paper chart.
type ChartRoom = (typeof propertyRooms.value)[number]
const CHART_HIDDEN: ReservationStatus[] = ['Cancelled', 'No show', 'Waitlisted', 'Refused']
const chartDayWidth = computed(() => (chartPeriod.value === 'Month' ? '2.75rem' : chartPeriod.value === 'Week' ? '7.5rem' : '18rem'))
// minmax(0, 1fr) above a fixed minimum width: strip text never widens a night column.
const chartGridStyle = computed(() => ({ gridTemplateColumns: `var(--room-col) repeat(${chartDays.value.length}, minmax(0, 1fr))` }))
function daysFromChartStart(key: string) {
  return Math.round((new Date(`${key}T12:00:00`).getTime() - new Date(`${chartStart.value}T12:00:00`).getTime()) / 86400000)
}
/** Grid placement for a strip running from `from` to `to` (in days from the chart start), clipped to the visible nights. */
function stripPlacement(from: number, to: number) {
  const count = chartDays.value.length
  const start = Math.max(from, 0)
  const end = Math.min(to, count)
  if (end <= start) return null
  const firstColumn = Math.floor(start)
  const lastColumn = Math.ceil(end)
  const span = lastColumn - firstColumn
  return {
    style: {
      gridRow: '1',
      gridColumn: `${firstColumn + 2} / ${lastColumn + 2}`,
      marginLeft: `${((start - firstColumn) / span) * 100}%`,
      marginRight: `${((lastColumn - end) / span) * 100}%`,
    },
    clippedBefore: from < 0,
    clippedAfter: to > count,
  }
}
function stripCode(reservation: Reservation) {
  return ({ Pending: 'T', 'In house': 'IH', 'Checked out': 'CO', Clash: '!' } as Partial<Record<ReservationStatus, string>>)[reservation.status] || 'C'
}
const matchingIds = computed(() => new Set(filteredReservations.value.map((reservation) => reservation.id)))
function chartStrips(room: ChartRoom) {
  return reservations.value
    .filter((reservation) => reservation.room === room.number && !CHART_HIDDEN.includes(reservation.status) && reservation.checkIn < chartEnd.value && reservation.checkOut > chartStart.value)
    .map((reservation) => {
      const placement = stripPlacement(daysFromChartStart(reservation.checkIn) + 0.5, daysFromChartStart(reservation.checkOut) + 0.5)
      const block = chartReservationBlock(room, reservation)
      return placement && { reservation, code: block ? '!' : stripCode(reservation), block, dimmed: filtersActive.value && !matchingIds.value.has(reservation.id), ...placement }
    })
    .filter((strip): strip is NonNullable<typeof strip> => Boolean(strip))
}
function chartBlockStrips(room: ChartRoom) {
  return (room.blocks || [])
    .filter((block) => block.startsOn < chartEnd.value && block.endsOn > chartStart.value)
    .map((block) => {
      const placement = stripPlacement(daysFromChartStart(block.startsOn), daysFromChartStart(block.endsOn))
      return placement && { block, code: block.kind === 'House use' ? 'HU' : block.kind === 'Out of order' ? 'OO' : 'OOS', ...placement }
    })
    .filter((strip): strip is NonNullable<typeof strip> => Boolean(strip))
}
/** Rooms of this type still free on this night, after holding back bookings of the type that have no room yet. */
function openRoomsOfType(type: string, day: string) {
  const free = (chartRoomGroups.value.find((group) => group.type === type)?.rooms || []).filter((room) => chartCell(room, day).code === 'A').length
  const held = reservations.value.filter((reservation) => reservation.room === 'Unassigned' && reservation.roomType === type && ![...CHART_HIDDEN, 'Checked out'].includes(reservation.status) && reservation.checkIn <= day && reservation.checkOut > day).length
  return Math.max(0, free - held)
}
const chartConflicts = computed(() => chartRoomColumns.value.flatMap((room) => chartStrips(room).filter((strip) => strip.block).map((strip) => ({ room, reservation: strip.reservation, block: strip.block! }))))
function isWeekend(key: string) {
  const day = new Date(`${key}T12:00:00`).getDay()
  return day === 0 || day === 6
}
function blockFromCell(room: ChartRoom, day: string) {
  openBlockModal()
  blockDraft.value.roomId = room.id || ''
  blockDraft.value.startsOn = day
  blockDraft.value.endsOn = day
}
function confirmRelease(block: { id: number; kind: string; reason: string }, roomNumber: string) {
  if (window.confirm(`Release the ${block.kind.toLowerCase()} block on room ${roomNumber}? (${block.reason})`)) void releaseChartBlock(block.id)
}
function stayRange(reservation: Reservation) {
  return `${formatHotelDate(reservation.checkIn, { day: 'numeric', month: 'short' })} to ${formatHotelDate(reservation.checkOut, { day: 'numeric', month: 'short' })}`
}

const chartActionBusy = ref<string | null>(null)
const chartActionError = ref('')
async function decideChartBooking(reservation: Reservation, decision: 'Accept' | 'Waitlist' | 'Refuse') {
  if (!reservation.apiId) return
  chartActionError.value = ''
  chartActionBusy.value = reservation.id
  try {
    await api.decideReservationForChart(reservation.apiId, decision)
    await loadFrontOffice()
  } catch (error) {
    chartActionError.value = apiErrorMessage(error, 'The booking decision could not be saved.')
  } finally {
    chartActionBusy.value = null
  }
}
const showBlockModal = ref(false)
const blockDraft = ref({ roomId: '' as number | '', kind: 'House use' as 'House use' | 'Out of order' | 'Out of service', startsOn: today, endsOn: today, reason: '' })
const blockError = ref('')
const blockSaving = ref(false)
function openBlockModal() {
  blockDraft.value = { roomId: propertyRooms.value[0]?.id || '', kind: 'House use', startsOn: today, endsOn: today, reason: '' }
  blockError.value = ''
  showBlockModal.value = true
}
async function saveChartBlock() {
  const roomId = Number(blockDraft.value.roomId)
  if (!roomId || !blockDraft.value.startsOn || !blockDraft.value.endsOn || blockDraft.value.endsOn < blockDraft.value.startsOn || !blockDraft.value.reason.trim()) {
    blockError.value = 'Choose a room, valid dates, and a reason.'
    return
  }
  blockSaving.value = true
  blockError.value = ''
  chartActionError.value = ''
  try {
    const result = await api.createRoomBlock(roomId, { kind: blockDraft.value.kind, starts_on: blockDraft.value.startsOn, ends_on: nextDate(blockDraft.value.endsOn), reason: blockDraft.value.reason.trim() })
    if (result.affected_reservations.length) chartActionError.value = `Room block saved. Check the affected bookings: ${result.affected_reservations.join(', ')}.`
    await loadFrontOffice()
    showBlockModal.value = false
  } catch (error) {
    blockError.value = apiErrorMessage(error, 'The room could not be blocked for those dates.')
  } finally {
    blockSaving.value = false
  }
}
async function releaseChartBlock(blockId: number) {
  try {
    await api.releaseRoomBlock(blockId)
    chartActionError.value = ''
    await loadFrontOffice()
  } catch (error) {
    chartActionError.value = apiErrorMessage(error, 'The room block could not be released.')
  }
}
const detailNights = computed(() => detailDraft.value ? dayDifference(detailDraft.value.checkIn, detailDraft.value.checkOut) : 0)
const detailSubtotal = computed(() => detailDraft.value
  ? detailNights.value * Number(detailDraft.value.rate || 0) + Number(detailDraft.value.otherCharges || 0) + (detailDraft.value.charges || []).filter((charge) => !['Voided', 'Moved', 'Split'].includes(charge.status || 'Posted')).reduce((sum, charge) => sum + charge.amount, 0)
  : 0)
const detailTax = computed(() => Math.round(detailSubtotal.value * VAT_RATE * 100) / 100)
const detailTotal = computed(() => detailSubtotal.value + detailTax.value)
const detailPaid = computed(() => (detailDraft.value?.payments || []).reduce((sum, payment) => sum + payment.amount, 0))
const detailDue = computed(() => Math.max(0, Math.round((detailTotal.value - detailPaid.value) * 100) / 100))
const bookingTotal = computed(() => guestDrafts.value.reduce((sum, guest) => sum + Math.round(dayDifference(guest.checkIn, guest.checkOut) * (Number(guest.rate) || 0) * (1 + VAT_RATE) * 100) / 100, 0))

function statusClass(status: ReservationStatus) {
  return {
    Pending: 'bg-[#fbf0de] text-[#a8650a]', Waitlisted: 'bg-[#fff4cc] text-[#8a6500]', Refused: 'bg-[#f1eff3] text-[#6b6373]', Confirmed: 'bg-[#e3f1f3] text-[#1d6e78]', 'In house': 'bg-[#e8eef7] text-[#36588a]', 'Checked out': 'bg-[#fcebd2] text-[#9a5a00]',
    Clash: 'bg-[#fbe7ea] text-[#b4233c]', Cancelled: 'bg-[#f1eff3] text-[#6b6373]', 'No show': 'bg-[#fcebd2] text-[#9a5a00]',
  }[status]
}
function formatDate(value: string) {
  return formatHotelDate(value, { day: 'numeric', month: 'short', year: 'numeric' })
}
function formatTime(value: string) {
  return formatHotelTime(value, { hour: 'numeric', minute: '2-digit' })
}
function reservationRoomType(reservation: Pick<Reservation, 'roomType' | 'room'>) {
  return reservation.roomType || propertyRooms.value.find((room) => room.number === reservation.room)?.type || roomTypes.value[0] || '—'
}
function activeRoomReservation(reservation: Reservation, excludeId?: string) {
  return reservation.id !== excludeId && !['Cancelled', 'No show', 'Checked out', 'Waitlisted', 'Refused'].includes(reservation.status)
}
function hasRoomConflict(roomNumber: string, checkIn: string, checkOut: string, excludeId?: string, additional: GuestDraft[] = []) {
  const existingConflict = reservations.value.some((reservation) => activeRoomReservation(reservation, excludeId)
    && reservation.room === roomNumber && checkIn < reservation.checkOut && checkOut > reservation.checkIn)
  const draftConflict = additional.some((draft) => draft.room === roomNumber && draft.room !== 'Unassigned'
    && checkIn < draft.checkOut && checkOut > draft.checkIn)
  return existingConflict || draftConflict
}
function roomTypeAvailability(roomType: string, checkIn: string, checkOut: string, excludeId?: string, additional: GuestDraft[] = []) {
  const capacity = propertyRooms.value.filter((room) => room.type === roomType && !room.outOfService).length
  if (!capacity || !checkIn || !checkOut || checkOut <= checkIn) return 0
  let peakUse = 0
  const day = new Date(`${checkIn}T12:00:00`)
  const departure = new Date(`${checkOut}T12:00:00`)
  while (day < departure) {
    const date = dateKey(day)
    const existing = reservations.value.filter((reservation) => activeRoomReservation(reservation, excludeId)
      && reservationRoomType(reservation) === roomType && reservation.checkIn <= date && reservation.checkOut > date).length
    const planned = additional.filter((draft) => draft.roomType === roomType && draft.checkIn <= date && draft.checkOut > date).length
    peakUse = Math.max(peakUse, existing + planned)
    day.setDate(day.getDate() + 1)
  }
  return Math.max(0, capacity - peakUse)
}
function compatibleRooms(roomType: string, checkIn: string, checkOut: string, excludeId?: string, keepRoom = '') {
  return propertyRooms.value.filter((room) => room.type === roomType
    && (room.number === keepRoom || (!room.outOfService && !hasRoomConflict(room.number, checkIn, checkOut, excludeId))))
    .map((room) => room.number)
    .sort((a, b) => a.localeCompare(b))
}
function roomOptionsForDraft(draft: GuestDraft, index: number) {
  const priorDrafts = guestDrafts.value.slice(0, index)
  return compatibleRooms(draft.roomType, draft.checkIn, draft.checkOut)
    .filter((room) => !priorDrafts.some((prior) => prior.room === room && draft.checkIn < prior.checkOut && draft.checkOut > prior.checkIn))
}
function focusOnDates(focus: 'Stay dates' | 'Arrivals' | 'Departures') {
  dateFocus.value = focus
  dateMode.value = 'today'
  statusFilter.value = 'All statuses'
}
function setDateMode(mode: 'all' | 'today' | 'specific' | 'range') {
  dateMode.value = mode
  if (mode === 'all') dateFocus.value = 'Stay dates'
}
function monthMove(offset: number) {
  periodMove(offset)
}
function setTodayMonth() {
  setChartToday()
}
function openCreate(kind: 'Reservation' | 'Walk-in' | 'Group booking' = 'Reservation') {
  bookingKind.value = kind
  bookingPaymentMode.value = 'Pay later'
  bookingPaymentMethod.value = 'Cash'
  bookingDepositAmount.value = ''
  companyPayer.value = false
  payerName.value = ''
  bookingVip.value = false
  vipHousekeepingNotes.value = ''
  vipComplimentaryItems.value = []
  vipOrderNotes.value = ''
  purpose.value = kind === 'Group booking' ? 'Group' : 'Leisure'
  bookingSpecialRequests.value = ''
  formError.value = ''
  guestDrafts.value = [newGuestDraft(7), ...(kind === 'Group booking' ? [newGuestDraft(8)] : [])]
  showCreate.value = true
}
function openReservation(reservation: Reservation) {
  const [firstName = '', ...remainingName] = reservation.guest.trim().split(/\s+/)
  detailDraft.value = { ...reservation, firstName: reservation.firstName || firstName, lastName: reservation.lastName || remainingName.join(' '), guestCount: reservation.guestCount ?? 1, cashBasis: reservation.cashBasis ?? reservation.billingType === 'Guest', signingPrivilege: Boolean(reservation.signingPrivilege), vipComplimentaryItems: [...(reservation.vipComplimentaryItems || [])], payments: [...(reservation.payments || [])], charges: reservation.charges ? [...reservation.charges] : undefined }
  detailTab.value = 'Reservation'
  detailError.value = ''
  folioNotice.value = ''
}
async function saveReservationDetails(close = false) {
  const draft = detailDraft.value
  const original = reservations.value.find((reservation) => reservation.id === draft?.id)
  if (!draft || !original?.apiId) return
  detailError.value = ''
  if (!draft.firstName?.trim() || !draft.lastName?.trim() || !draft.checkIn || !draft.checkOut || draft.checkOut <= draft.checkIn || !draft.arrivalTime || !Number.isFinite(Number(draft.rate)) || Number(draft.rate) < 0) {
    detailError.value = 'Enter first and last names, valid stay dates, arrival time, and a non-negative room rate.'
    return
  }
  const roomType = reservationRoomType(draft)
  if (draft.room !== 'Unassigned' && propertyRooms.value.find((room) => room.number === draft.room)?.type !== roomType) {
    detailError.value = `Room ${draft.room} does not match the ${roomType} room type.`
    return
  }
  const id = original.apiId
  try {
    if (draft.status === 'Cancelled' && original.status !== 'Cancelled') {
      // The server applies the cancellation policy and posts any late-cancellation fee.
      const result = await api.cancelReservation(id)
      const fee = Number(result.policy_fee) || 0
      cancellationNotice.value = fee > 0
        ? `Cancelled inside the ${CANCELLATION_DEADLINE_HOURS}-hour deadline. A ${peso(fee)} late-cancellation fee was posted against the ${original.paymentGuarantee?.toLowerCase() || 'guarantee'}.`
        : isGuaranteed(original) ? 'Cancelled before the deadline. No fee.' : 'Cancelled. No fee: the booking was not guaranteed.'
      window.setTimeout(() => { cancellationNotice.value = '' }, 7000)
    } else {
      const changes: Record<string, unknown> = {
        arrival_time: draft.arrivalTime,
        is_tax_exempt: Boolean(draft.taxExempt),
        tax_exemption_reference: draft.taxExempt ? draft.taxExemptionRef || null : null,
        guest: { title: draft.guestTitle || null, first_name: draft.firstName.trim(), middle_name: draft.guestMiddleName?.trim() || null, last_name: draft.lastName.trim(), email: draft.guestEmail || null, phone: draft.guestPhone || null, nationality: draft.nationality || null, address: draft.guestAddress?.trim() || null },
        special_requests: draft.specialRequests?.trim() || null,
        guest_type: draft.guestType || null,
        booker_name: draft.bookerName?.trim() || null,
        booker_phone: draft.bookerPhone?.trim() || null,
        transport_mode: draft.transportMode || null,
        transport_details: draft.transportMode && draft.transportMode !== 'Flight' ? draft.transportDetails?.trim() || null : null,
        flight_number: draft.transportMode === 'Flight' ? draft.flightNumber?.trim() || null : null,
        flight_origin: draft.transportMode === 'Flight' ? draft.flightOrigin?.trim() || null : null,
        payment_guarantee: draft.paymentGuarantee || null,
        guaranteed_by: draft.paymentGuarantee && draft.paymentGuarantee !== 'Not required' ? draft.guaranteedBy || null : null,
        guarantee_account_number: draft.paymentGuarantee && draft.paymentGuarantee !== 'Not required' ? draft.guaranteeAccountNumber?.trim() || null : null,
        guarantee_reference: draft.paymentGuarantee && draft.paymentGuarantee !== 'Not required' ? draft.paymentGuaranteeReference?.trim() || null : null,
      }
      // Only an edited purpose is sent, so an unset one shown as Leisure is not logged as an amendment.
      if (draft.purpose !== original.purpose) changes.purpose = draft.purpose
      if (draft.checkIn !== original.checkIn || draft.checkOut !== original.checkOut) Object.assign(changes, { check_in: draft.checkIn, check_out: draft.checkOut })
      await api.updateReservation(id, changes)
      if (draft.room !== original.room && draft.room !== 'Unassigned') {
        const roomId = roomIdFor(draft.room)
        if (roomId) await api.assignRoom(id, roomId)
      }
      if (Number(draft.rate) !== original.rate) {
        // A new rate applies to every night of the stay that has not been posted yet.
        await api.setNightlyRates(id, stayNights(draft).map((date) => ({ date, amount: Number(draft.rate) })))
      }
    }
  } catch (error) {
    detailError.value = apiErrorMessage(error, 'The reservation could not be saved.')
    await loadFrontOffice().catch(() => undefined)
    return
  }
  await loadFrontOffice().catch(() => undefined)
  const fresh = reservations.value.find((reservation) => reservation.apiId === id)
  if (close || !fresh) detailDraft.value = null
  else openReservation(fresh)
}
function ruleFor(draft: GuestDraft) {
  return assignmentRule({ bookingKind: bookingKind.value, checkIn: draft.checkIn, businessDate: businessDate.value, isVip: bookingVip.value })
}
function preselected(draft: GuestDraft): AssignmentChoice {
  const r = ruleFor(draft)
  return r.allowedNow.includes(r.recommended) ? r.recommended : 'Later'
}
function applyRecommendation(draft: GuestDraft) {
  draft.assignment = preselected(draft)
  draft.room = 'Unassigned'
  draft.preferredBuilding = ''
  draft.preferredFloor = null
}
function chooseAssignment(draft: GuestDraft, choice: AssignmentChoice) {
  draft.assignment = choice
  if (choice !== 'Manual') draft.room = 'Unassigned'
  if (choice !== 'Automatic') { draft.preferredBuilding = ''; draft.preferredFloor = null }
}
const assignmentChoices: { value: AssignmentChoice; label: string }[] = [
  { value: 'Automatic', label: 'Automatic' },
  { value: 'Manual', label: 'Manual' },
  { value: 'Later', label: 'Assign later' },
]
function assignmentLabel(choice: AssignmentChoice) {
  return assignmentChoices.find((item) => item.value === choice)!.label
}
function assignmentDisabledTitle(choice: AssignmentChoice) {
  return choice === 'Later' && bookingKind.value === 'Walk-in' ? 'A walk-in needs a room now.' : 'Rooms are chosen at check-in for future arrivals.'
}
const buildingOptions = computed(() => [...new Set(propertyRooms.value.map((room) => room.building).filter((value): value is string => !!value))].sort())
function newGuestDraft(_roomIndex = 7): GuestDraft {
  const draft: GuestDraft = { assignment: 'Later', preferredBuilding: '', preferredFloor: null, firstName: '', lastName: '', room: 'Unassigned', roomType: roomTypes.value[0] || '', checkIn: today, arrivalTime: bookingKind.value === 'Walk-in' ? currentTime() : '15:00', checkOut: nextDate(today), rate: rateForRoomType(roomTypes.value[0]) || 0 }
  draft.assignment = preselected(draft)
  return draft
}
function addGuest() {
  guestDrafts.value.push(newGuestDraft(7 + guestDrafts.value.length))
}
watch([bookingKind, bookingVip], () => guestDrafts.value.forEach(applyRecommendation))
watch(() => guestDrafts.value.map((draft) => draft.checkIn), (next, previous) => {
  next.forEach((checkIn, index) => { if (previous[index] !== undefined && checkIn !== previous[index]) applyRecommendation(guestDrafts.value[index]!) })
})
watch(bookingKind, (kind) => {
  if (kind === 'Group booking' && guestDrafts.value.length === 1) addGuest()
  if (kind !== 'Group booking' && guestDrafts.value.length > 1) guestDrafts.value.splice(1)
  if (kind === 'Group booking') purpose.value = 'Group'
  else if (purpose.value === 'Group') purpose.value = 'Leisure'
  if (kind === 'Walk-in') {
    bookingPaymentMode.value = 'Pay later'
    guestDrafts.value[0]!.checkIn = today
    guestDrafts.value[0]!.arrivalTime = currentTime()
    guestDrafts.value[0]!.checkOut = nextDate(today)
  }
})

async function createReservation() {
  formError.value = ''
  if (!guestDrafts.value.length || guestDrafts.value.some((guest) => !guest.firstName.trim() || !guest.lastName.trim())) {
    formError.value = 'Enter both first and last names for every guest.'
    return
  }
  if (guestDrafts.value.some((guest) => !guest.checkIn || !guest.arrivalTime || !guest.checkOut || guest.checkOut <= guest.checkIn)) {
    formError.value = 'Enter a valid check-in date, arrival time, and check-out date for every guest.'
    return
  }
  if (guestDrafts.value.some((guest) => !Number.isFinite(Number(guest.rate)) || Number(guest.rate) < 0)) {
    formError.value = 'Enter a valid non-negative nightly rate for every guest.'
    return
  }
  if (companyPayer.value && !payerName.value.trim()) {
    formError.value = 'Enter the company or payer name.'
    return
  }

  const paymentAmount = bookingPaymentMode.value === 'Full payment'
    ? bookingTotal.value
    : bookingPaymentMode.value === 'Deposit' ? Number(bookingDepositAmount.value) : 0
  if (bookingPaymentMode.value === 'Deposit' && (!Number.isFinite(paymentAmount) || paymentAmount <= 0 || paymentAmount > bookingTotal.value)) {
    formError.value = `Enter a deposit greater than zero and no more than the booking total of ${peso(bookingTotal.value)}.`
    return
  }

  if (bookingKind.value === 'Walk-in' && guestDrafts.value.some((guest) => guest.assignment === 'Later')) {
    formError.value = 'Assign a physical room to every walk-in before checking them in.'
    return
  }
  if (guestDrafts.value.some((guest) => guest.assignment === 'Manual' && guest.room === 'Unassigned')) {
    formError.value = 'Choose a room for every guest set to Manual assignment.'
    return
  }
  const plannedDrafts: GuestDraft[] = []
  for (const draft of guestDrafts.value) {
    if (!draft.roomType || roomTypeAvailability(draft.roomType, draft.checkIn, draft.checkOut, undefined, plannedDrafts) < 1) {
      formError.value = `There are not enough ${draft.roomType || 'selected'} rooms for these dates. Choose another room type or dates.`
      return
    }
    if (draft.assignment === 'Manual') {
      if (propertyRooms.value.find((room) => room.number === draft.room)?.type !== draft.roomType) {
        formError.value = `Room ${draft.room} does not match the selected ${draft.roomType} room type.`
        return
      }
      if (hasRoomConflict(draft.room, draft.checkIn, draft.checkOut, undefined, plannedDrafts)) {
        formError.value = `Room ${draft.room} is already assigned for overlapping dates. Reassign it or leave the room unassigned.`
        return
      }
    }
    plannedDrafts.push(draft)
  }

  try {
    let companyId: number | undefined
    if (companyPayer.value) {
      // A company payer bills to its city-ledger account; create the account the first time it is used.
      const name = payerName.value.trim()
      companyId = companies.value.find((company) => company.name.toLowerCase() === name.toLowerCase())?.id
        ?? (await api.createCompany({ name })).id
    }
    let unallocatedPayment = paymentAmount
    for (const draft of guestDrafts.value) {
      const roomTypeId = roomTypeIdFor(draft.roomType)
      if (!roomTypeId) throw new Error(`Unknown room type ${draft.roomType}.`)
      const created = await api.createReservation({
        guest: { first_name: draft.firstName.trim(), last_name: draft.lastName.trim() },
        room_type_id: roomTypeId,
        assignment_method: draft.assignment,
        room_id: draft.assignment === 'Manual' ? roomIdFor(draft.room) ?? null : null,
        is_vip: bookingVip.value,
        preferred_floor: draft.assignment === 'Automatic' ? draft.preferredFloor === null || (draft.preferredFloor as unknown) === '' ? null : Number(draft.preferredFloor) : null,
        preferred_building: draft.assignment === 'Automatic' ? draft.preferredBuilding || null : null,
        check_in: draft.checkIn,
        check_out: draft.checkOut,
        arrival_time: draft.arrivalTime,
        nightly_rate: Number(draft.rate) || 0,
        status: 'Confirmed',
        billing_type: companyPayer.value ? 'Company' : 'Guest',
        company_id: companyId ?? null,
        purpose: purpose.value,
        booking_source: bookingKind.value === 'Walk-in' ? 'Walk-in' : 'Front desk',
        special_requests: bookingSpecialRequests.value.trim() || null,
      })
      const roomTotal = Math.round(dayDifference(draft.checkIn, draft.checkOut) * (Number(draft.rate) || 0) * (1 + VAT_RATE) * 100) / 100
      const roomPayment = Math.min(unallocatedPayment, roomTotal)
      unallocatedPayment = Math.max(0, Math.round((unallocatedPayment - roomPayment) * 100) / 100)
      if (roomPayment > 0) await api.payReservation(created.id, { window: 'A', method: bookingPaymentMethod.value, amount: roomPayment, reference: 'Advance deposit' })
    }
  } catch (error) {
    formError.value = error instanceof Error && !('isAxiosError' in error) ? error.message : apiErrorMessage(error, 'The booking could not be saved.')
    await loadFrontOffice().catch(() => undefined)
    return
  }
  await loadFrontOffice().catch(() => undefined)
  if (bookingKind.value === 'Walk-in') {
    cancellationNotice.value = 'Walk-in booked. Finish check-in on the Desk (ID, guarantee and key).'
    window.setTimeout(() => { cancellationNotice.value = '' }, 7000)
  }
  showCreate.value = false
  dateMode.value = 'all'
  dateFocus.value = 'Stay dates'
  statusFilter.value = 'All statuses'
  floorFilter.value = 'All floors'
  billingFilter.value = 'All billing'
  purposeFilter.value = 'All purposes'
  search.value = ''
}
// Calendar bar colour per reservation status (keyed like the status, lower-case and dashed)
</script>

<template>
  <section class="[--plum:#35004b] [--plum-soft:#f1e9f5] [--lilac:#efe6f5] [--ink:#22182a] [--muted:#675e70] [--line:#e6e0eb] [--canvas:#f6f4f8] [--signal:#ff0088] text-(--ink) [&_button:focus-visible]:outline-2 [&_button:focus-visible]:outline-(--plum) [&_button:focus-visible]:outline-offset-2 [&_input:focus-visible]:outline-2 [&_input:focus-visible]:outline-(--plum) [&_input:focus-visible]:outline-offset-2 [&_select:focus-visible]:outline-2 [&_select:focus-visible]:outline-(--plum) [&_select:focus-visible]:outline-offset-2">
    <div v-if="cancellationNotice" role="status" class="mb-4 rounded-sm bg-[#fdf3e1] px-3.5 py-2.5 text-sm text-[#7a5a14]">{{ cancellationNotice }}</div>

    <header class="flex flex-wrap items-end justify-between gap-x-6 gap-y-4">
      <div>
        <h1 class="text-3xl leading-[1.1] font-bold tracking-[-0.02em] text-(--plum)">Room calendar</h1>
        <p class="mt-1.5 text-sm text-(--muted)">Every room, night by night. Business date {{ formatHotelDate(today, { weekday: 'long', day: 'numeric', month: 'long' }) }}.</p>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <div class="inline-flex h-10 items-stretch overflow-hidden rounded-sm border border-(--line) bg-white" role="group" aria-label="Calendar period">
          <button class="flex w-9 items-center justify-center text-(--muted) hover:bg-(--canvas) hover:text-(--ink)" :aria-label="`Previous ${chartPeriod.toLowerCase()}`" @click="periodMove(-1)"><ChevronLeft :size="17" /></button>
          <label class="relative flex min-w-44 cursor-pointer items-center justify-center gap-2 border-x border-(--line) px-3 text-sm font-semibold whitespace-nowrap tabular-nums hover:bg-(--canvas)">
            <CalendarDays :size="15" class="text-(--muted)" aria-hidden="true" /><span>{{ chartRangeLabel }}</span>
            <input v-if="chartPeriod === 'Month'" v-model="monthInput" class="absolute inset-0 cursor-pointer opacity-0" type="month" aria-label="Choose month" />
            <input v-else v-model="chartDate" class="absolute inset-0 cursor-pointer opacity-0" type="date" aria-label="Choose date" />
          </label>
          <button class="flex w-9 items-center justify-center text-(--muted) hover:bg-(--canvas) hover:text-(--ink)" :aria-label="`Next ${chartPeriod.toLowerCase()}`" @click="periodMove(1)"><ChevronRight :size="17" /></button>
        </div>
        <div class="inline-flex h-10 items-center rounded-sm border border-(--line) bg-white p-1" role="group" aria-label="Calendar view">
          <button v-for="period in (['Day', 'Week', 'Month'] as const)" :key="period" class="h-full rounded-[3px] px-3 text-sm" :class="chartPeriod === period ? 'bg-(--plum) font-semibold text-white' : 'text-(--muted) hover:bg-(--canvas) hover:text-(--ink)'" :aria-pressed="chartPeriod === period" @click="setChartPeriod(period)">{{ period }}</button>
        </div>
        <button class="h-10 rounded-sm px-3 text-sm font-semibold text-(--plum) hover:bg-(--plum-soft)" @click="setChartToday">Today</button>
        <button v-if="can('update-room-status')" class="inline-flex h-10 items-center gap-1.5 rounded-sm bg-(--plum) px-3.5 text-sm font-semibold text-white hover:bg-[#4a0a66]" @click="openBlockModal"><Plus :size="15" aria-hidden="true" /> Block room</button>
      </div>
    </header>

    <div class="mt-6 flex flex-wrap items-center justify-between gap-3">
      <div class="flex flex-wrap gap-1.5" role="group" aria-label="Today at the desk">
        <button v-for="pill in [
          { label: 'Arriving today', count: arrivalsToday.length, tone: '#1d6e78', pressed: dateFocus === 'Arrivals' && dateMode === 'today', action: () => focusOnDates('Arrivals') },
          { label: 'Departing today', count: departuresToday.length, tone: '#a8650a', pressed: dateFocus === 'Departures' && dateMode === 'today', action: () => focusOnDates('Departures') },
          { label: 'In house', count: inHouseToday.length, tone: '#35004b', pressed: statusFilter === 'In house', action: () => { statusFilter = statusFilter === 'In house' ? 'All statuses' : 'In house'; dateMode = 'today'; dateFocus = 'Stay dates' } },
        ]" :key="pill.label" class="inline-flex h-9 items-center gap-2 rounded-full border border-(--line) bg-white pr-3 pl-2.5 text-sm hover:border-[#cbbfd6] aria-pressed:border-(--plum) aria-pressed:bg-(--plum-soft) aria-pressed:font-semibold" :aria-pressed="pill.pressed" :title="`Highlight these stays on the chart`" @click="pill.action()">
          <i class="size-2 rounded-full" :style="{ background: pill.tone }" aria-hidden="true" />{{ pill.label }}<span class="tabular-nums text-(--muted)">{{ pill.count }}</span>
        </button>
      </div>
      <div class="flex flex-[1_1_520px] flex-wrap items-center justify-end gap-2">
        <label class="flex h-10 min-w-56 flex-[1_1_240px] items-center gap-2 rounded-sm border border-(--line) bg-white px-3 text-(--muted) focus-within:border-(--plum) focus-within:shadow-[0_0_0_3px_var(--plum-soft)] sm:max-w-80"><Search :size="16" aria-hidden="true" /><span class="sr-only">Find a booking</span><input v-model="search" class="min-w-0 flex-1 bg-transparent text-sm text-(--ink) outline-none!" placeholder="Guest, room, or booking number" /><button v-if="search" class="text-(--muted) hover:text-(--ink)" aria-label="Clear search" @click="search = ''"><X :size="14" /></button></label>
        <label class="relative inline-flex items-center text-(--muted)"><span class="sr-only">Floor</span><select v-model="floorFilter" class="h-10 appearance-none rounded-sm border border-(--line) bg-white pr-8 pl-3 text-sm text-(--ink)"><option v-for="floor in floorOptions" :key="floor">{{ floor }}</option></select><ChevronDown :size="15" class="pointer-events-none absolute right-2.5" aria-hidden="true" /></label>
        <label class="relative inline-flex items-center text-(--muted)"><span class="sr-only">Status</span><select v-model="statusFilter" class="h-10 appearance-none rounded-sm border border-(--line) bg-white pr-8 pl-3 text-sm text-(--ink)"><option>All statuses</option><option v-for="status in ['Pending', 'Waitlisted', 'Refused', 'Confirmed', 'In house', 'Checked out', 'Cancelled', 'No show', 'Clash']" :key="status" :value="status">{{ status === 'Pending' ? 'Tentative' : status }}</option></select><ChevronDown :size="15" class="pointer-events-none absolute right-2.5" aria-hidden="true" /></label>
        <button v-if="filtersActive" class="h-10 rounded-sm px-3 text-sm font-semibold text-(--plum) hover:bg-(--plum-soft)" @click="clearFilters">Clear filters</button>
      </div>
    </div>

    <p v-if="chartActionError" role="alert" class="mt-4 flex items-start gap-2 rounded-sm border border-[#f3c9dc] bg-[#fff4f9] px-3.5 py-2.5 text-sm text-[#8c1450]"><CircleAlert :size="16" class="mt-0.5 shrink-0" aria-hidden="true" />{{ chartActionError }}</p>

    <section v-if="chartConflicts.length" class="mt-4 rounded-sm border border-[#f3c9dc] bg-[#fff4f9] px-4 py-3" aria-labelledby="chart-conflicts-title">
      <h2 id="chart-conflicts-title" class="flex items-center gap-2 text-sm font-semibold text-[#8c1450]"><CircleAlert :size="16" aria-hidden="true" /> {{ chartConflicts.length === 1 ? 'A booked room is also blocked' : `${chartConflicts.length} booked rooms are also blocked` }}</h2>
      <ul class="mt-2 space-y-1.5 text-sm">
        <li v-for="conflict in chartConflicts" :key="`${conflict.reservation.id}-${conflict.block.id}`" class="flex flex-wrap items-center gap-x-3 gap-y-1">
          <span>Room {{ conflict.room.number }}: <button class="font-semibold text-(--plum) hover:underline" @click="openReservation(conflict.reservation)">{{ conflict.reservation.guest }}</button> ({{ stayRange(conflict.reservation) }}) overlaps a {{ conflict.block.kind.toLowerCase() }} block for “{{ conflict.block.reason }}”.</span>
          <button v-if="can('update-room-status')" class="rounded-sm border border-[#e9b8cf] bg-white px-2.5 py-1 text-xs font-semibold text-[#8c1450] hover:bg-[#ffe9f3]" @click="confirmRelease(conflict.block, conflict.room.number)">Release block</button>
        </li>
      </ul>
    </section>

    <section v-if="chartQueueReservations.length" class="mt-4 rounded-sm border border-(--line) bg-white" aria-labelledby="chart-queue-title">
      <header class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 px-4 pt-3.5 pb-3">
        <h2 id="chart-queue-title" class="text-base font-semibold">To chart <span class="ml-1 inline-flex min-w-6 justify-center rounded-full bg-(--plum) px-1.5 text-xs leading-5 font-semibold text-white tabular-nums">{{ chartQueueReservations.length }}</span></h2>
        <p class="text-sm text-(--muted)">Tentative bookings waiting for a decision, and confirmed bookings with no room yet.</p>
      </header>
      <ul class="border-t border-(--line)">
        <li v-for="reservation in chartQueueReservations" :key="reservation.id" class="grid grid-cols-[2.25rem_minmax(0,1fr)] items-center gap-x-3 gap-y-2 border-b border-(--line) px-4 py-2.5 last:border-b-0 md:grid-cols-[2.25rem_minmax(10rem,1.4fr)_minmax(9rem,1fr)_minmax(9rem,1fr)_auto]">
          <span class="grid h-7 w-9 place-items-center rounded-[3px] text-xs font-bold" :class="reservation.status === 'Pending' ? 'border border-dashed border-(--plum) text-(--plum)' : 'bg-(--lilac) text-(--plum)'" :title="reservation.status === 'Pending' ? 'Tentative' : 'Confirmed'">{{ reservation.status === 'Pending' ? 'T' : 'C' }}</span>
          <div class="min-w-0"><button class="truncate text-left font-semibold text-(--plum) hover:underline" @click="openReservation(reservation)">{{ reservation.guest }}</button><p v-if="reservation.purpose === 'Group' && reservation.billingPerson" class="truncate text-xs text-(--muted)">Group: {{ reservation.billingPerson }}</p></div>
          <p class="col-start-2 text-sm tabular-nums md:col-start-auto">{{ stayRange(reservation) }} <span class="text-(--muted)">({{ dayDifference(reservation.checkIn, reservation.checkOut) }} {{ dayDifference(reservation.checkIn, reservation.checkOut) === 1 ? 'night' : 'nights' }})</span></p>
          <p class="col-start-2 text-sm md:col-start-auto">{{ reservation.roomType || 'Room' }}<span class="text-(--muted)">, {{ reservation.room === 'Unassigned' ? 'no room yet' : `room ${reservation.room}` }}</span></p>
          <div class="col-start-2 flex flex-wrap gap-2 md:col-start-auto md:justify-end">
            <template v-if="reservation.status === 'Pending' && can('manage-reservations')">
              <button class="h-8 rounded-sm bg-(--plum) px-3 text-xs font-semibold text-white hover:bg-[#4a0a66] disabled:opacity-50" :disabled="chartActionBusy === reservation.id" @click="decideChartBooking(reservation, 'Accept')">Confirm</button>
              <button class="h-8 rounded-sm border border-(--line) bg-white px-3 text-xs font-semibold hover:bg-(--canvas) disabled:opacity-50" :disabled="chartActionBusy === reservation.id" @click="decideChartBooking(reservation, 'Waitlist')">Waitlist</button>
              <button class="h-8 rounded-sm px-3 text-xs font-semibold text-(--muted) hover:bg-(--canvas) hover:text-(--ink) disabled:opacity-50" :disabled="chartActionBusy === reservation.id" @click="decideChartBooking(reservation, 'Refuse')">Refuse</button>
            </template>
            <button v-else class="h-8 rounded-sm border border-(--plum) bg-white px-3 text-xs font-semibold text-(--plum) hover:bg-(--plum-soft)" @click="openReservation(reservation)">Assign a room</button>
          </div>
        </li>
      </ul>
    </section>
    <section v-if="chartWaitlist.length" class="mt-4 flex flex-wrap items-center gap-2 rounded-sm border border-(--line) bg-white px-4 py-2.5">
      <h3 class="mr-1 text-sm font-semibold">Waitlist <span class="font-normal text-(--muted) tabular-nums">{{ chartWaitlist.length }}</span></h3>
      <button v-for="reservation in chartWaitlist" :key="reservation.id" class="rounded-full border border-(--line) bg-white px-3 py-1 text-xs hover:border-(--plum)" @click="openReservation(reservation)"><b class="font-semibold">{{ reservation.guest }}</b> from {{ formatHotelDate(reservation.checkIn, { day: 'numeric', month: 'short' }) }}</button>
    </section>

    <section class="mt-4 overflow-hidden rounded-sm border border-(--line) bg-white" aria-labelledby="tape-chart-title">

      <div class="min-h-72">
        <div class="w-full [--room-col:6.5rem] sm:[--room-col:11.5rem]" :style="{ minWidth: `calc(var(--room-col) + ${chartDays.length} * ${chartDayWidth})` }" role="table" :aria-label="`Rooms by night, ${chartRangeLabel}`">
          <div class="sticky top-0 z-30 grid border-b border-(--line) bg-white" :style="chartGridStyle" role="row">
            <div class="sticky left-0 z-10 flex items-end border-r border-(--line) bg-white px-3 pb-2 text-xs text-(--muted)" role="columnheader">Room <span class="ml-auto hidden sm:inline" title="Rooms still open each night">Open</span></div>
            <div v-for="day in chartDays" :key="day.key" class="relative flex flex-col items-center px-0.5 pt-2 pb-1.5 tabular-nums" :class="[isWeekend(day.key) ? 'bg-(--canvas)' : '', day.key === today ? 'bg-[#fff0f8]' : '']" role="columnheader" :aria-current="day.key === today ? 'date' : undefined" :aria-label="`${formatHotelDate(day.key, { weekday: 'long', day: 'numeric', month: 'long' })}, ${availableRoomCountAt(day.key)} rooms open`">
              <span class="text-[11px] leading-none text-(--muted)">{{ chartPeriod === 'Month' ? day.weekday : formatHotelDate(day.key, { weekday: 'short' }) }}</span>
              <span class="mt-1 grid h-6 min-w-6 place-items-center rounded-full px-1 text-[15px] leading-none font-semibold" :class="day.key === today ? 'bg-(--signal) text-white' : ''">{{ chartPeriod === 'Month' ? day.number : formatHotelDate(day.key, { day: 'numeric', month: 'short' }) }}</span>
            </div>
          </div>

          <div v-if="!chartRoomGroups.length" class="px-4 py-10 text-center text-sm text-(--muted)">No rooms on {{ floorFilter.toLowerCase() }}. Choose another floor to see its rooms.</div>

          <template v-for="group in chartRoomGroups" :key="group.type">
            <div class="grid border-b border-(--line) bg-[#faf8fb]" :style="chartGridStyle" role="row">
              <div class="sticky left-0 z-20 flex items-center gap-2 border-r border-(--line) bg-[#faf8fb] px-3 py-1.5" role="rowheader"><span class="truncate text-sm font-semibold">{{ group.type }}</span><span class="hidden text-xs text-(--muted) sm:inline">{{ group.rooms.length }} {{ group.rooms.length === 1 ? 'room' : 'rooms' }}</span></div>
              <div v-for="day in chartDays" :key="day.key" class="grid place-items-center text-[11px] tabular-nums" :class="[openRoomsOfType(group.type, day.key) === 0 ? 'font-semibold text-[#b3135f]' : 'text-(--muted)', day.key === today ? 'bg-[#fff0f8]' : '']" role="cell" :title="`${openRoomsOfType(group.type, day.key)} ${group.type} open on ${formatHotelDate(day.key, { day: 'numeric', month: 'short' })}`">{{ openRoomsOfType(group.type, day.key) }}</div>
            </div>

            <div v-for="room in group.rooms" :key="room.number" class="group/row grid border-b border-(--line) last:border-b-0" :style="chartGridStyle" role="row">
              <div class="sticky left-0 z-20 flex items-center gap-2 border-r border-(--line) bg-white px-3 group-hover/row:bg-[#fcfbfd]" style="grid-row: 1; grid-column: 1" role="rowheader">
                <span class="text-sm font-semibold tabular-nums">{{ room.number }}</span>
                <span class="hidden text-xs text-(--muted) sm:inline">Floor {{ room.floor }}</span>
                <span v-if="room.statusCode === 'OOO' || room.statusCode === 'OOS'" class="ml-auto rounded-[3px] bg-[#ece9ef] px-1.5 text-[11px] font-semibold text-(--muted)" :title="room.statusCode === 'OOO' ? 'Out of order now' : 'Out of service now'">{{ room.statusCode === 'OOO' ? 'OO' : 'OOS' }}</span>
              </div>

              <template v-for="(day, dayIndex) in chartDays" :key="day.key">
                <button v-if="can('update-room-status') && chartCell(room, day.key).code === 'A'" class="group/cell relative h-12 border-r border-[#f1edf4] last:border-r-0 hover:bg-(--plum-soft)" :class="[isWeekend(day.key) ? 'bg-[#faf8fb]' : '', day.key === today ? 'bg-[#fff0f8]' : '']" :style="{ gridRow: '1', gridColumn: `${dayIndex + 2}` }" role="cell" :aria-label="`Room ${room.number}, ${formatHotelDate(day.key, { day: 'numeric', month: 'long' })}: available. Block this room.`" @click="blockFromCell(room, day.key)"><Plus :size="14" class="mx-auto text-(--plum) opacity-0 group-hover/cell:opacity-100 group-focus-visible/cell:opacity-100" aria-hidden="true" /></button>
                <div v-else class="h-12 border-r border-[#f1edf4] last:border-r-0" :class="[isWeekend(day.key) ? 'bg-[#faf8fb]' : '', day.key === today ? 'bg-[#fff0f8]' : '', (room.statusCode === 'OOO' || room.statusCode === 'OOS') && day.key >= today && !chartReservationAt(room.number, day.key) && !chartBlockAt(room, day.key) ? 'bg-[repeating-linear-gradient(135deg,#ece9ef_0_4px,transparent_4px_9px)]' : '']" :style="{ gridRow: '1', gridColumn: `${dayIndex + 2}` }" role="cell" :aria-label="`Room ${room.number}, ${formatHotelDate(day.key, { day: 'numeric', month: 'long' })}: ${chartCell(room, day.key).label}`" />
              </template>

              <button v-for="strip in chartBlockStrips(room)" :key="`block-${strip.block.id}`" class="relative z-10 my-2 flex min-w-0 items-center gap-1.5 overflow-hidden rounded-[3px] border border-[#cfc8d6] bg-[repeating-linear-gradient(135deg,#ece9ef_0_5px,#f7f5f9_5px_10px)] px-1.5 text-left text-xs text-[#4f4657] hover:border-(--muted) disabled:cursor-default" :class="[strip.clippedBefore ? 'rounded-l-none border-l-0' : '', strip.clippedAfter ? 'rounded-r-none border-r-0' : '']" :style="strip.style" :disabled="!can('update-room-status')" :title="`${strip.block.kind}: ${strip.block.reason}${can('update-room-status') ? '. Click to release.' : ''}`" @click="confirmRelease(strip.block, room.number)"><b class="shrink-0 font-bold">{{ strip.code }}</b><span class="truncate">{{ strip.block.reason }}</span></button>

              <button v-for="strip in chartStrips(room)" :key="strip.reservation.id" class="relative z-20 my-1.5 flex min-w-0 items-center gap-1.5 overflow-hidden rounded-[3px] pr-2 text-left text-xs shadow-[0_1px_0_rgb(53_0_75/12%)] transition-[opacity,filter] hover:brightness-[.97] focus-visible:z-30" :class="[
                {
                  C: 'border border-[#d9c7e6] bg-(--lilac) text-(--plum)',
                  T: 'border border-dashed border-(--plum) bg-[repeating-linear-gradient(135deg,#f6f0fa_0_5px,#ffffff_5px_10px)] text-(--plum)',
                  IH: 'border border-(--plum) bg-(--plum) text-white',
                  CO: 'border border-[#ddd8e1] bg-[#efedf1] text-(--muted)',
                  '!': 'border-2 border-(--signal) bg-[#fff0f8] text-[#8c1450]',
                }[strip.code],
                strip.clippedBefore ? 'rounded-l-none' : '',
                strip.clippedAfter ? 'rounded-r-none' : '',
                strip.dimmed ? 'opacity-30' : '',
              ]" :style="strip.style" :title="`${strip.reservation.guest}, ${strip.reservation.status === 'Pending' ? 'tentative' : strip.reservation.status.toLowerCase()}. ${stayRange(strip.reservation)}.${strip.block ? ` Overlaps a ${strip.block.kind.toLowerCase()} block.` : ''}`" @click="openReservation(strip.reservation)">
                <b class="grid h-full min-w-7 shrink-0 place-items-center self-stretch px-1 text-[11px] font-bold" :class="{ C: 'bg-(--plum) text-white', T: 'text-(--plum)', IH: 'bg-white/15', CO: 'bg-[#ddd8e1]', '!': 'bg-(--signal) text-white' }[strip.code]">{{ strip.code }}</b>
                <span class="truncate font-semibold">{{ strip.reservation.guest }}</span>
                <span v-if="chartPeriod !== 'Month'" class="ml-auto shrink-0 opacity-75 tabular-nums">{{ stayRange(strip.reservation) }}</span>
              </button>
            </div>
          </template>
        </div>
      </div>

      <footer class="flex flex-wrap items-center gap-x-5 gap-y-2 border-t border-(--line) bg-(--canvas) px-4 py-2.5 text-xs text-(--muted)">
        <span class="flex items-center gap-1.5"><i class="h-3.5 w-6 rounded-[2px] border border-[#d9c7e6] bg-(--lilac)" aria-hidden="true" /><b class="text-(--ink)">C</b> Confirmed</span>
        <span class="flex items-center gap-1.5"><i class="h-3.5 w-6 rounded-[2px] border border-dashed border-(--plum) bg-[repeating-linear-gradient(135deg,#f6f0fa_0_3px,#fff_3px_6px)]" aria-hidden="true" /><b class="text-(--ink)">T</b> Tentative</span>
        <span class="flex items-center gap-1.5"><i class="h-3.5 w-6 rounded-[2px] bg-(--plum)" aria-hidden="true" /><b class="text-(--ink)">IH</b> In house</span>
        <span class="flex items-center gap-1.5"><i class="h-3.5 w-6 rounded-[2px] bg-[#efedf1]" aria-hidden="true" /><b class="text-(--ink)">CO</b> Checked out</span>
        <span class="flex items-center gap-1.5"><i class="h-3.5 w-6 rounded-[2px] border border-[#cfc8d6] bg-[repeating-linear-gradient(135deg,#ece9ef_0_3px,#f7f5f9_3px_6px)]" aria-hidden="true" /><b class="text-(--ink)">HU, OO, OOS</b> House use, out of order, out of service</span>
        <span class="flex items-center gap-1.5"><i class="h-3.5 w-6 rounded-[2px] border border-(--line) bg-white" aria-hidden="true" /><b class="text-(--ink)">A</b> Available (empty)</span>
      </footer>
    </section>

    <section v-if="chartGroups.length" class="mt-4 rounded-sm border border-(--line) bg-white" aria-labelledby="chart-groups-title">
      <header class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 border-b border-(--line) px-4 py-3"><h2 id="chart-groups-title" class="text-base font-semibold">Group reservations</h2><p class="text-sm text-(--muted)">Groups staying during {{ chartRangeLabel }}.</p></header>
      <ul class="divide-y divide-(--line)">
        <li v-for="group in chartGroups" :key="group.name" class="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3">
          <div class="min-w-48"><h3 class="font-semibold">{{ group.name }}</h3><p class="text-xs text-(--muted) tabular-nums">{{ group.rooms }} {{ group.rooms === 1 ? 'room' : 'rooms' }}, {{ group.inHouse }} in house</p></div>
          <div class="flex flex-wrap gap-1.5"><button v-for="stay in group.stays" :key="stay.id" class="rounded-full border border-(--line) px-3 py-1 text-xs hover:border-(--plum)" @click="openReservation(stay)"><b class="font-semibold">{{ stay.guest }}</b> {{ stay.room === 'Unassigned' ? 'no room yet' : `room ${stay.room}` }}</button></div>
        </li>
      </ul>
    </section>
  </section>

  <div v-if="showBlockModal" class="fixed inset-0 z-60 flex items-center justify-center bg-[rgb(34_24_42/40%)] p-4" @click.self="showBlockModal = false">
    <section class="w-full max-w-xl rounded-md border border-[#e6e0eb] bg-white text-[#22182a] shadow-[0_18px_55px_rgb(34_24_42/22%)]" role="dialog" aria-modal="true" aria-labelledby="chart-block-title">
      <header class="flex items-start justify-between gap-3 border-b border-[#e6e0eb] px-5 py-4"><div><h2 id="chart-block-title" class="text-xl font-bold text-[#35004b]">Block a room</h2><p class="mt-1 text-sm text-[#675e70]">Take a room off sale for house use, out of order, or out of service.</p></div><button class="rounded-sm p-1 text-[#675e70] hover:bg-[#f6f4f8]" aria-label="Close" @click="showBlockModal = false"><X :size="18" /></button></header>
      <div class="grid gap-4 px-5 py-4 sm:grid-cols-2">
        <label class="text-sm font-semibold text-[#675e70]">Room<select v-model.number="blockDraft.roomId" class="mt-1.5 block h-10 w-full rounded-sm border border-[#e6e0eb] bg-white px-3 font-normal text-[#22182a]"><option :value="''">Choose a room</option><option v-for="room in propertyRooms" :key="room.id || room.number" :value="room.id">{{ room.number }}, {{ room.type }}</option></select></label>
        <label class="text-sm font-semibold text-[#675e70]">Block as<select v-model="blockDraft.kind" class="mt-1.5 block h-10 w-full rounded-sm border border-[#e6e0eb] bg-white px-3 font-normal text-[#22182a]"><option value="House use">House use (HU)</option><option value="Out of order">Out of order (OO)</option><option value="Out of service">Out of service (OOS)</option></select></label>
        <label class="text-sm font-semibold text-[#675e70]">From<input v-model="blockDraft.startsOn" type="date" class="mt-1.5 block h-10 w-full rounded-sm border border-[#e6e0eb] px-3 font-normal text-[#22182a]" /></label>
        <label class="text-sm font-semibold text-[#675e70]">Through<input v-model="blockDraft.endsOn" type="date" :min="blockDraft.startsOn" class="mt-1.5 block h-10 w-full rounded-sm border border-[#e6e0eb] px-3 font-normal text-[#22182a]" /></label>
        <label class="text-sm font-semibold text-[#675e70] sm:col-span-2">Reason<input v-model="blockDraft.reason" maxlength="200" class="mt-1.5 block h-10 w-full rounded-sm border border-[#e6e0eb] px-3 font-normal text-[#22182a]" placeholder="For example: aircon repair, staff use" /></label>
        <p v-if="blockError" role="alert" class="text-sm text-[#8c1450] sm:col-span-2">{{ blockError }}</p>
      </div>
      <footer class="flex justify-end gap-2 border-t border-[#e6e0eb] px-5 py-3.5"><button class="h-10 rounded-sm border border-[#e6e0eb] px-4 text-sm font-medium hover:bg-[#f6f4f8]" @click="showBlockModal = false">Cancel</button><button class="h-10 rounded-sm bg-[#35004b] px-4 text-sm font-semibold text-white hover:bg-[#4a0a66] disabled:opacity-50" :disabled="blockSaving" @click="saveChartBlock">{{ blockSaving ? 'Blocking…' : 'Block room' }}</button></footer>
    </section>
  </div>

  <div v-if="showCreate" class="fixed inset-0 z-60 flex items-center justify-center overflow-y-auto bg-[rgb(34_24_42/40%)] p-4" @click.self="showCreate = false">
    <section class="flex w-[min(100%,700px)] max-h-[calc(100vh-32px)] flex-col overflow-hidden border border-[#e6e0eb] rounded-[9px] bg-white shadow-[0_18px_55px_rgb(34_24_42/22%)]" role="dialog" aria-modal="true" aria-labelledby="reservation-form-title">
      <div class="flex items-start justify-between border-b border-[#e6e0eb] px-5 py-4 sm:px-6">
        <div><p class="text-sm leading-[1.4] font-medium text-[#675e70]">Front office · Bookings</p><h2 id="reservation-form-title" class="mt-1 text-2xl font-bold tracking-[-0.02em] text-[#35004b]">{{ bookingKind === 'Walk-in' ? 'Check in a walk-in' : bookingKind === 'Group booking' ? 'Create group booking' : 'New reservation' }}</h2></div>
        <button class="rounded-sm p-1.5 text-[#675e70] hover:bg-[#f6f4f8]" aria-label="Close dialog" @click="showCreate = false"><X :size="17" /></button>
      </div>
      <div class="overflow-y-auto px-5 py-4 sm:px-6">
        <div class="flex flex-wrap gap-2">
          <button v-for="kind in ['Reservation', 'Walk-in', 'Group booking'] as const" :key="kind" class="border rounded-[5px] p-[7px_10px] text-xs hover:border-[#cbbfd6]" :class="bookingKind === kind ? 'border-[#35004b] bg-[#f1e9f5] text-[#35004b] font-semibold' : 'border-[#e6e0eb] bg-white text-[#675e70]'" @click="bookingKind = kind">{{ kind }}</button>
        </div>
        <div class="mt-5 flex flex-col gap-3 rounded-sm border border-[#e6e0eb] bg-[#f6f4f8] p-3 sm:flex-row sm:items-center sm:justify-between">
          <div><p class="text-xs font-semibold text-[#675e70]">Billing</p><p class="mt-0.5 text-xs text-[#8a8191]">{{ companyPayer ? 'One payer will cover every guest in this booking.' : 'Personal accounts are Cash Basis by default; each reservation is billed to its guest.' }}</p></div>
          <label class="flex cursor-pointer items-center gap-2 text-xs font-medium text-[#675e70]"><input v-model="companyPayer" type="checkbox" class="accent-[#35004b]" /> Bill all to one company</label>
        </div>
        <label v-if="companyPayer" class="block text-sm font-semibold text-[#675e70] mt-3"><Building2 :size="13" class="mr-1 inline" /> Company / payer name<input v-model="payerName" class="mt-1.5 block h-10 w-full border border-[#e6e0eb] rounded-sm bg-white px-2.5 text-sm font-normal text-[#22182a] focus:border-cthm-plum focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" placeholder="Company name or payer" /></label>
        <label class="block text-sm font-semibold text-[#675e70] mt-4">Booking purpose<select v-model="purpose" class="mt-1.5 block h-10 w-full border border-[#e6e0eb] rounded-sm bg-white px-2.5 text-sm font-normal text-[#22182a] focus:border-cthm-plum focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none"><option>Leisure</option><option>Business</option><option>Group</option></select></label>
        <label class="block text-sm font-semibold text-[#675e70] mt-4">Special requests<textarea v-model="bookingSpecialRequests" rows="2" maxlength="1000" class="mt-1.5 block w-full border border-[#e6e0eb] rounded-sm bg-white px-2.5 text-sm font-normal text-[#22182a] focus:border-cthm-plum focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none h-auto py-2" placeholder="Cot, twin beds, late arrival, dietary needs…" /></label>

        <section class="mt-4 rounded-sm border border-[#eadfce] bg-[#fffdf8] p-3">
          <label class="flex cursor-pointer items-center gap-2 text-xs font-semibold text-[#775624]"><input v-model="bookingVip" type="checkbox" class="accent-[#9b6c1e]" /> VIP guest · pre-register guest</label>
          <div v-if="bookingVip" class="mt-3 grid gap-3 border-t border-[#eee5d7] pt-3 sm:grid-cols-2">
            <p class="sm:col-span-2 text-xs text-[#8c7b62]">The VIP guest’s name, company, arrival and departure dates will be sent with the setup requests.</p>
            <label class="block text-sm font-semibold text-[#675e70]">Housekeeping setup instructions<textarea v-model="vipHousekeepingNotes" class="mt-1.5 block h-10 w-full border border-[#e6e0eb] rounded-sm bg-white px-2.5 text-sm font-normal text-[#22182a] focus:border-cthm-plum focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none min-h-16 py-2" placeholder="VIP amenities, room setup, or special instructions" /></label>
            <fieldset class="rounded-sm border border-[#e6e0eb] bg-white p-3"><legend class="px-1 text-xs font-medium text-[#675e70]">Complimentary order request</legend><label v-for="item in ['Fruit basket', 'Flower arrangement', 'VIP welcome amenity', 'Other amenity']" :key="item" class="flex items-center gap-2 py-1 text-xs text-[#675e70]"><input v-model="vipComplimentaryItems" type="checkbox" :value="item" class="accent-[#35004b]" /> {{ item }}</label></fieldset>
            <label class="block text-sm font-semibold text-[#675e70] sm:col-span-2">Order notes / other amenity<textarea v-model="vipOrderNotes" class="mt-1.5 block h-10 w-full border border-[#e6e0eb] rounded-sm bg-white px-2.5 text-sm font-normal text-[#22182a] focus:border-cthm-plum focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none min-h-14 py-2" placeholder="Specify the other amenity, delivery timing, or complimentary order notes" /></label>
          </div>
        </section>

        <section v-if="bookingKind !== 'Walk-in'" class="mt-4 rounded-sm border border-[#e6e0eb] bg-[#f6f4f8] p-3">
          <div class="flex flex-wrap items-start justify-between gap-3"><div><h3 class="text-xs font-semibold text-[#675e70]">Payment at booking</h3><p class="mt-0.5 text-xs text-[#8a8191]">Booking total including tax: {{ peso(bookingTotal) }}. Choose the option required by the rate policy.</p></div><span class="text-xs font-semibold text-[#675e70]">Balance due later: {{ peso(Math.max(0, bookingTotal - (bookingPaymentMode === 'Full payment' ? bookingTotal : bookingPaymentMode === 'Deposit' ? Number(bookingDepositAmount) || 0 : 0))) }}</span></div>
          <div class="mt-3 grid gap-2 sm:grid-cols-3">
            <label class="flex cursor-pointer items-center gap-2 rounded-sm border border-[#e6e0eb] bg-white px-3 py-2 text-xs text-[#675e70]"><input v-model="bookingPaymentMode" type="radio" value="Pay later" class="accent-[#35004b]" /> Pay later</label>
            <label class="flex cursor-pointer items-center gap-2 rounded-sm border border-[#e6e0eb] bg-white px-3 py-2 text-xs text-[#675e70]"><input v-model="bookingPaymentMode" type="radio" value="Deposit" class="accent-[#35004b]" /> Take a deposit</label>
            <label class="flex cursor-pointer items-center gap-2 rounded-sm border border-[#e6e0eb] bg-white px-3 py-2 text-xs text-[#675e70]"><input v-model="bookingPaymentMode" type="radio" value="Full payment" class="accent-[#35004b]" /> Pay in full</label>
          </div>
          <div v-if="bookingPaymentMode !== 'Pay later'" class="mt-3 grid gap-3 sm:grid-cols-2">
            <label v-if="bookingPaymentMode === 'Deposit'" class="block text-sm font-semibold text-[#675e70]">Deposit amount<input v-model="bookingDepositAmount" class="mt-1.5 block h-10 w-full border border-[#e6e0eb] rounded-sm bg-white px-2.5 text-sm font-normal text-[#22182a] focus:border-cthm-plum focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" type="number" min="0.01" :max="bookingTotal" step="0.01" placeholder="Enter deposit amount" /></label>
            <label class="block text-sm font-semibold text-[#675e70]">Payment method<select v-model="bookingPaymentMethod" class="mt-1.5 block h-10 w-full border border-[#e6e0eb] rounded-sm bg-white px-2.5 text-sm font-normal text-[#22182a] focus:border-cthm-plum focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none"><option>Cash</option><option>Card</option><option>Bank transfer</option><option>Mobile money</option></select></label>
          </div>
          <p class="mt-2 text-xs text-[#8a8191]">Recorded payments are allocated across the guests’ room folios. Card selection records the payment; it does not charge a card terminal.</p>
        </section>

        <div class="mt-5 flex items-center justify-between"><div><h3 class="text-xs font-semibold text-[#22182a]">Guests &amp; room types</h3><p class="mt-0.5 text-xs text-[#8a8191]">Book room type inventory now. Assign a specific room here or later at check-in.</p></div><button v-if="bookingKind === 'Group booking'" class="inline-flex items-center gap-1.25 border border-[#e6e0eb] rounded-sm bg-white p-[6px_8px] text-[#35004b] text-xs font-semibold hover:bg-[#f6f4f8]" @click="addGuest"><UserRoundPlus :size="13" /> Add guest</button></div>
        <div class="mt-3 space-y-3">
          <section v-for="(draft, index) in guestDrafts" :key="index" class="border border-[#e6e0eb] rounded-md bg-white p-3">
            <div class="mb-3 flex items-center justify-between"><span class="text-xs font-semibold text-[#675e70]">{{ bookingKind === 'Group booking' ? `Guest ${index + 1}` : 'Guest' }}</span><button v-if="bookingKind === 'Group booking' && guestDrafts.length > 2" class="text-xs text-[#8c1450] hover:underline" @click="guestDrafts.splice(index, 1)">Remove</button></div>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
              <label class="block text-sm font-semibold text-[#675e70]">First name<input v-model="draft.firstName" class="mt-1.5 block h-10 w-full border border-[#e6e0eb] rounded-sm bg-white px-2.5 text-sm font-normal text-[#22182a] focus:border-cthm-plum focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" autocomplete="given-name" placeholder="First name" /></label>
              <label class="block text-sm font-semibold text-[#675e70]">Last name<input v-model="draft.lastName" class="mt-1.5 block h-10 w-full border border-[#e6e0eb] rounded-sm bg-white px-2.5 text-sm font-normal text-[#22182a] focus:border-cthm-plum focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" autocomplete="family-name" placeholder="Last name" /></label>
              <label class="block text-sm font-semibold text-[#675e70]">Room type<select v-model="draft.roomType" class="mt-1.5 block h-10 w-full border border-[#e6e0eb] rounded-sm bg-white px-2.5 text-sm font-normal text-[#22182a] focus:border-cthm-plum focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" @change="draft.room = 'Unassigned'"><option v-for="roomType in roomTypes" :key="roomType" :value="roomType">{{ roomType }} · {{ roomTypeAvailability(roomType, draft.checkIn, draft.checkOut, undefined, guestDrafts.slice(0, index)) }} available</option></select></label>
              <div class="sm:col-span-2">
                <span class="block text-sm font-semibold text-[#675e70]">Room assignment</span>
                <div class="mt-1.5 flex flex-wrap gap-2" role="group" aria-label="Room assignment">
                  <button v-for="choice in assignmentChoices" :key="choice.value" type="button" :disabled="!ruleFor(draft).allowedNow.includes(choice.value)" :title="ruleFor(draft).allowedNow.includes(choice.value) ? undefined : assignmentDisabledTitle(choice.value)" :aria-pressed="draft.assignment === choice.value" class="inline-flex items-center gap-2 border rounded-[5px] p-[7px_10px] text-xs hover:border-[#cbbfd6] disabled:cursor-not-allowed disabled:opacity-50 disabled:hover:border-[#e6e0eb]" :class="draft.assignment === choice.value ? 'border-[#35004b] bg-[#f1e9f5] text-[#35004b] font-semibold' : 'border-[#e6e0eb] bg-white text-[#675e70]'" @click="chooseAssignment(draft, choice.value)">{{ choice.label }}<span v-if="ruleFor(draft).recommended === choice.value" class="rounded-sm bg-[#f1e9f5] px-1 text-xs font-semibold text-[#35004b]">Recommended</span></button>
                </div>
                <p v-if="!ruleFor(draft).allowedNow.includes(ruleFor(draft).recommended)" class="mt-1.5 text-xs text-[#8a8191]">{{ ruleFor(draft).kind }}: {{ assignmentLabel(ruleFor(draft).recommended) }} recommended. Assign it from the Desk before arrival.</p>
              </div>
              <label v-if="draft.assignment === 'Manual'" class="block text-sm font-semibold text-[#675e70] sm:col-span-2">Room<select v-model="draft.room" class="mt-1.5 block h-10 w-full border border-[#e6e0eb] rounded-sm bg-white px-2.5 text-sm font-normal text-[#22182a] focus:border-cthm-plum focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none"><option value="Unassigned" disabled>Choose a room</option><option v-for="room in roomOptionsForDraft(draft, index)" :key="room" :value="room">Room {{ room }}</option></select></label>
              <template v-if="draft.assignment === 'Automatic'">
                <label class="block text-sm font-semibold text-[#675e70]">Preferred building (optional)<select v-model="draft.preferredBuilding" class="mt-1.5 block h-10 w-full border border-[#e6e0eb] rounded-sm bg-white px-2.5 text-sm font-normal text-[#22182a] focus:border-cthm-plum focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none"><option value="">No preference</option><option v-for="building in buildingOptions" :key="building" :value="building">{{ building }}</option></select></label>
                <label class="block text-sm font-semibold text-[#675e70]">Preferred floor (optional)<input v-model.number="draft.preferredFloor" type="number" min="0" step="1" class="mt-1.5 block h-10 w-full border border-[#e6e0eb] rounded-sm bg-white px-2.5 text-sm font-normal text-[#22182a] focus:border-cthm-plum focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" placeholder="No preference" /></label>
              </template>
              <label class="block text-sm font-semibold text-[#675e70]">Check-in date<input v-model="draft.checkIn" type="date" class="mt-1.5 block h-10 w-full border border-[#e6e0eb] rounded-sm bg-white px-2.5 text-sm font-normal text-[#22182a] focus:border-cthm-plum focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" /></label>
              <label class="block text-sm font-semibold text-[#675e70]">Expected arrival time<input v-model="draft.arrivalTime" type="time" class="mt-1.5 block h-10 w-full border border-[#e6e0eb] rounded-sm bg-white px-2.5 text-sm font-normal text-[#22182a] focus:border-cthm-plum focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" /></label>
              <label class="block text-sm font-semibold text-[#675e70]">Check-out<input v-model="draft.checkOut" type="date" class="mt-1.5 block h-10 w-full border border-[#e6e0eb] rounded-sm bg-white px-2.5 text-sm font-normal text-[#22182a] focus:border-cthm-plum focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" /></label>
              <label class="block text-sm font-semibold text-[#675e70] sm:col-span-2">Nightly rate<input v-model.number="draft.rate" type="number" min="0" step="0.01" class="mt-1.5 block h-10 w-full border border-[#e6e0eb] rounded-sm bg-white px-2.5 text-sm font-normal text-[#22182a] focus:border-cthm-plum focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" /></label>
            </div>
          </section>
        </div>
        <p v-if="formError" class="mt-3 flex items-center gap-1.5 text-xs text-[#8c1450]"><CircleAlert :size="13" />{{ formError }}</p>
      </div>
      <div class="flex justify-between gap-2 border-t border-[#e6e0eb] px-5 py-4 sm:px-6">
        <p class="self-center text-xs text-[#8a8191]">{{ guestDrafts.length }} room{{ guestDrafts.length === 1 ? '' : 's' }} · {{ guestDrafts.filter((guest) => guest.room === 'Unassigned').length }} to assign later · {{ companyPayer ? payerName || 'Company payer' : 'Guest billing' }}</p>
        <div class="flex gap-2"><button class="inline-flex min-h-9.5 items-center justify-center gap-1.5 border border-[#e6e0eb] rounded-sm bg-white px-3.5 text-sm font-medium text-[#22182a] hover:bg-[#f7f5f9]" @click="showCreate = false">Cancel</button><button class="inline-flex min-h-9.5 items-center justify-center gap-1.5 border border-cthm-plum rounded-sm bg-cthm-plum px-3.5 text-sm font-semibold text-white hover:bg-[#4a0a66] in-data-shell:border-cthm-plum in-data-shell:bg-cthm-plum in-data-shell:text-white in-data-shell:hover:border-[#4a0a66] in-data-shell:hover:bg-[#4a0a66]" @click="createReservation"><Check :size="14" /> {{ bookingKind === 'Walk-in' ? 'Check in' : 'Save booking' }}</button></div>
      </div>
    </section>
  </div>

  <div v-if="detailDraft" class="fixed inset-0 z-40 flex items-center justify-center bg-[rgb(34_24_42/40%)] p-4" @click.self="detailDraft = null">
    <section class="flex max-h-[calc(100vh-32px)] w-full max-w-[1120px] flex-col overflow-hidden rounded-[10px] bg-white text-[#22182a] shadow-[0_24px_64px_rgb(34_24_42/26%)]" role="dialog" aria-modal="true" aria-labelledby="reservation-detail-title">
      <!-- Who and when: the guest, the booking, and the stay drawn as the strip it is on the chart. -->
      <header class="shrink-0 px-6 pt-5 pb-4">
        <div class="flex items-start justify-between gap-4">
          <div class="min-w-0">
            <p class="flex flex-wrap items-center gap-2 text-sm text-[#675e70]"><span class="tabular-nums">Booking {{ detailDraft.id }}</span><span class="rounded-[999px] px-2.5 py-[2px] text-xs font-semibold" :class="detailStatus.pill">{{ detailStatus.label }}</span></p>
            <h2 id="reservation-detail-title" class="mt-1 truncate text-[28px] leading-tight font-bold tracking-[-0.02em] text-[#35004b]">{{ detailDraft.guest }}</h2>
          </div>
          <button class="-mt-1 -mr-2 rounded-sm p-2 text-[#675e70] hover:bg-[#f6f4f8] hover:text-[#22182a]" aria-label="Close reservation details" @click="detailDraft = null"><X :size="18" /></button>
        </div>

        <div class="mt-4 flex flex-wrap items-end gap-x-8 gap-y-4">
          <div class="flex min-w-0 flex-1 basis-[420px] items-center gap-4" :aria-label="`Stay ${stayRange(detailDraft)}, ${detailNights} ${detailNights === 1 ? 'night' : 'nights'}`" role="img">
            <p class="shrink-0 leading-tight"><span class="block text-xs text-[#675e70]">{{ stripDay(detailDraft.checkIn).weekday }}</span><b class="text-base tabular-nums">{{ stripDay(detailDraft.checkIn).day }}</b></p>
            <div class="min-w-[120px] flex-1">
              <p class="mb-1.5 text-center text-xs text-[#675e70] tabular-nums">{{ detailNights }} {{ detailNights === 1 ? 'night' : 'nights' }}<template v-if="detailDraft.arrivalTime">, arriving {{ formatTime(detailDraft.arrivalTime) }}</template></p>
              <div class="flex h-2.5 gap-[3px]"><span v-for="night in detailNightSegments" :key="night" class="flex-1 first:rounded-l-full last:rounded-r-full" :style="{ background: detailStatus.bar }" /></div>
            </div>
            <p class="shrink-0 text-right leading-tight"><span class="block text-xs text-[#675e70]">{{ stripDay(detailDraft.checkOut).weekday }}</span><b class="text-base tabular-nums">{{ stripDay(detailDraft.checkOut).day }}</b></p>
          </div>
          <dl class="flex flex-wrap gap-x-7 gap-y-2 text-sm [&_dt]:text-xs [&_dt]:text-[#675e70] [&_dd]:font-semibold">
            <div><dt>Room</dt><dd class="tabular-nums">{{ detailDraft.room === 'Unassigned' ? 'Not assigned' : detailDraft.room }}<span class="font-normal text-[#675e70]">, {{ reservationRoomType(detailDraft) }}</span></dd></div>
            <div><dt>Guests</dt><dd class="tabular-nums">{{ detailDraft.guestCount ?? 1 }}</dd></div>
            <div v-if="detailFolio"><dt>Folio balance</dt><dd class="tabular-nums" :class="detailFolio.balance > 0.005 ? 'text-[#9c2f45]' : 'text-[#2f6e4f]'">{{ detailFolio.balance > 0.005 ? peso(detailFolio.balance) : 'Settled' }}<span v-if="detailFolio.owing.length === 1 && detailFolio.owing[0]?.window === 'B'" class="font-normal text-[#675e70]">, owed by {{ detailFolio.owing[0]?.payer }}</span></dd></div>
          </dl>
        </div>
      </header>

      <nav class="flex shrink-0 gap-6 overflow-x-auto border-y border-[#e6e0eb] bg-[#faf8fb] px-6" aria-label="Booking details">
        <button v-for="tab in (['Reservation', 'Billing', 'Guest', 'History'] as const)" :key="tab" type="button" class="-mb-px inline-flex items-center gap-2 border-b-2 py-3 text-sm whitespace-nowrap" :class="detailTab === tab ? 'border-[#35004b] font-semibold text-[#35004b]' : 'border-transparent text-[#675e70] hover:text-[#22182a]'" :aria-current="detailTab === tab ? 'page' : undefined" @click="detailTab = tab">{{ tab === 'History' ? 'History and changes' : tab === 'Billing' ? 'Folio' : tab }}<span v-if="tab === 'Billing' && detailFolio && detailFolio.balance > 0.005" class="rounded-[999px] bg-[#fbe7ea] px-2 text-xs font-semibold text-[#9c2f45] tabular-nums">{{ peso(detailFolio.balance) }}</span></button>
      </nav>

      <div class="min-h-0 flex-1 overflow-y-auto px-6 py-6">
        <div v-if="detailTab === 'Reservation'" class="grid gap-8 lg:grid-cols-[minmax(0,1fr)_300px]">
          <div class="space-y-8">
            <fieldset>
              <legend class="mb-3 text-sm font-semibold text-[#35004b]">Dates</legend>
              <div class="grid gap-4 sm:grid-cols-3">
                <label :class="detailLabel">Arrival<input v-model="detailDraft.checkIn" :class="detailField" type="date" /></label>
                <label :class="detailLabel">Departure<input v-model="detailDraft.checkOut" :class="detailField" type="date" :min="detailDraft.checkIn" /></label>
                <label :class="detailLabel">Expected arrival time<input v-model="detailDraft.arrivalTime" :class="detailField" type="time" /></label>
              </div>
            </fieldset>
            <fieldset>
              <legend class="mb-3 text-sm font-semibold text-[#35004b]">Room and rate</legend>
              <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-[1.3fr_1.3fr_0.7fr_1fr]">
                <label :class="detailLabel">Room type<select v-model="detailDraft.roomType" :class="detailField" @change="detailDraft.room = 'Unassigned'"><option v-for="roomType in roomTypes" :key="roomType" :value="roomType">{{ roomType }}</option></select></label>
                <label :class="detailLabel">Room<select v-model="detailDraft.room" :class="detailField"><option value="Unassigned">Assign later</option><option v-for="room in compatibleRooms(reservationRoomType(detailDraft), detailDraft.checkIn, detailDraft.checkOut, detailDraft.id, detailDraft.room)" :key="room" :value="room">Room {{ room }}</option></select></label>
                <label :class="detailLabel">Guests<input v-model.number="detailDraft.guestCount" :class="detailField" type="number" min="1" /></label>
                <label :class="detailLabel">Rate per night (₱)<input v-model.number="detailDraft.rate" :class="detailField" type="number" min="0" step="0.01" /></label>
              </div>
            </fieldset>
            <fieldset>
              <legend class="mb-3 text-sm font-semibold text-[#35004b]">Status</legend>
              <label :class="[detailLabel, 'sm:max-w-[calc(50%-8px)]']">Reservation status<select v-model="detailDraft.status" :class="detailField"><option v-for="status in ['Pending', 'Confirmed', 'In house', 'Checked out', 'Cancelled', 'No show']" :key="status" :value="status">{{ status === 'Pending' ? 'Tentative' : status }}</option></select></label>
            </fieldset>
          </div>

          <aside class="h-fit rounded-md bg-[#f7f5f9] p-5 text-sm">
            <h3 class="font-semibold">Rate estimate</h3>
            <p class="mt-0.5 text-xs text-[#675e70]">From the booked rate. The folio has the posted charges.</p>
            <dl class="mt-4 space-y-2 tabular-nums [&_div]:flex [&_div]:items-center [&_div]:justify-between [&_div]:gap-3 [&_dt]:text-[#675e70]">
              <div><dt>{{ detailNights }} {{ detailNights === 1 ? 'night' : 'nights' }} × {{ peso(Number(detailDraft.rate || 0)) }}</dt><dd>{{ peso(detailNights * Number(detailDraft.rate || 0)) }}</dd></div>
              <div><dt><label for="detail-extras">Extra charges</label></dt><dd><input id="detail-extras" v-model.number="detailDraft.otherCharges" class="h-8 w-28 rounded-sm border border-[#ddd5e4] bg-white px-2 text-right text-sm focus:border-[#35004b] focus:outline-none" type="number" min="0" step="0.01" /></dd></div>
              <div class="border-t border-[#e6e0eb] pt-2"><dt>Subtotal</dt><dd>{{ peso(detailSubtotal) }}</dd></div>
              <div><dt>VAT ({{ Math.round(VAT_RATE * 100) }}%)</dt><dd>{{ peso(detailTax) }}</dd></div>
              <div class="font-semibold"><dt class="text-[#22182a]!">Total</dt><dd>{{ peso(detailTotal) }}</dd></div>
              <div><dt>Paid</dt><dd>{{ peso(detailPaid) }}</dd></div>
              <div class="border-t border-[#e6e0eb] pt-2 text-base font-semibold text-[#35004b]"><dt class="text-[#35004b]!">Still to pay</dt><dd>{{ peso(detailDue) }}</dd></div>
            </dl>
            <button type="button" class="mt-5 inline-flex h-10 w-full items-center justify-center rounded-sm border border-[#35004b] bg-white text-sm font-semibold text-[#35004b] hover:bg-[#f1e9f5]" @click="detailTab = 'Billing'">Open folio</button>
          </aside>
        </div>

        <!-- The guest folio: charges and payments per billing window, with the cashier's actions. -->
        <div v-else-if="detailTab === 'Billing'">
          <p v-if="folioNotice" role="status" class="mb-3 rounded-sm bg-[#e7f3ec] px-3 py-2 text-sm text-[#2f6e4f]">{{ folioNotice }}</p>
          <FolioDesk v-if="detailDraft?.apiId" :stay-id="detailDraft.apiId" @notice="showFolioNotice" />
          <p v-else class="text-sm text-[#675e70]">This booking has no folio yet.</p>
        </div>

        <section v-else-if="detailTab === 'Guest'" class="rounded-sm border border-[#e6e0eb] bg-white p-4 sm:p-5">
          <h3 class="text-sm font-semibold text-[#35004b]">Guest info</h3>
          <div class="mt-4 grid gap-3 sm:grid-cols-2">
            <div class="grid gap-3 sm:grid-cols-2"><label class="block text-sm font-semibold text-[#675e70]">Title<select v-model="detailDraft.guestTitle" class="mt-1.5 block h-10 w-full border border-[#e6e0eb] rounded-sm bg-white px-2.5 text-sm font-normal text-[#22182a] focus:border-cthm-plum focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none"><option value="">None</option><option>Mr.</option><option>Ms.</option><option>Mrs.</option><option>Dr.</option><option>Engr.</option><option>Atty.</option></select></label><label class="block text-sm font-semibold text-[#675e70]">First name<input v-model="detailDraft.firstName" class="mt-1.5 block h-10 w-full border border-[#e6e0eb] rounded-sm bg-white px-2.5 text-sm font-normal text-[#22182a] focus:border-cthm-plum focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" autocomplete="given-name" /></label><label class="block text-sm font-semibold text-[#675e70]">Middle name<input v-model="detailDraft.guestMiddleName" class="mt-1.5 block h-10 w-full border border-[#e6e0eb] rounded-sm bg-white px-2.5 text-sm font-normal text-[#22182a] focus:border-cthm-plum focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" autocomplete="additional-name" /></label><label class="block text-sm font-semibold text-[#675e70]">Last name<input v-model="detailDraft.lastName" class="mt-1.5 block h-10 w-full border border-[#e6e0eb] rounded-sm bg-white px-2.5 text-sm font-normal text-[#22182a] focus:border-cthm-plum focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" autocomplete="family-name" /></label></div>
            <label class="block text-sm font-semibold text-[#675e70]">Email address<input v-model="detailDraft.guestEmail" class="mt-1.5 block h-10 w-full border border-[#e6e0eb] rounded-sm bg-white px-2.5 text-sm font-normal text-[#22182a] focus:border-cthm-plum focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" type="email" autocomplete="email" /></label>
            <label class="block text-sm font-semibold text-[#675e70]">Phone number<input v-model="detailDraft.guestPhone" class="mt-1.5 block h-10 w-full border border-[#e6e0eb] rounded-sm bg-white px-2.5 text-sm font-normal text-[#22182a] focus:border-cthm-plum focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" type="tel" autocomplete="tel" /></label>
            <label class="block text-sm font-semibold text-[#675e70]">Billing person<input v-model="detailDraft.billingPerson" class="mt-1.5 block h-10 w-full border border-[#e6e0eb] rounded-sm bg-white px-2.5 text-sm font-normal text-[#22182a] focus:border-cthm-plum focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" /></label>
            <label class="block text-sm font-semibold text-[#675e70]">Billing type<select v-model="detailDraft.billingType" class="mt-1.5 block h-10 w-full border border-[#e6e0eb] rounded-sm bg-white px-2.5 text-sm font-normal text-[#22182a] focus:border-cthm-plum focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none"><option>Guest</option><option>Company</option><option>Third party</option></select></label>
            <label class="block text-sm font-semibold text-[#675e70]">Booking purpose<select v-model="detailDraft.purpose" class="mt-1.5 block h-10 w-full border border-[#e6e0eb] rounded-sm bg-white px-2.5 text-sm font-normal text-[#22182a] focus:border-cthm-plum focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none"><option>Leisure</option><option>Business</option><option>Group</option></select></label>
            <label class="block text-sm font-semibold text-[#675e70] sm:col-span-2">Home address<input v-model="detailDraft.guestAddress" :class="cardInput" autocomplete="street-address" /></label>
            <section class="sm:col-span-2 rounded-sm border border-[#e2dcef] bg-[#fbfaff] p-3">
              <h4 class="text-xs font-semibold text-[#513774]">Reservation card</h4>
              <div class="mt-2 grid gap-3 sm:grid-cols-2">
                <label class="block text-sm font-semibold text-[#675e70]">Guest type<select v-model="detailDraft.guestType" :class="cardInput"><option :value="undefined">Not set</option><option v-for="type in GUEST_TYPES" :key="type">{{ type }}</option></select></label>
                <p class="self-end pb-2 text-xs text-[#6f6878]">Received via <b>{{ detailDraft.bookingSource || '—' }}</b> · entered by <b>{{ detailDraft.enteredBy || '—' }}</b></p>
                <label class="block text-sm font-semibold text-[#675e70]">Booked by<input v-model="detailDraft.bookerName" :class="cardInput" placeholder="Person who made the booking" /></label>
                <label class="block text-sm font-semibold text-[#675e70]">Booker's contact number<input v-model="detailDraft.bookerPhone" :class="cardInput" type="tel" /></label>
                <label class="block text-sm font-semibold text-[#675e70]">Transport<select v-model="detailDraft.transportMode" :class="cardInput"><option value="">Not given</option><option v-for="mode in TRANSPORT_MODES" :key="mode">{{ mode }}</option></select></label>
                <label v-if="detailDraft.transportMode && detailDraft.transportMode !== 'Flight'" class="block text-sm font-semibold text-[#675e70] sm:col-span-2">Details<input v-model="detailDraft.transportDetails" :class="cardInput" placeholder="Bus line, plate number, or pickup point" /></label>
                <label v-if="detailDraft.transportMode === 'Flight'" class="block text-sm font-semibold text-[#675e70]">Flight number<input v-model="detailDraft.flightNumber" :class="cardInput" placeholder="e.g. PR 103" /></label>
                <label v-if="detailDraft.transportMode === 'Flight'" class="block text-sm font-semibold text-[#675e70]">Flight origin<input v-model="detailDraft.flightOrigin" :class="cardInput" placeholder="Arriving from" /></label>
                <GuaranteeField id-prefix="panel" :guarantee="detailDraft.paymentGuarantee ?? 'Not required'" :guaranteed-by="detailDraft.guaranteedBy ?? ''" :account-number="detailDraft.guaranteeAccountNumber ?? ''" :reference="detailDraft.paymentGuaranteeReference ?? ''" :input-class="cardInput" @update:guarantee="detailDraft.paymentGuarantee = $event" @update:guaranteed-by="detailDraft.guaranteedBy = $event || undefined" @update:account-number="detailDraft.guaranteeAccountNumber = $event" @update:reference="detailDraft.paymentGuaranteeReference = $event" />
                <p v-if="detailDraft.bookingDiscount?.amount" class="sm:col-span-2 text-xs text-[#6f6878]">Discount agreed at booking: <b>{{ peso(detailDraft.bookingDiscount.amount) }}</b><span v-if="detailDraft.bookingDiscount.reason"> · {{ detailDraft.bookingDiscount.reason }}</span> (already in the rate)</p>
              </div>
            </section>
            <section class="sm:col-span-2 rounded-sm border border-[#eadfce] bg-[#fffdf8] p-3">
              <h4 class="text-xs font-semibold text-[#775624]">Account signing controls</h4>
              <div class="mt-2 flex flex-wrap gap-4">
                <label class="flex cursor-pointer items-center gap-2 text-xs text-[#66583f]"><input v-model="detailDraft.cashBasis" type="checkbox" class="accent-[#9b6c1e]" /> Cash basis · Personal Account (PA)</label>
                <label class="flex cursor-pointer items-center gap-2 text-xs text-[#66583f]"><input v-model="detailDraft.signingPrivilege" type="checkbox" class="accent-[#35004b]" /> Sponsor authorized this guest to sign</label>
              </div>
              <p class="mt-1.5 text-xs text-[#8a7c65]">Cash-basis guests need a separate signing deposit for outlet charges. Company billing only allows signing when the account guarantee is approved.</p>
              <div v-if="detailDraft.signingPrivilege" class="mt-3 grid gap-3 border-t border-[#eee5d7] pt-3 sm:grid-cols-2">
                <label class="block text-sm font-semibold text-[#675e70]">Sponsor / authorizing person<input v-model="detailDraft.signingAuthorizationBy" class="mt-1.5 block h-10 w-full border border-[#e6e0eb] rounded-sm bg-white px-2.5 text-sm font-normal text-[#22182a] focus:border-cthm-plum focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" placeholder="Sponsor name" /></label>
                <label class="block text-sm font-semibold text-[#675e70]">Authorization reference<input v-model="detailDraft.signingAuthorizationReference" class="mt-1.5 block h-10 w-full border border-[#e6e0eb] rounded-sm bg-white px-2.5 text-sm font-normal text-[#22182a] focus:border-cthm-plum focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" placeholder="Approval code or written authorization ref." /></label>
              </div>
              <p class="mt-2 text-xs text-[#7b6b51]">Signing deposit held: {{ peso((detailDraft.cashBasisDepositBalance || 0)) }}. Take or refund it through the Front Desk.</p>
            </section>
            <label class="block text-sm font-semibold text-[#675e70] sm:col-span-2">Special requests<textarea v-model="detailDraft.specialRequests" rows="2" maxlength="1000" class="mt-1.5 block w-full border border-[#e6e0eb] rounded-sm bg-white px-2.5 text-sm font-normal text-[#22182a] focus:border-cthm-plum focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none h-auto py-2" placeholder="Cot, twin beds, late arrival, dietary needs…" /></label>
            <ReservationTraces v-if="detailDraft.apiId" class="sm:col-span-2" :reservation-id="detailDraft.apiId" />
            <div class="sm:col-span-2 rounded-sm border border-[#eadfce] bg-[#fffdf8] p-3">
              <label class="flex cursor-pointer items-center gap-2 text-xs font-semibold text-[#775624]"><input v-model="detailDraft.isVip" type="checkbox" class="accent-[#9b6c1e]" /> VIP · pre-registration required</label>
              <div v-if="detailDraft.isVip" class="mt-3 grid gap-3 border-t border-[#eee5d7] pt-3 sm:grid-cols-2">
                <label class="block text-sm font-semibold text-[#675e70]">Housekeeping setup instructions<textarea v-model="detailDraft.vipHousekeepingNotes" class="mt-1.5 block h-10 w-full border border-[#e6e0eb] rounded-sm bg-white px-2.5 text-sm font-normal text-[#22182a] focus:border-cthm-plum focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none min-h-16 py-2" placeholder="VIP amenities, room setup, or special instructions" /></label>
                <fieldset class="rounded-sm border border-[#e6e0eb] bg-white p-3"><legend class="px-1 text-xs font-medium text-[#675e70]">Complimentary order request</legend><label v-for="item in ['Fruit basket', 'Flower arrangement', 'VIP welcome amenity', 'Other amenity']" :key="item" class="flex items-center gap-2 py-1 text-xs text-[#675e70]"><input v-model="detailDraft.vipComplimentaryItems" type="checkbox" :value="item" class="accent-[#35004b]" /> {{ item }}</label></fieldset>
                <label class="block text-sm font-semibold text-[#675e70] sm:col-span-2">Order notes / other amenity<textarea v-model="detailDraft.vipOrderNotes" class="mt-1.5 block h-10 w-full border border-[#e6e0eb] rounded-sm bg-white px-2.5 text-sm font-normal text-[#22182a] focus:border-cthm-plum focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none min-h-14 py-2" placeholder="Specify the other amenity, delivery timing, or complimentary order notes" /></label>
                <p class="sm:col-span-2 text-xs text-[#8c7b62]">Saving updates the shared Housekeeping VIP preparation list and complimentary order request.</p>
              </div>
            </div>
          </div>
        </section>

        <section v-else class="rounded-sm border border-[#e6e0eb] bg-white p-4 sm:p-5">
          <h3 class="text-sm font-semibold text-[#35004b]">Reservation history</h3>
          <div class="mt-4 space-y-3 border-l border-[#e6e0eb] pl-4 text-xs text-[#675e70]">
            <p><b class="text-[#22182a]">{{ detailDraft.status }}</b> · Current reservation status</p>
            <p><b class="text-[#22182a]">{{ detailDraft.checkIn }}</b> · Scheduled arrival · {{ detailDraft.arrivalTime }}</p>
            <p><b class="text-[#22182a]">{{ detailDraft.checkOut }}</b> · Scheduled departure</p>
            <p>Received / entered by <b class="text-[#22182a]">{{ detailDraft.enteredBy || '—' }}</b> · <template v-if="detailDraft.approvedBy">Accepted by <b class="text-[#22182a]">{{ detailDraft.approvedBy }}</b><span v-if="detailDraft.approvedAt"> on <b class="text-[#22182a]">{{ formatHotelDate(detailDraft.approvedAt, { day: 'numeric', month: 'short', year: 'numeric' }) }}</b></span></template><template v-else>Accepted by <b class="text-[#22182a]">{{ detailDraft.status === 'Pending' ? 'not yet (to be confirmed)' : '—' }}</b></template></p>
          </div>
          <h4 class="mt-5 text-xs font-semibold text-[#675e70]">Changes / amendments</h4>
          <table v-if="detailDraft.amendments?.length" class="mt-2 w-full text-left text-xs text-[#675e70] [&_td]:border-t [&_td]:border-[#e6e0eb] [&_td]:py-2 [&_td]:pr-3 [&_td]:align-top [&_th]:pb-1 [&_th]:pr-3 [&_th]:font-semibold [&_th]:text-[#22182a]">
            <thead><tr><th>Change</th><th>Details</th><th>Noted by</th><th>Date</th></tr></thead>
            <tbody><tr v-for="(change, index) in detailDraft.amendments" :key="index"><td class="whitespace-nowrap">{{ change.type }}</td><td>{{ change.detail }}</td><td>{{ change.notedBy || '—' }}</td><td class="whitespace-nowrap">{{ formatHotelDate(change.notedAt, { day: 'numeric', month: 'short', year: 'numeric' }) }}</td></tr></tbody>
          </table>
          <p v-else class="mt-2 text-xs text-[#8a8191]">No changes recorded yet.</p>
        </section>

        <p v-if="detailError" class="mt-4 flex items-center gap-1.5 text-xs text-[#8c1450]"><CircleAlert :size="14" />{{ detailError }}</p>
      </div>

      <footer class="flex shrink-0 flex-wrap items-center gap-3 border-t border-[#e6e0eb] px-6 py-3.5">
        <div v-if="storedDetail" class="flex flex-wrap items-center gap-1 text-sm" role="group" aria-label="Print the saved booking">
          <Printer :size="15" class="mr-1 text-[#675e70]" aria-hidden="true" />
          <button type="button" class="rounded-sm px-2.5 py-1.5 font-medium text-[#35004b] hover:bg-[#f1e9f5]" title="Prints the saved booking. Save changes first." @click="printFor(storedDetail, 'card')">Reservation card</button>
          <template v-if="storedDetail.status !== 'Cancelled'"><button type="button" class="rounded-sm px-2.5 py-1.5 font-medium text-[#35004b] hover:bg-[#f1e9f5]" title="Prints the saved booking. Save changes first." @click="printFor(storedDetail, 'confirmation')">Confirmation</button><button type="button" class="rounded-sm px-2.5 py-1.5 font-medium text-[#35004b] hover:bg-[#f1e9f5]" title="Prints the saved booking. Save changes first." @click="printFor(storedDetail, 'voucher')">Voucher</button></template>
        </div>
        <p v-if="printError" role="alert" class="text-xs text-[#8f3b3b]">{{ printError }}</p>
        <div class="ml-auto flex flex-wrap gap-2">
          <button type="button" class="inline-flex h-10 items-center rounded-sm px-4 text-sm font-medium text-[#22182a] hover:bg-[#f7f5f9]" @click="detailDraft = null">Cancel</button>
          <button type="button" class="inline-flex h-10 items-center gap-1.5 rounded-sm border border-[#35004b] bg-white px-4 text-sm font-semibold text-[#35004b] hover:bg-[#f1e9f5]" @click="saveReservationDetails()"><Check :size="15" /> Save</button>
          <button type="button" class="inline-flex h-10 items-center rounded-sm bg-[#35004b] px-4 text-sm font-semibold text-white hover:bg-[#4a0a66]" @click="saveReservationDetails(true)">Save and close</button>
        </div>
      </footer>
    </section>
  </div>
  <GuestDocumentPrint :document="printDocument" />
</template>
