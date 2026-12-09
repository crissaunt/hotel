<script setup lang="ts">
import { peso } from '@/utils/money'
import { computed, ref, watch } from 'vue'
import { CalendarDays, ChartNoAxesCombined, Check, ChevronDown, Download, Filter, Info, Printer, RefreshCw, Search, SlidersHorizontal, StickyNote, X } from '@lucide/vue'
import { reservations, type Reservation } from '@/features/front-office/stores/reservations'
import { pettyExpenses, tillSessions } from '@/features/front-office/stores/cashier'
import { businessDate } from '@/features/front-office/stores/nightAudit'
import { api } from '@/api/frontOffice'
import { apiErrorMessage } from '@/api/http'
import type { ApiFlash } from '@/api/types'
import { chargeCategory, folioBalance, isActiveCharge, rateForNight, stayNights, windowSummaries } from '@/features/front-office/stores/folio'
import { housekeepingRooms } from '@/features/housekeeping/stores/housekeeping'
import { formatHotelDate, formatHotelTime } from '@/utils/time'

type Section = 'Front Desk' | 'Cashiering' | 'Night Audit' | 'Revenue'
type ReportKey = 'Arrivals' | 'Departures' | 'In-house' | 'Reservations' | 'Cashier payments' | 'Petty expenses' | 'Till summary' | 'Night audit checklist' | 'Revenue summary' | 'Room occupancy' | 'Manager flash report'
type ReportRow = Record<string, string | number>
const sections: Section[] = ['Front Desk', 'Cashiering', 'Night Audit', 'Revenue']
const reportsBySection: Record<Section, ReportKey[]> = {
  'Front Desk': ['Arrivals', 'Departures', 'In-house', 'Reservations'],
  Cashiering: ['Cashier payments', 'Petty expenses', 'Till summary'],
  'Night Audit': ['Night audit checklist'],
  Revenue: ['Manager flash report', 'Revenue summary', 'Room occupancy'],
}
const today = businessDate.value
const serverFlash = ref<ApiFlash | null>(null)
const flashError = ref('')
const section = ref<Section>('Front Desk')
const report = ref<ReportKey>('Arrivals')
const period = ref<'Today' | 'Specific date' | 'Date range'>('Today')
const selectedDate = ref(today)
const rangeStart = ref(today)
const rangeEnd = ref(today)
const search = ref('')
const showFilters = ref(false)
const statusFilter = ref('All statuses')
const floorFilter = ref('All floors')
const showColumns = ref(false)
const showNotes = ref(false)
const reportNote = ref('')
const savedNote = ref('')
const refreshedAt = ref(new Date())
const notice = ref('')
const visibleColumns = ref<string[]>([])

const dateBounds = computed(() => period.value === 'Today'
  ? { from: today, to: today }
  : period.value === 'Specific date'
    ? { from: selectedDate.value, to: selectedDate.value }
    : { from: rangeStart.value, to: rangeEnd.value })
const reportChoices = computed(() => reportsBySection[section.value])
const activeReservations = computed(() => reservations.value.filter((item) => item.status !== 'Cancelled' && item.status !== 'No show'))
const matchesDates = (date: string) => date >= dateBounds.value.from && date <= dateBounds.value.to
const floorOf = (room: string) => room === 'Unassigned' ? 'Unassigned' : `${room[0]}${room[0] === '1' ? 'st' : room[0] === '2' ? 'nd' : room[0] === '3' ? 'rd' : 'th'} Floor`
const floorOptions = computed(() => ['All floors', ...new Set(activeReservations.value.filter((item) => item.room !== 'Unassigned').map((item) => floorOf(item.room)))])
const selectedReservations = computed(() => activeReservations.value.filter((item) => {
  const date = report.value === 'Departures' ? item.checkOut : item.checkIn
  const matchesDate = report.value === 'In-house' ? item.status === 'In house' : report.value === 'Reservations' ? matchesDates(item.checkIn) || matchesDates(item.checkOut) : matchesDates(date)
  const query = search.value.trim().toLowerCase()
  const matchesSearch = !query || [item.id, item.guest, item.billingPerson, item.room, item.roomType || ''].some((value) => value.toLowerCase().includes(query))
  const matchesStatus = statusFilter.value === 'All statuses' || item.status === statusFilter.value
  const matchesFloor = floorFilter.value === 'All floors' || floorOf(item.room) === floorFilter.value
  return matchesDate && matchesSearch && matchesStatus && matchesFloor
}))
const rows = computed<ReportRow[]>(() => {
  if (['Arrivals', 'Departures', 'In-house', 'Reservations'].includes(report.value)) {
    return selectedReservations.value.map((item) => reservationRow(item))
  }
  if (report.value === 'Petty expenses') {
    return pettyExpenses.value.filter((item) => matchesDates(item.date) && item.status === 'Recorded' && (!search.value || [item.description, item.payee, item.category, item.id].some((value) => value.toLowerCase().includes(search.value.trim().toLowerCase())))).map((item) => ({ Date: item.date, Category: item.category, Description: item.description, Payee: item.payee, Method: item.method, Cashier: item.cashier, Amount: money(item.amount), Reference: item.reference || item.id }))
  }
  if (report.value === 'Cashier payments') {
    return reservations.value.flatMap((reservation) => (reservation.payments || []).filter((payment) => matchesDates(payment.receivedAt.slice(0, 10)) && (!search.value || [reservation.guest, reservation.id, payment.method].some((value) => value.toLowerCase().includes(search.value.trim().toLowerCase())))).map((payment) => ({ Date: payment.receivedAt.slice(0, 10), Guest: reservation.guest, Reservation: reservation.id, Method: payment.method, Amount: money(payment.amount), Room: reservation.room })))
  }
  if (report.value === 'Till summary') {
    return tillSessions.value.filter((till) => matchesDates(till.businessDate)).map((till) => ({ Date: till.businessDate, Till: till.name, Cashier: till.openedBy, Status: till.status, 'Opening float': money(till.openingAmount), 'Counted cash': till.closingAmount === undefined ? 'Open' : money(till.closingAmount) }))
  }
  if (report.value === 'Night audit checklist') {
    const checks: Array<[string, string, string]> = [
      ['Reservations reviewed', `${reservations.value.length} bookings in system`, 'Ready'],
      ['Arrivals reconciled', `${activeReservations.value.filter((item) => matchesDates(item.checkIn)).length} arrivals for period`, 'Ready'],
      ['Departures reconciled', `${activeReservations.value.filter((item) => matchesDates(item.checkOut)).length} departures for period`, 'Ready'],
      ['Open tills reviewed', `${tillSessions.value.filter((item) => item.status === 'Open').length} till(s) currently open`, tillSessions.value.some((item) => item.status === 'Open') ? 'Review' : 'Ready'],
      ['Petty expenses reviewed', `${pettyExpenses.value.filter((item) => matchesDates(item.date) && item.status === 'Recorded').length} recorded expenses`, 'Ready'],
    ]
    return checks.map(([Task, Details, Status]) => ({ Task, Details, Status }))
  }
  if (report.value === 'Manager flash report') {
    // Flash figures are computed on the server from posted folio lines (the same numbers night audit closes).
    const flash = serverFlash.value
    if (!flash) return [{ Metric: flashError.value || 'Loading the flash report…', Amount: '' }]
    const d = flash.day
    const m = flash.month_to_date
    const line = (Metric: string, dayValue: string, monthValue: string) => ({ Metric, [`Day · ${flash.date}`]: dayValue, 'Month to date': monthValue })
    const other = (period: typeof d) => Object.entries(period.revenue_by_category).filter(([category]) => !['Room', 'Food & beverage'].includes(category)).reduce((sum, [, amount]) => sum + Number(amount), 0)
    return [
      line('Rooms available to sell', String(d.rooms_available), String(m.rooms_available)),
      line('Rooms occupied (room nights)', String(d.rooms_occupied), String(m.rooms_occupied)),
      line('Occupancy', `${d.occupancy_percent.toFixed(1)}%`, `${m.occupancy_percent.toFixed(1)}%`),
      line('Room revenue', money(Number(d.room_revenue)), money(Number(m.room_revenue))),
      line('ADR · average daily rate', money(Number(d.adr)), money(Number(m.adr))),
      line('RevPAR · revenue per available room', money(Number(d.revpar)), money(Number(m.revpar))),
      line('Food & beverage revenue', money(Number(d.revenue_by_category['Food & beverage'] || 0)), money(Number(m.revenue_by_category['Food & beverage'] || 0))),
      line('Laundry, parking & other', money(other(d)), money(other(m))),
      line('No-show & cancellation fees', money(Number(d.policy_fees)), money(Number(m.policy_fees))),
      line('Departures', String(d.departures), String(m.departures)),
      line('No-shows', String(d.no_shows), String(m.no_shows)),
      line('Cancellations', String(d.cancellations), String(m.cancellations)),
      line('Guest ledger · owed by in-house guests', money(Number(flash.guest_ledger)), '—'),
      line('City ledger · owed by companies', money(Number(flash.city_ledger)), '—'),
    ]
  }
  if (report.value === 'Revenue summary') {
    const revenueReservations = activeReservations.value.filter((item) => matchesDates(item.checkIn))
    const gross = revenueReservations.reduce((sum, item) => sum + stayTotal(item), 0)
    const paid = revenueReservations.reduce((sum, item) => sum + (item.payments || []).reduce((subtotal, payment) => subtotal + payment.amount, 0), 0)
    return [{ Metric: 'Room revenue', Amount: money(revenueReservations.reduce((sum, item) => sum + nights(item) * item.rate, 0)) }, { Metric: 'Other charges', Amount: money(revenueReservations.reduce((sum, item) => sum + item.otherCharges, 0)) }, { Metric: 'Total charges', Amount: money(gross) }, { Metric: 'Payments received', Amount: money(paid) }, { Metric: 'Outstanding balance', Amount: money(Math.max(0, gross - paid)) }]
  }
  // Occupancy is counted per night, so a stay that overlaps the period counts for the nights inside it.
  const period = flashFor(dateBounds.value.from, dateBounds.value.to)
  return [{ Metric: 'Room nights available', Amount: period.available }, { Metric: 'Room nights occupied', Amount: period.occupied }, { Metric: 'Occupancy', Amount: pct(period.occupied, period.available) }, { Metric: 'Room nights unsold', Amount: period.available - period.occupied }]
})
function datesBetween(from: string, to: string) {
  const dates: string[] = []
  const cursor = new Date(`${from}T12:00:00`)
  const end = new Date(`${to}T12:00:00`)
  while (cursor <= end) { dates.push(todayKeyOf(cursor)); cursor.setDate(cursor.getDate() + 1) }
  return dates
}
function todayKeyOf(date: Date) {
  return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`
}
function pct(part: number, whole: number) { return whole ? `${(part / whole * 100).toFixed(1)}%` : '0%' }
/** Flash figures for a date range, counted night by night the way hotels report. */
function flashFor(from: string, to: string) {
  const dates = datesBetween(from, to)
  const outOfOrder = housekeepingRooms.value.filter((room) => room.outOfService).length
  const stays = reservations.value.filter((item) => ['In house', 'Checked out'].includes(item.status))
  let occupied = 0
  let roomRevenue = 0
  for (const date of dates) {
    for (const stay of stays) {
      if (!stayNights(stay).includes(date) || stay.checkOut <= date) continue
      occupied += 1
      const posted = (stay.roomCharges || []).find((charge) => charge.date === date && isActiveCharge(charge) && charge.id?.startsWith('NA-'))
      roomRevenue += posted ? posted.amount : rateForNight(stay, date)
    }
  }
  const byCategory: Record<string, number> = {}
  let fees = 0
  for (const stay of reservations.value) {
    for (const charge of (stay.charges || []).filter((item) => isActiveCharge(item) && item.date >= from && item.date <= to)) {
      if (charge.id?.startsWith('FEE-')) { fees += charge.amount; continue }
      const category = chargeCategory(charge, 'service')
      byCategory[category] = (byCategory[category] || 0) + charge.amount
    }
  }
  const inRange = (date?: string) => Boolean(date) && date! >= from && date! <= to
  return {
    available: dates.length * (housekeepingRooms.value.length - outOfOrder),
    occupied,
    roomRevenue,
    byCategory,
    fees,
    arrivals: reservations.value.filter((item) => ['In house', 'Checked out'].includes(item.status) && inRange(item.checkIn)).length,
    departures: reservations.value.filter((item) => item.status === 'Checked out' && inRange(item.checkOut)).length,
    noShows: reservations.value.filter((item) => item.status === 'No show' && inRange(item.checkIn)).length,
    cancellations: reservations.value.filter((item) => item.status === 'Cancelled' && inRange(item.cancelledAt?.slice(0, 10))).length,
  }
}
const guestLedger = computed(() => reservations.value.filter((item) => item.status === 'In house').reduce((sum, item) => sum + (item.billingType === 'Guest' ? folioBalance(item) : windowSummaries(item).A.balance), 0))
const cityLedger = computed(() => reservations.value.filter((item) => item.billingType === 'Company' && ['In house', 'Checked out'].includes(item.status)).reduce((sum, item) => sum + windowSummaries(item).B.balance, 0))
function reservationRow(item: Reservation): ReportRow {
  return {
    [report.value === 'Departures' ? 'Departure' : report.value === 'In-house' ? 'Stay status' : 'Arrival']: report.value === 'Departures' ? item.checkOut : report.value === 'In-house' ? item.status : item.checkIn,
    Reservation: item.id,
    Guest: item.guest,
    Status: item.status,
    Room: item.room,
    'Room type': item.roomType || '—',
    Departure: item.checkOut,
    Guests: item.guestCount || 1,
    Rate: money(item.rate),
    'Payment status': paymentStatus(item),
  }
}
function nights(item: Reservation) { return Math.max(1, Math.round((new Date(`${item.checkOut}T12:00:00`).getTime() - new Date(`${item.checkIn}T12:00:00`).getTime()) / 86400000)) }
function stayTotal(item: Reservation) { return nights(item) * item.rate + item.otherCharges }
function paymentStatus(item: Reservation) {
  const paid = (item.payments || []).reduce((sum, payment) => sum + payment.amount, 0) + (item.amountPaid || 0)
  return paid <= 0 ? 'Unpaid' : paid >= stayTotal(item) ? 'Paid' : 'Part paid'
}
function money(value: number) { return peso(value) }
function printReport() { window.print() }
const columns = computed(() => rows.value.length ? Object.keys(rows.value[0]!) : defaultColumns.value)
const defaultColumns = computed(() => report.value === 'Arrivals' ? ['Arrival', 'Reservation', 'Guest', 'Status', 'Room', 'Room type', 'Departure', 'Guests', 'Rate', 'Payment status'] : [])
const displayedColumns = computed(() => visibleColumns.value.length ? columns.value.filter((column) => visibleColumns.value.includes(column)) : columns.value)
const metrics = computed(() => {
  if (section.value === 'Front Desk') {
    const arrivals = activeReservations.value.filter((item) => item.checkIn === today && item.status !== 'In house')
    const deposits = arrivals.reduce((sum, item) => sum + (item.payments || []).reduce((subtotal, payment) => subtotal + payment.amount, 0), 0)
    return [{ label: 'Expected arrivals', value: arrivals.length }, { label: 'Guests arriving', value: arrivals.reduce((sum, item) => sum + (item.guestCount || 1), 0) }, { label: 'VIP arrivals', value: 'Not tracked' }, { label: 'Deposits received', value: money(deposits) }]
  }
  if (section.value === 'Cashiering') {
    const expenses = pettyExpenses.value.filter((item) => item.date === today && item.status === 'Recorded')
    return [{ label: 'Payments today', value: reservations.value.flatMap((item) => item.payments || []).filter((item) => item.receivedAt.slice(0, 10) === today).length }, { label: 'Petty expenses', value: expenses.length }, { label: 'Petty outflow', value: money(expenses.reduce((sum, item) => sum + item.amount, 0)) }, { label: 'Open tills', value: tillSessions.value.filter((item) => item.status === 'Open').length }]
  }
  if (section.value === 'Night Audit') return [{ label: 'Checks ready', value: tillSessions.value.some((item) => item.status === 'Open') ? 4 : 5 }, { label: 'Items to review', value: tillSessions.value.filter((item) => item.status === 'Open').length }, { label: 'Business date', value: today }, { label: 'Last refresh', value: formatHotelTime(refreshedAt.value.toISOString(), { hour: '2-digit', minute: '2-digit' }) }]
  const rev = activeReservations.value.filter((item) => matchesDates(item.checkIn))
  const occupancy = flashFor(dateBounds.value.from, dateBounds.value.to)
  return [{ label: 'Room revenue', value: money(rev.reduce((sum, item) => sum + nights(item) * item.rate, 0)) }, { label: 'Other charges', value: money(rev.reduce((sum, item) => sum + item.otherCharges, 0)) }, { label: 'Nights sold', value: rev.reduce((sum, item) => sum + nights(item), 0) }, { label: 'Occupancy', value: pct(occupancy.occupied, occupancy.available) }]
})
function setSection(next: Section) { section.value = next; report.value = reportsBySection[next][0] || 'Arrivals'; search.value = ''; visibleColumns.value = [] }
function updateReport(value: ReportKey) { report.value = value; visibleColumns.value = [] }
async function loadFlash() {
  if (report.value !== 'Manager flash report') return
  flashError.value = ''
  try {
    serverFlash.value = await api.flashReport(dateBounds.value.to)
  } catch (error) {
    serverFlash.value = null
    flashError.value = apiErrorMessage(error, 'The flash report could not be loaded.')
  }
}
watch([report, () => dateBounds.value.to, reservations], loadFlash, { immediate: true })
function refresh() {
  void loadFlash()
 refreshedAt.value = new Date(); notice.value = 'Report refreshed with current front-office records.'; window.setTimeout(() => { notice.value = '' }, 3500) }
function exportCsv() {
  const csv = [displayedColumns.value.join(','), ...rows.value.map((row) => displayedColumns.value.map((column) => `"${String(row[column] ?? '').replaceAll('"', '""')}"`).join(','))].join('\r\n')
  const url = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }))
  const link = document.createElement('a'); link.href = url; link.download = `${report.value.toLowerCase().replaceAll(' ', '-')}-${today}.csv`; link.click(); URL.revokeObjectURL(url)
}
function toggleColumn(column: string) { visibleColumns.value = visibleColumns.value.includes(column) ? visibleColumns.value.filter((item) => item !== column) : [...visibleColumns.value, column] }
function saveNote() { savedNote.value = reportNote.value.trim(); showNotes.value = false; notice.value = savedNote.value ? 'Report note saved for this session.' : 'Report note cleared.'; window.setTimeout(() => { notice.value = '' }, 3500) }
</script>

<template>
  <section class="ledger space-y-6">
    <header class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <h1 class="display text-3xl leading-tight font-semibold text-[var(--plum)]">Reports &amp; analysis</h1>
        <p class="mt-1.5 max-w-[60ch] text-sm text-[var(--muted)]">Front desk, cashiering, night audit and revenue, for any period.</p>
      </div>
      <div class="flex flex-wrap gap-2 print:hidden">
        <button class="btn" @click="refresh"><RefreshCw :size="14" /> Refresh</button>
        <button class="btn" @click="showNotes = true"><StickyNote :size="14" /> Notes</button>
        <button class="btn" @click="printReport"><Printer :size="14" /> Print</button>
        <button class="btn btn-primary" @click="exportCsv"><Download :size="14" /> Export CSV</button>
      </div>
    </header>

    <p v-if="notice" role="status" class="flex items-center gap-2 border-l-2 border-[#4f8a66] bg-[#f2f8f4] px-4 py-2.5 text-sm text-[#2f6043]"><Check :size="15" />{{ notice }}</p>

    <div class="panel">
      <div role="tablist" aria-label="Report categories" class="flex gap-1 border-b border-[var(--rule)] px-3">
        <button v-for="item in sections" :key="item" role="tab" :aria-selected="section === item" class="tab" :class="section === item ? 'tab-on' : ''" @click="setSection(item)">{{ item }}</button>
      </div>

      <div class="flex flex-wrap items-end justify-between gap-4 px-5 py-4">
        <div class="flex min-w-0 flex-1 flex-wrap items-end gap-3">
          <label class="field min-w-[200px]">Report
            <span class="relative block">
              <select :value="report" class="select w-full pr-8" @change="updateReport(($event.target as HTMLSelectElement).value as ReportKey)"><option v-for="choice in reportChoices" :key="choice">{{ choice }}</option></select>
              <ChevronDown :size="13" class="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-[var(--muted)]" />
            </span>
          </label>
          <label class="relative block w-full sm:w-[240px]">
            <span class="sr-only">Search report records</span>
            <Search :size="14" class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-[#8a8192]" />
            <input v-model="search" class="input pl-9" placeholder="Guest, room, folio…" />
          </label>
          <div class="relative">
            <button class="btn" :class="showFilters ? 'border-[#c9b8d6] bg-[var(--plum-wash)] text-[var(--plum)]' : ''" @click="showFilters = !showFilters"><Filter :size="14" /> Filters</button>
            <div v-if="showFilters" class="popover left-0 w-[250px]">
              <label class="field">Reservation status
                <select v-model="statusFilter" class="select mt-1.5 w-full"><option>All statuses</option><option>Confirmed</option><option>In house</option><option>Checked out</option><option>Pending</option></select>
              </label>
              <label class="field mt-4">Floor
                <select v-model="floorFilter" class="select mt-1.5 w-full"><option v-for="floor in floorOptions" :key="floor">{{ floor }}</option></select>
              </label>
              <button class="link mt-4 text-sm" @click="statusFilter = 'All statuses'; floorFilter = 'All floors'">Clear filters</button>
            </div>
          </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
          <span class="flex items-center gap-1.5 text-xs text-[var(--muted)]"><CalendarDays :size="13" /> Period</span>
          <div class="inline-flex rounded-md border border-[var(--rule)] p-0.5">
            <button v-for="mode in (['Today', 'Specific date', 'Date range'] as const)" :key="mode" class="kind-btn" :class="period === mode ? 'kind-on' : ''" @click="period = mode">{{ mode }}</button>
          </div>
          <input v-if="period === 'Specific date'" v-model="selectedDate" type="date" class="input w-[150px]" />
          <template v-if="period === 'Date range'">
            <input v-model="rangeStart" type="date" class="input w-[150px]" />
            <span class="text-sm text-[var(--muted)]">to</span>
            <input v-model="rangeEnd" type="date" class="input w-[150px]" />
          </template>
        </div>
      </div>

      <div class="flex flex-wrap items-center justify-between gap-3 border-t border-[var(--rule)] px-5 py-4">
        <div class="flex flex-wrap items-center gap-x-8 gap-y-3">
          <div v-for="metric in metrics" :key="metric.label">
            <p class="stat-label">{{ metric.label }}</p>
            <p class="display stat-sm">{{ metric.value }}</p>
          </div>
        </div>
        <p class="hint">{{ rows.length }} {{ rows.length === 1 ? 'record' : 'records' }}</p>
      </div>
    </div>

    <div class="panel overflow-hidden">
      <header class="flex flex-wrap items-start justify-between gap-3 border-b border-[var(--rule)] px-5 py-4">
        <div>
          <h2 class="section-title">{{ report }}</h2>
          <p class="hint mt-1">{{ dateBounds.from === dateBounds.to ? dateBounds.from : `${dateBounds.from} – ${dateBounds.to}` }} · Generated {{ formatHotelDate(refreshedAt.toISOString(), { dateStyle: 'medium' }) }} {{ formatHotelTime(refreshedAt.toISOString(), { hour: 'numeric', minute: '2-digit' }) }}<span v-if="savedNote"> · Note saved</span></p>
        </div>
        <div class="relative print:hidden">
          <button class="btn btn-sm" @click="showColumns = !showColumns"><SlidersHorizontal :size="13" /> Columns</button>
          <div v-if="showColumns" class="popover right-0 max-h-[320px] w-[240px] overflow-y-auto">
            <p class="mb-2 text-sm font-semibold">Show columns</p>
            <label v-for="column in columns" :key="column" class="flex items-center gap-2 py-1 text-sm text-[var(--muted)]">
              <input type="checkbox" class="accent-[#35004b]" :checked="!visibleColumns.length || visibleColumns.includes(column)" @change="toggleColumn(column)" />{{ column }}
            </label>
            <button class="link mt-2 text-sm" @click="visibleColumns = []">Reset</button>
          </div>
        </div>
      </header>

      <div class="overflow-x-auto">
        <table class="min-w-[760px]">
          <thead>
            <tr><th v-for="column in displayedColumns" :key="column">{{ column }}</th></tr>
          </thead>
          <tbody>
            <tr v-for="(row, index) in rows" :key="`${index}-${String(row.Reservation || row.Date || row.Metric || row.Task || '')}`">
              <td v-for="column in displayedColumns" :key="column" :class="column === 'Guest' ? 'font-semibold' : ''">{{ row[column] ?? '—' }}</td>
            </tr>
            <tr v-if="rows.length === 0">
              <td :colspan="Math.max(displayedColumns.length, 1)" class="py-14 text-center">
                <ChartNoAxesCombined :size="20" class="mx-auto text-[#b0a5b8]" />
                <p class="mt-2 font-medium">No records for this period</p>
                <p class="hint mt-1">Adjust the dates, search or filters to see results.</p>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <p v-if="savedNote" class="border-l-2 border-[var(--plum)] bg-[var(--plum-wash)] px-4 py-2.5 text-sm">Report note: {{ savedNote }}</p>
  </section>

  <div v-if="showNotes" class="ledger backdrop" @click.self="showNotes = false">
    <section class="dialog w-[min(480px,calc(100vw-32px))] p-6" role="dialog" aria-modal="true" aria-labelledby="report-note-title">
      <div class="flex items-start justify-between gap-4">
        <div>
          <p class="text-sm text-[var(--muted)]">Reports &amp; analysis</p>
          <h2 id="report-note-title" class="display mt-1 text-2xl font-semibold">Report notes</h2>
        </div>
        <button class="icon-btn" aria-label="Close notes" @click="showNotes = false"><X :size="16" /></button>
      </div>
      <label class="field mt-5">Add a note for this report
        <textarea v-model="reportNote" class="input mt-1.5 min-h-28 py-2" placeholder="Context, follow-up or explanation…"></textarea>
      </label>
      <div class="mt-6 flex justify-end gap-2">
        <button class="btn" @click="showNotes = false">Cancel</button>
        <button class="btn btn-primary" @click="saveNote"><Check :size="14" /> Save note</button>
      </div>
    </section>
  </div>
</template>


<style scoped>
.ledger {
  --ink: #1e1826;
  --muted: #6e6578;
  --rule: #e6e1ea;
  --plum: #35004b;
  --plum-wash: #f3eef7;
  font-family: 'Instrument Sans', system-ui, sans-serif;
  color: var(--ink);
  font-size: 14px;
}
.display { font-family: 'Newsreader', Georgia, serif; font-variant-numeric: lining-nums tabular-nums; }
.hint { font-size: 12px; color: var(--muted); }
.section-title { font-size: 15px; font-weight: 600; color: var(--ink); }
.stat-label { font-size: 13px; color: var(--muted); }
.stat-value { font-size: 30px; line-height: 1.1; margin-top: 6px; font-variant-numeric: tabular-nums; }
.field { display: block; font-size: 12px; font-weight: 600; color: var(--muted); }
.field .input, .field .select { margin-top: 6px; }
.input, .select {
  display: block; width: 100%; height: 40px; padding: 0 12px;
  border: 1px solid var(--rule); border-radius: 6px; background: #fff;
  color: var(--ink); font: 400 14px/1 inherit; font-family: inherit;
}
.select { width: auto; min-width: 140px; }
.input:focus, .select:focus { outline: none; border-color: var(--plum); box-shadow: 0 0 0 3px var(--plum-wash); }
.panel { border: 1px solid var(--rule); border-radius: 10px; background: #fff; }
.tab {
  height: 40px; padding: 0 12px; display: inline-flex; align-items: center; gap: 8px;
  border-bottom: 2px solid transparent; color: var(--muted); font-weight: 500; background: none; cursor: pointer;
}
.tab:hover { color: var(--ink); }
.tab-on { color: var(--plum); border-bottom-color: var(--plum); font-weight: 600; }
.tab-count { font-size: 12px; color: var(--muted); font-variant-numeric: tabular-nums; }
.tab-on .tab-count { color: var(--plum); }
.link { color: var(--plum); font-weight: 500; background: none; border: 0; padding: 0; cursor: pointer; text-align: left; }
.link:hover { text-decoration: underline; }
.btn {
  display: inline-flex; align-items: center; gap: 6px; height: 36px; padding: 0 14px;
  border: 1px solid var(--rule); border-radius: 6px; background: #fff; color: var(--ink);
  font: 500 13px/1 inherit; font-family: inherit; cursor: pointer; white-space: nowrap;
}
.btn:hover:not(:disabled) { border-color: #c9b8d6; background: #faf8fc; }
.btn:disabled { opacity: 0.45; cursor: not-allowed; }
.btn-sm { height: 28px; padding: 0 9px; font-size: 12px; }
.btn-primary { background: var(--plum); border-color: var(--plum); color: #fff; font-weight: 600; }
.btn-primary:hover:not(:disabled) { background: #4a0a66; border-color: #4a0a66; }
.btn-danger { color: #9c4343; }
.icon-btn { padding: 6px; border-radius: 6px; color: var(--muted); background: none; border: 0; cursor: pointer; }
.icon-btn:hover { background: #f3f0f5; color: var(--ink); }
.tag { display: inline-flex; align-items: center; font-size: 12px; color: var(--plum); background: var(--plum-wash); border-radius: 4px; padding: 1px 6px; font-weight: 600; }
button.tag:disabled { opacity: 0.5; }
.pill { display: inline-flex; align-items: center; height: 22px; padding: 0 8px; border-radius: 999px; font-size: 12px; font-weight: 600; white-space: nowrap; }
.tone-ok { background: #e7f3ec; color: #2f6e4f; }
.tone-bad { background: #fbe9e8; color: #9c4343; }
.tone-info { background: #e9eff8; color: #3d6794; }
.tone-muted { background: #f1eff3; color: #6b6373; }
.backdrop {
  position: fixed; inset: 0; z-index: 60; display: flex; align-items: center; justify-content: center;
  padding: 16px; overflow-y: auto; background: rgb(30 22 38 / 0.42);
}
.dialog {
  display: flex; flex-direction: column; max-height: calc(100vh - 32px);
  background: #fff; border-radius: 12px; overflow: hidden;
  box-shadow: 0 24px 70px rgb(30 22 38 / 0.25);
}
.ledger-total { border-top: 1px solid var(--ink); border-bottom: 3px double var(--ink); }
.ledger table { width: 100%; border-collapse: collapse; }
.ledger th {
  text-align: left; font-size: 12px; font-weight: 600; color: var(--muted);
  padding: 10px 14px; border-bottom: 1px solid var(--rule); white-space: nowrap;
}
.ledger td {
  padding: 12px 14px; border-bottom: 1px solid var(--rule); vertical-align: middle; white-space: nowrap;
}
.ledger tbody tr:last-child td { border-bottom: 0; }
.ledger tbody tr:hover td { background: #fbfafc; }
.ledger .r { text-align: right; font-variant-numeric: tabular-nums; }
.stat-sm { font-size: 22px; line-height: 1.1; margin-top: 6px; font-variant-numeric: tabular-nums; }
.chip { height: 30px; padding: 0 12px; border-radius: 999px; font-size: 13px; color: var(--muted); background: none; border: 1px solid transparent; cursor: pointer; }
.chip:hover { color: var(--ink); background: #f5f2f7; }
.chip-on { color: var(--plum); background: var(--plum-wash); border-color: #e0d2ec; font-weight: 600; }
.kind-btn { height: 32px; padding: 0 14px; border-radius: 5px; font-size: 13px; color: var(--muted); background: none; border: 0; cursor: pointer; }
.kind-on { background: var(--plum-wash); color: var(--plum); font-weight: 600; }
.popover { position: absolute; top: calc(100% + 8px); z-index: 30; padding: 14px; background: #fff; border: 1px solid var(--rule); border-radius: 10px; box-shadow: 0 12px 30px rgb(30 22 38 / 0.12); }
.ledger td, .ledger th { font-size: 14px; }
</style>
