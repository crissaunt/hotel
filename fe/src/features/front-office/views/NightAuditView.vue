<script setup lang="ts">
import { peso } from '@/utils/money'
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'
import {
  AlertTriangle, ArrowRight, BedDouble, CalendarDays, Check, ChevronDown, CircleCheck, CircleDollarSign,
  Clock3, DoorOpen, Download, FileText, History, LockKeyhole, Play, Printer, ReceiptText, UserX, X,
} from '@lucide/vue'
import { api } from '@/api/frontOffice'
import { apiErrorMessage } from '@/api/http'
import type { ApiChecklist, ApiNightAuditSummary } from '@/api/types'
import { reservations, VAT_RATE, type Reservation } from '@/features/front-office/stores/reservations'
import {
  buildAuditRunCsv, buildCurrentAuditCsv, businessDate, nextDate, nightAuditRuns, summarizeAuditRun,
  type NightAuditRun,
} from '@/features/front-office/stores/nightAudit'
import { policyFeeAmount, rateForNight } from '@/features/front-office/stores/folio'
import { tillSessions } from '@/features/front-office/stores/cashier'
import { loadFrontOffice, property, saveAndReload } from '@/features/front-office/stores/frontOfficeData'
import { housekeepingRooms } from '@/features/housekeeping/stores/housekeeping'
import { formatHotelDate, formatHotelTime } from '@/utils/time'

type StepKey = 'rooms' | 'arrivals' | 'departures' | 'tills' | 'folios'
type StepState = 'done' | 'action' | 'review'
type CashierSubtab = 'tills' | 'payments' | 'expenses'
type FolioFilter = 'balance' | 'unguaranteed' | 'all'
type ReportTarget = { kind: 'current' } | { kind: 'run'; run: NightAuditRun }

const showConfirm = ref(false)
const auditError = ref('')
const note = ref('')
const busy = ref(false)
const openStep = ref<StepKey | null>(null)
const cashierTab = ref<CashierSubtab>('tills')
const folioFilter = ref<FolioFilter>('balance')
const reportTarget = ref<ReportTarget | null>(null)
const printTarget = ref<ReportTarget | null>(null)

/** The checklist is worked out by the server, so the desk sees exactly what will block the close. */
const checklist = ref<ApiChecklist | null>(null)
const checklistError = ref('')
/** Live revenue, tax, cashier, and folio balance reconciliation from the server. */
const summary = ref<ApiNightAuditSummary | null>(null)
const summaryError = ref('')

const latestRun = computed(() => nightAuditRuns.value[0] || null)
const inHouse = computed(() => reservations.value.filter((reservation) => reservation.status === 'In house'))
const currentDateString = computed(() => formatDate(businessDate.value))
const vatPct = computed(() => Math.round((summary.value?.vat_rate ?? VAT_RATE) * 100))

function stepItems(key: string) {
  return checklist.value?.steps.find((step) => step.key === key)?.items || []
}
const byApiId = (id: unknown) => reservations.value.find((reservation) => reservation.apiId === Number(id))

// Step 1 · Room status: the front desk and housekeeping must agree on which rooms are occupied.
const roomDiscrepancies = computed(() => stepItems('room_status').flatMap((item) => {
  const room = housekeepingRooms.value.find((candidate) => candidate.id === Number(item.room_id))
  if (!room) return []
  const kind = item.type === 'Skip' ? 'Skip' as const : 'Sleeper' as const
  const guest = inHouse.value.find((reservation) => reservation.room === room.number)
  return [{
    room,
    kind,
    explanation: kind === 'Skip'
      ? `Desk shows ${guest?.guest || 'a guest'} in house, but housekeeping reports the room vacant. The guest may have left without checking out.`
      : 'Housekeeping reports the room occupied, but no guest is checked in. Someone may be in the room without a registration.',
  }]
}))
// Step 2 · Arrivals due today or earlier that never checked in.
const pendingArrivals = computed(() => stepItems('arrivals').map((item) => byApiId(item.reservation_id)).filter((item): item is Reservation => Boolean(item)))
// Step 3 · Guests due to leave who are still checked in.
const overdueDepartures = computed(() => stepItems('departures').map((item) => byApiId(item.reservation_id)).filter((item): item is Reservation => Boolean(item)))
// Step 4 · Every till must be counted and closed before the day can close.
const openTills = computed(() => stepItems('tills').map((item) => tillSessions.value.find((till) => till.apiId === Number(item.till_id))
  || { id: String(item.till_id), name: String(item.name), shift: undefined, openedBy: String(item.cashier || '') }))
// Step 5 · Folios worth a look: unguaranteed guests running up a balance.
const foliosToReview = computed(() => stepItems('folios').flatMap((item) => {
  const reservation = byApiId(item.reservation_id)
  return reservation ? [{ reservation, guestBalance: Number(item.balance) }] : []
}))

const steps = computed(() => [
  { key: 'rooms' as const, title: 'Room status matches housekeeping', icon: BedDouble, count: roomDiscrepancies.value.length, blocking: true, help: 'Every room the desk shows as occupied must be occupied in housekeeping, and the other way round.' },
  { key: 'arrivals' as const, title: 'Arrivals resolved', icon: UserX, count: pendingArrivals.value.length, blocking: true, help: 'Each guest due today must be checked in, marked no-show, or cancelled. Guaranteed no-shows are charged one night.' },
  { key: 'departures' as const, title: 'Departures checked out or extended', icon: DoorOpen, count: overdueDepartures.value.length, blocking: true, help: 'Guests due to leave today must be checked out at the Desk or extended.' },
  { key: 'tills' as const, title: 'All tills counted and closed', icon: CircleDollarSign, count: openTills.value.length, blocking: true, help: 'Each cashier counts their drawer and closes their till in Cashiering.' },
  { key: 'folios' as const, title: 'Folios reviewed', icon: ReceiptText, count: foliosToReview.value.length, blocking: false, help: 'Guests without a card or company guarantee who owe money. Not blocking, but worth a call to the guest or a deposit request.' },
].map((step) => ({ ...step, state: (step.count === 0 ? 'done' : step.blocking ? 'action' : 'review') as StepState })))
const blockingSteps = computed(() => steps.value.filter((step) => step.state === 'action'))
const aheadOfToday = computed(() => Boolean(checklist.value?.ahead_of_today))
const closeBlocked = computed(() => blockingSteps.value.length > 0 || aheadOfToday.value)
const closeTitle = computed(() => aheadOfToday.value ? 'The business date is ahead of today' : blockingSteps.value.length ? 'Finish the checklist first' : 'Close the business date')
const completedSteps = computed(() => steps.value.filter((step) => step.state === 'done').length)

// Tonight's room charges + estimated VAT preview (falls back to client computation while summary loads).
const roomChargesForToday = computed(() => inHouse.value.map((reservation) => {
  const charge = (reservation.roomCharges || []).find((item) => item.date === businessDate.value && item.status === 'Posted')
  const vatRate = summary.value?.vat_rate ?? VAT_RATE
  if (charge) {
    const estTax = reservation.taxExempt ? 0 : Math.round(charge.amount * vatRate * 100) / 100
    return { reservation, state: 'Charged', amount: charge.amount, tax: estTax }
  }
  if (reservation.checkOut <= businessDate.value) return { reservation, state: 'No charge · leaves today', amount: 0, tax: 0 }
  const amount = rateForNight(reservation, businessDate.value)
  const estTax = reservation.taxExempt ? 0 : Math.round(amount * vatRate * 100) / 100
  return { reservation, state: 'Will charge', amount, tax: estTax }
}))
const pendingRoomCharges = computed(() => roomChargesForToday.value.filter((item) => item.state === 'Will charge'))
const pendingRoomTotal = computed(() => summary.value ? Number(summary.value.revenue.pending_room_charges) : pendingRoomCharges.value.reduce((sum, item) => sum + item.amount, 0))
const pendingRoomTax = computed(() => summary.value ? Number(summary.value.revenue.pending_room_tax) : pendingRoomCharges.value.reduce((sum, item) => sum + item.tax, 0))
const projectedTax = computed(() => summary.value ? Number(summary.value.revenue.projected_tax) : pendingRoomTax.value)
const projectedTotalCharges = computed(() => summary.value ? Number(summary.value.revenue.projected_total_charges) : pendingRoomTotal.value + projectedTax.value)
const totalRoomCharges = computed(() => summary.value ? Number(summary.value.revenue.total_room_charges) : pendingRoomTotal.value)
const otherChargesToday = computed(() => summary.value ? Number(summary.value.revenue.other_charges) : 0)
const policyFeesToday = computed(() => summary.value ? Number(summary.value.revenue.policy_fees) : 0)
const paymentsToday = computed(() => summary.value ? Number(summary.value.revenue.payments_received) : 0)
const netForToday = computed(() => summary.value ? Number(summary.value.revenue.net_for_day) : Math.max(0, projectedTotalCharges.value - paymentsToday.value))
const categoryLines = computed(() => Object.entries(summary.value?.revenue.charges_by_category || {}))

const todayNoShows = computed(() => summary.value?.no_shows || [])
const dayTills = computed(() => summary.value?.cashier.tills || [])
const dayTransactions = computed(() => summary.value?.cashier.transactions || [])
const dayPettyExpenses = computed(() => summary.value?.cashier.petty_expenses || [])
const folioItems = computed(() => summary.value?.folios.items || [])
const filteredFolios = computed(() => {
  if (folioFilter.value === 'unguaranteed') return folioItems.value.filter((item) => !item.guaranteed && Number(item.total_balance) > 0)
  if (folioFilter.value === 'balance') return folioItems.value.filter((item) => Number(item.total_balance) > 0)
  return folioItems.value
})

async function loadAuditState() {
  const [checklistResult, summaryResult] = await Promise.allSettled([api.auditChecklist(), api.auditSummary()])
  if (checklistResult.status === 'fulfilled') {
    checklist.value = checklistResult.value
    checklistError.value = ''
  } else {
    checklistError.value = apiErrorMessage(checklistResult.reason, 'Could not load the night audit checklist.')
  }
  if (summaryResult.status === 'fulfilled') {
    summary.value = summaryResult.value
    summaryError.value = ''
  } else {
    summaryError.value = apiErrorMessage(summaryResult.reason, 'Could not load the daily revenue reconciliation.')
  }
}

onMounted(loadAuditState)
// Anything that changes reservations, rooms, tills, or night audit runs can change the checklist & reconciliation.
watch([reservations, housekeepingRooms, tillSessions, nightAuditRuns], loadAuditState)

function formatDate(value: string) {
  return formatHotelDate(value, { day: '2-digit', month: 'short', year: 'numeric' })
}
function money(value: number | string | null | undefined) { return peso(Number(value || 0)) }
function stepClass(state: StepState) {
  return state === 'done' ? 'bg-[#e8f5ed] text-[#3e7752]' : state === 'action' ? 'bg-[#fdecec] text-[#a04848]' : 'bg-[#fff4df] text-[#8b6b36]'
}
function stepLabel(state: StepState, count: number) {
  return state === 'done' ? 'Done' : state === 'action' ? `${count} to resolve` : `${count} to review`
}
function toggleStep(key: StepKey) {
  openStep.value = openStep.value === key ? null : key
}
function flash(message: string) {
  note.value = message
  window.setTimeout(() => { if (note.value === message) note.value = '' }, 6000)
}
async function act(change: () => Promise<unknown>, success: string) {
  if (busy.value) return
  busy.value = true
  const error = await saveAndReload(change)
  busy.value = false
  if (error) auditError.value = error
  else {
    auditError.value = ''
    flash(success)
    await loadAuditState()
  }
}

// Checklist actions
function setHousekeepingOccupancy(roomNumber: string, occupancy: 'Occupied' | 'Vacant') {
  const room = housekeepingRooms.value.find((item) => item.number === roomNumber)
  if (!room?.id) return
  const roomId = room.id
  act(() => api.updateRoom(roomId, occupancy === 'Vacant'
    ? { housekeeping_occupancy: 'Vacant', housekeeping_status: 'Dirty' }
    : { housekeeping_occupancy: 'Occupied' }), `Room ${roomNumber} updated to ${occupancy.toLowerCase()} in housekeeping.`)
}
async function markNoShow(reservation: Reservation) {
  if (!reservation.apiId || busy.value) return
  const id = reservation.apiId
  let fee = '0.00'
  await act(async () => { fee = (await api.markNoShow(id)).policy_fee }, `${reservation.guest} marked no-show.`)
  if (!auditError.value) flash(Number(fee) > 0 ? `${reservation.guest} marked no-show. ${money(fee)} fee posted against the ${reservation.paymentGuarantee?.toLowerCase()}.` : `${reservation.guest} marked no-show. No fee: the booking was not guaranteed.`)
}
async function markAllNoShows() {
  if (!pendingArrivals.value.length || busy.value) return
  let processed: { policy_fee: string }[] = []
  await act(async () => { processed = await api.processNoShows() }, 'Processed due arrivals as no-show.')
  if (!auditError.value) {
    const totalFees = processed.reduce((sum, item) => sum + Number(item.policy_fee), 0)
    flash(totalFees > 0
      ? `${processed.length} arrival${processed.length === 1 ? '' : 's'} marked no-show. ${money(totalFees)} in policy fees posted.`
      : `${processed.length} arrival${processed.length === 1 ? '' : 's'} marked no-show with no policy fees.`)
  }
}
async function cancelArrival(reservation: Reservation) {
  if (!reservation.apiId || busy.value) return
  const id = reservation.apiId
  let fee = '0.00'
  await act(async () => { fee = (await api.cancelReservation(id, 'Cancelled at night audit')).policy_fee }, `${reservation.guest} cancelled.`)
  if (!auditError.value) flash(Number(fee) > 0 ? `${reservation.guest} cancelled late. ${money(fee)} late-cancellation fee posted.` : `${reservation.guest} cancelled with no fee.`)
}
function extendStay(reservation: Reservation) {
  if (!reservation.apiId) return
  const id = reservation.apiId
  act(() => api.extendStay(id, 1), `${reservation.guest} extended to ${formatDate(nextDate(reservation.checkOut))}.`)
}

async function runAudit() {
  auditError.value = ''
  busy.value = true
  try {
    const run = await api.runAudit()
    showConfirm.value = false
    flash(`Night audit completed for ${formatDate(run.business_date)}. ${money(run.room_charges)} room revenue and ${money(run.tax_amount)} tax recorded. Business date advanced to ${formatDate(run.next_business_date)}.`)
    await loadFrontOffice()
    await loadAuditState()
  } catch (error) {
    auditError.value = apiErrorMessage(error, 'The night audit could not run.')
  } finally {
    busy.value = false
  }
}

function downloadReportCsv(target: ReportTarget) {
  let csv = ''
  let filename = ''
  if (target.kind === 'run') {
    csv = buildAuditRunCsv(target.run)
    filename = `night-audit-${target.run.businessDate}.csv`
  } else if (summary.value) {
    csv = buildCurrentAuditCsv(summary.value, checklist.value)
    filename = `night-audit-preview-${summary.value.business_date}.csv`
  }
  if (!csv) return
  const url = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }))
  const link = document.createElement('a')
  link.href = url
  link.download = filename
  link.click()
  URL.revokeObjectURL(url)
}

async function printReport(target: ReportTarget) {
  printTarget.value = target
  await nextTick()
  window.addEventListener('afterprint', () => { printTarget.value = null }, { once: true })
  window.print()
}
</script>

<template>
  <section class="ledger space-y-6">
    <header class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <h1 class="display text-3xl leading-tight font-semibold text-[var(--plum)]">Night audit</h1>
        <p class="mt-1.5 max-w-[64ch] text-sm text-[var(--muted)]">Review arrivals, departures, cashier tills, and folio balances; reconcile daily revenue and tax; generate audit reports; and close the business date.</p>
      </div>
      <div class="flex flex-wrap items-center gap-2.5">
        <span class="inline-flex items-center gap-2 text-sm text-[var(--muted)]"><CalendarDays :size="14" class="text-[var(--plum)]" /> Business date <strong class="font-semibold text-[var(--ink)]">{{ currentDateString }}</strong></span>
        <button class="btn" :disabled="!summary" @click="reportTarget = { kind: 'current' }"><FileText :size="14" /> Audit report</button>
        <button class="btn" :disabled="!summary" @click="downloadReportCsv({ kind: 'current' })"><Download :size="14" /> Export CSV</button>
        <button class="btn btn-primary" :disabled="closeBlocked" :title="closeTitle" @click="showConfirm = true"><Play :size="13" /> Post &amp; close day</button>
      </div>
    </header>

    <div v-if="aheadOfToday && checklist?.today" role="status" class="flex items-start gap-2 border-l-2 border-[#c98a1a] bg-[#fdf6e7] px-4 py-2.5 text-sm text-[#7a5208]">
      <CalendarDays :size="14" class="mt-0.5 shrink-0" aria-hidden="true" />
      <span>The business date <strong class="font-semibold">{{ formatDate(checklist.business_date) }}</strong> is ahead of today, <strong class="font-semibold">{{ formatDate(checklist.today) }}</strong>. Night audit for {{ formatDate(checklist.business_date) }} can run on or after that date.</span>
    </div>

    <div v-if="(auditError && !showConfirm) || checklistError || summaryError" role="alert" class="flex items-start justify-between gap-3 border-l-2 border-[#b65c5c] bg-[#fdf3f3] px-4 py-2.5 text-sm text-[#9c4343]">
      <span class="flex items-start gap-2"><AlertTriangle :size="14" class="mt-0.5 shrink-0" />{{ checklistError || summaryError || auditError }}</span>
      <button class="icon-btn" aria-label="Dismiss" @click="auditError = ''; checklistError = ''; summaryError = ''"><X :size="13" /></button>
    </div>
    <div v-if="note" role="status" class="flex items-start justify-between gap-3 border-l-2 border-[#4f8a66] bg-[#f2f8f4] px-4 py-2.5 text-sm text-[#2f6043]">
      <span class="flex items-start gap-2"><Check :size="14" class="mt-0.5 shrink-0" />{{ note }}</span>
      <button class="icon-btn" aria-label="Dismiss notice" @click="note = ''"><X :size="13" /></button>
    </div>

    <!-- 1. End-of-day checklist -->
    <section class="panel overflow-hidden">
      <header class="flex flex-wrap items-center justify-between gap-3 border-b border-[var(--rule)] px-5 py-4">
        <div>
          <h2 class="section-title">Close checklist · {{ currentDateString }}</h2>
          <p class="hint mt-1">Red steps block the close. Amber steps are for review only.</p>
        </div>
        <div class="flex items-center gap-3">
          <div class="h-1.5 w-36 overflow-hidden rounded-full bg-[var(--rule)]"><div class="h-full rounded-full bg-[#4f8a66] transition-all" :style="{ width: `${(completedSteps / steps.length) * 100}%` }" /></div>
          <span class="text-sm font-medium text-[var(--muted)] tabular-nums">{{ completedSteps }} of {{ steps.length }} done</span>
        </div>
      </header>

      <div v-if="!checklist && !checklistError" role="status" aria-label="Loading the close checklist">
        <div v-for="width in ['46%', '58%', '38%', '52%', '42%', '56%']" :key="width" class="flex items-center gap-4 border-b border-[var(--rule)] px-5 py-4 last:border-b-0" aria-hidden="true">
          <span class="sk size-7 shrink-0 rounded-full" /><span class="sk h-[14px]" :style="{ width }" /><span class="sk ml-auto h-[22px] w-[74px]" />
        </div>
      </div>
      <ol v-else>
        <li v-for="(step, index) in steps" :key="step.key" class="border-b border-[var(--rule)] last:border-b-0">
          <button class="flex w-full items-center gap-4 px-5 py-4 text-left hover:bg-[#faf8fb]" :aria-expanded="openStep === step.key" @click="toggleStep(step.key)">
            <span class="flex size-7 shrink-0 items-center justify-center rounded-full text-sm font-semibold" :class="step.state === 'done' ? 'bg-[#e8f5ed] text-[#3e7752]' : 'bg-[var(--plum-wash)] text-[var(--plum)]'"><Check v-if="step.state === 'done'" :size="13" /><template v-else>{{ index + 1 }}</template></span>
            <component :is="step.icon" :size="15" class="shrink-0 text-[var(--plum)]" />
            <span class="min-w-0 flex-1">
              <span class="block font-semibold">{{ step.title }}</span>
              <span class="block text-sm text-[var(--muted)]">{{ step.help }}</span>
            </span>
            <span class="shrink-0 rounded-full px-2.5 py-1 text-xs font-medium" :class="stepClass(step.state)">{{ stepLabel(step.state, step.count) }}</span>
            <ChevronDown :size="14" class="shrink-0 text-[#a39ba7] transition-transform" :class="openStep === step.key ? 'rotate-180' : ''" />
          </button>

          <div v-if="openStep === step.key" class="bg-[#fcfbfd] px-5 pt-1 pb-5">
            <template v-if="step.key === 'rooms'">
              <p v-if="!roomDiscrepancies.length" class="py-3 text-sm text-[#4f7360]">Desk and housekeeping agree on every room.</p>
              <div v-else class="overflow-x-auto">
                <table class="min-w-[720px]">
                  <thead><tr><th class="pl-0">Room</th><th>Desk</th><th>Housekeeping</th><th>Type</th><th>What it means</th><th class="r">Resolve</th></tr></thead>
                  <tbody>
                    <tr v-for="item in roomDiscrepancies" :key="item.room.number">
                      <td class="pl-0 font-semibold">{{ item.room.number }}</td>
                      <td>{{ item.kind === 'Skip' ? 'Occupied' : 'Vacant' }}</td>
                      <td>{{ item.room.occupancy }}</td>
                      <td><span class="pill tone-bad">{{ item.kind }}</span></td>
                      <td class="max-w-[300px] whitespace-normal text-sm text-[var(--muted)]">{{ item.explanation }}</td>
                      <td class="r"><button v-if="item.kind === 'Sleeper'" class="btn btn-sm" @click="setHousekeepingOccupancy(item.room.number, 'Vacant')">Checked: room is empty</button><button v-else class="btn btn-sm" @click="setHousekeepingOccupancy(item.room.number, 'Occupied')">Checked: guest still here</button></td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </template>

            <template v-else-if="step.key === 'arrivals'">
              <div v-if="pendingArrivals.length" class="space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2 pt-2">
                  <p class="text-sm text-[var(--muted)]">{{ pendingArrivals.length }} due arrival{{ pendingArrivals.length === 1 ? '' : 's' }} still unresolved.</p>
                  <button class="btn btn-sm btn-danger" :disabled="busy" @click="markAllNoShows">Mark all remaining as no-show</button>
                </div>
                <div class="overflow-x-auto">
                  <table class="min-w-[760px]">
                    <thead><tr><th class="pl-0">ID</th><th>Guest</th><th>Arrival</th><th>Guarantee</th><th class="r">Fee if no-show</th><th class="r">Resolve</th></tr></thead>
                    <tbody>
                      <tr v-for="item in pendingArrivals" :key="item.id">
                        <td class="pl-0 text-[var(--muted)]">{{ item.id }}</td>
                        <td class="font-semibold">{{ item.guest }}</td>
                        <td>{{ formatDate(item.checkIn) }} · {{ item.arrivalTime }}</td>
                        <td>{{ item.paymentGuarantee || 'Not guaranteed' }}</td>
                        <td class="r tabular-nums">{{ policyFeeAmount(item) ? money(policyFeeAmount(item)) : 'No fee' }}</td>
                        <td class="r">
                          <div class="flex justify-end gap-1.5">
                            <RouterLink to="/desk" class="btn btn-sm">Check in at Desk</RouterLink>
                            <button class="btn btn-sm" :disabled="busy" @click="markNoShow(item)">No-show</button>
                            <button class="btn btn-sm" :disabled="busy" @click="cancelArrival(item)">Cancel</button>
                          </div>
                        </td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </div>
              <p v-else class="py-3 text-sm text-[#4f7360]">Every arrival due today is accounted for.</p>

              <div v-if="todayNoShows.length" class="mt-3 border-t border-[var(--rule)] pt-3">
                <p class="mb-2 text-xs font-semibold uppercase tracking-wider text-[var(--muted)]">No-shows recorded for {{ currentDateString }}</p>
                <div class="flex flex-wrap gap-2">
                  <span v-for="ns in todayNoShows" :key="ns.reservation_id" class="rounded-md border border-[var(--rule)] bg-white px-3 py-1.5 text-xs">
                    <strong class="font-semibold">{{ ns.confirmation_number }}</strong> · {{ ns.guest }}
                    <span class="text-[var(--muted)]"> · {{ Number(ns.fee_posted) > 0 ? `${money(ns.fee_posted)} fee` : 'No fee' }}</span>
                  </span>
                </div>
              </div>
            </template>

            <template v-else-if="step.key === 'departures'">
              <p v-if="!overdueDepartures.length" class="py-3 text-sm text-[#4f7360]">No guest is past their departure date.</p>
              <div v-else class="overflow-x-auto">
                <table class="min-w-[680px]">
                  <thead><tr><th class="pl-0">ID</th><th>Guest</th><th>Room</th><th>Due out</th><th class="r">Resolve</th></tr></thead>
                  <tbody>
                    <tr v-for="item in overdueDepartures" :key="item.id">
                      <td class="pl-0 text-[var(--muted)]">{{ item.id }}</td>
                      <td class="font-semibold">{{ item.guest }}</td>
                      <td>{{ item.room }}</td>
                      <td>{{ formatDate(item.checkOut) }}</td>
                      <td class="r">
                        <div class="flex justify-end gap-1.5">
                          <RouterLink to="/desk" class="btn btn-sm">Check out at Desk</RouterLink>
                          <button class="btn btn-sm" :disabled="busy" @click="extendStay(item)">Extend one night</button>
                        </div>
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </template>

            <template v-else-if="step.key === 'tills'">
              <p v-if="!openTills.length" class="py-3 text-sm text-[#4f7360]">All tills are closed. Review the cashier verification panel below before closing the day.</p>
              <div v-else class="flex flex-wrap items-center gap-2 py-2">
                <span v-for="till in openTills" :key="till.id" class="rounded-md border border-[var(--rule)] bg-white px-3 py-1.5 text-sm"><strong class="font-semibold">{{ till.name }}</strong> <span class="text-[var(--muted)]">{{ till.shift || 'Shift' }} · {{ till.openedBy }}</span></span>
                <RouterLink to="/cashiering" class="btn btn-sm">Close tills in Cashiering <ArrowRight :size="12" /></RouterLink>
              </div>
            </template>

            <template v-else>
              <p v-if="!foliosToReview.length" class="py-3 text-sm text-[#4f7360]">No unguaranteed guest owes money.</p>
              <div v-else class="overflow-x-auto">
                <table class="min-w-[600px]">
                  <thead><tr><th class="pl-0">Guest</th><th>Room</th><th>Guarantee</th><th class="r">Guest owes</th><th class="r"><span class="sr-only">Action</span></th></tr></thead>
                  <tbody>
                    <tr v-for="item in foliosToReview" :key="item.reservation.id">
                      <td class="pl-0 font-semibold">{{ item.reservation.guest }}</td>
                      <td>{{ item.reservation.room }}</td>
                      <td>{{ item.reservation.paymentGuarantee || 'None' }}</td>
                      <td class="r font-semibold tabular-nums text-[#9c4343]">{{ money(item.guestBalance) }}</td>
                      <td class="r"><RouterLink to="/invoices" class="btn btn-sm">Open folios</RouterLink></td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </template>
          </div>
        </li>

        <li class="flex flex-wrap items-center gap-4 border-t border-[var(--rule)] px-5 py-4" :class="blockingSteps.length ? 'opacity-70' : ''">
          <span class="flex size-7 shrink-0 items-center justify-center rounded-full bg-[var(--plum-wash)] text-sm font-semibold text-[var(--plum)]">{{ steps.length + 1 }}</span>
          <LockKeyhole :size="15" class="shrink-0 text-[var(--plum)]" />
          <span class="min-w-0 flex-1">
            <span class="block font-semibold">Post room &amp; tax, then advance the date</span>
            <span class="block text-sm text-[var(--muted)] tabular-nums">
              {{ pendingRoomCharges.length }} room night{{ pendingRoomCharges.length === 1 ? '' : 's' }} to post · {{ money(pendingRoomTotal) }} room + {{ money(pendingRoomTax) }} est. tax ({{ money(projectedTax) }} total day VAT)
            </span>
          </span>
          <button class="btn btn-primary" :disabled="closeBlocked" :title="closeTitle" @click="showConfirm = true"><Play :size="13" /> Post &amp; close day</button>
          <span v-if="blockingSteps.length" class="w-full pl-10 text-sm text-[#9c4343]">Blocked by: {{ blockingSteps.map((item) => item.title).join(' · ') }}</span>
        </li>
      </ol>
    </section>

    <!-- 2. Daily revenue reconciliation (current business date before close) -->
    <section class="panel overflow-hidden">
      <div class="flex flex-wrap items-center justify-between gap-2 border-b border-[var(--rule)] px-5 py-4">
        <div>
          <h2 class="flex items-center gap-2 section-title"><CircleDollarSign :size="14" class="text-[var(--plum)]" /> Daily revenue reconciliation · {{ currentDateString }}</h2>
          <p class="hint mt-1">Pre-close reconciliation combining posted folio entries, tonight’s pending room charges, applicable {{ vatPct }}% VAT, and cashier payments.</p>
        </div>
        <span class="pill tone-info">Open business day</span>
      </div>
      <div class="grid grid-cols-1 divide-y divide-[var(--rule)] sm:grid-cols-3 sm:divide-x sm:divide-y-0">
        <div class="p-5">
          <div class="flex items-baseline justify-between"><span class="text-sm font-semibold">Projected charges &amp; tax</span><strong class="display text-2xl tabular-nums">{{ money(projectedTotalCharges) }}</strong></div>
          <dl class="mt-3 space-y-1.5 text-sm text-[var(--muted)]">
            <div class="flex justify-between"><dt>Room ({{ pendingRoomCharges.length }} pending)</dt><dd class="tabular-nums">{{ money(totalRoomCharges) }}</dd></div>
            <div class="flex justify-between"><dt>Other charges &amp; fees</dt><dd class="tabular-nums">{{ money(otherChargesToday + policyFeesToday) }}</dd></div>
            <div v-for="[category, amount] in categoryLines" :key="category" class="flex justify-between pl-3 text-xs"><dt>· {{ category }}</dt><dd class="tabular-nums">{{ money(amount) }}</dd></div>
            <div class="flex justify-between"><dt>Applicable tax · {{ vatPct }}% VAT</dt><dd class="tabular-nums">{{ money(projectedTax) }}</dd></div>
          </dl>
        </div>
        <div class="p-5">
          <div class="flex items-baseline justify-between"><span class="text-sm font-semibold">Payments received</span><strong class="display text-2xl tabular-nums">{{ money(paymentsToday) }}</strong></div>
          <dl class="mt-3 space-y-1.5 text-sm text-[var(--muted)]">
            <div v-for="method in summary?.cashier.payments_by_method || []" :key="method.method" class="flex justify-between">
              <dt>{{ method.method }} ({{ method.count }})</dt>
              <dd class="tabular-nums">{{ money(method.total) }}</dd>
            </div>
            <div v-if="!(summary?.cashier.payments_by_method.length)" class="flex justify-between"><dt>Payments since last close</dt><dd class="tabular-nums">{{ money(0) }}</dd></div>
            <div class="flex justify-between border-t border-[var(--rule)] pt-1.5"><dt>Petty cash outflow</dt><dd class="tabular-nums">{{ money(summary?.cashier.petty_expenses_total || 0) }}</dd></div>
          </dl>
        </div>
        <div class="bg-[#fdfaf2] p-5">
          <div class="flex items-baseline justify-between"><span class="text-sm font-semibold text-[#7b6337]">Net &amp; ledger exposure</span><strong class="display text-2xl text-[#9b542b] tabular-nums">{{ money(netForToday) }}</strong></div>
          <dl class="mt-3 space-y-1.5 text-sm text-[#786b54]">
            <div class="flex justify-between"><dt>Net for the day</dt><dd class="tabular-nums">{{ money(netForToday) }}</dd></div>
            <div class="flex justify-between"><dt>Guest ledger (in-house)</dt><dd class="tabular-nums">{{ money(summary?.folios.guest_ledger || 0) }}</dd></div>
            <div class="flex justify-between"><dt>City ledger (open invoices)</dt><dd class="tabular-nums">{{ money(summary?.folios.city_ledger || 0) }}</dd></div>
          </dl>
        </div>
      </div>
    </section>

    <!-- 3. Verify cashier transactions -->
    <section class="panel overflow-hidden">
      <header class="flex flex-wrap items-center justify-between gap-3 border-b border-[var(--rule)] px-5 py-4">
        <div>
          <h2 class="section-title">Cashier verification</h2>
          <p class="hint mt-1">Verify drawer counts, cash variances, payment receipts, and petty expenses before closing.</p>
        </div>
        <div class="flex items-center gap-1.5">
          <button class="chip" :class="cashierTab === 'tills' ? 'chip-on' : ''" @click="cashierTab = 'tills'">Tills ({{ dayTills.length }})</button>
          <button class="chip" :class="cashierTab === 'payments' ? 'chip-on' : ''" @click="cashierTab = 'payments'">Payments ({{ dayTransactions.length }})</button>
          <button class="chip" :class="cashierTab === 'expenses' ? 'chip-on' : ''" @click="cashierTab = 'expenses'">Petty cash ({{ dayPettyExpenses.length }})</button>
        </div>
      </header>

      <div v-if="cashierTab === 'tills'" class="overflow-x-auto">
        <table class="min-w-[820px]">
          <thead><tr><th class="pl-5">Till</th><th>Cashier</th><th>Status</th><th class="r">Float</th><th class="r">Takings</th><th class="r">Expected cash</th><th class="r">Counted</th><th class="r pr-5">Variance</th></tr></thead>
          <tbody>
            <tr v-for="till in dayTills" :key="till.id">
              <td class="pl-5 font-semibold">{{ till.name }} <span v-if="till.shift" class="font-normal text-[var(--muted)]">· {{ till.shift }}</span></td>
              <td>{{ till.opened_by || '—' }}</td>
              <td><span class="pill" :class="till.status === 'Closed' ? 'tone-ok' : 'tone-bad'">{{ till.status }}</span></td>
              <td class="r tabular-nums">{{ money(till.opening_amount) }}</td>
              <td class="r tabular-nums">{{ money(till.takings) }} <span class="text-xs text-[var(--muted)]">({{ till.payment_count }})</span></td>
              <td class="r tabular-nums">{{ till.expected_amount !== null ? money(till.expected_amount) : 'Blind until closed' }}</td>
              <td class="r tabular-nums">{{ till.closing_amount !== null ? money(till.closing_amount) : '—' }}</td>
              <td class="r pr-5 font-semibold tabular-nums" :class="till.variance !== null && Number(till.variance) !== 0 ? 'text-[#9c4343]' : ''">
                <template v-if="till.variance !== null">{{ money(till.variance) }}</template>
                <template v-else>—</template>
              </td>
            </tr>
            <tr v-if="!dayTills.length"><td colspan="8" class="py-10 text-center text-[var(--muted)]">No till sessions opened for {{ currentDateString }}.</td></tr>
          </tbody>
        </table>
      </div>

      <div v-else-if="cashierTab === 'payments'" class="overflow-x-auto">
        <table class="min-w-[780px]">
          <thead><tr><th class="pl-5">Receipt</th><th>Time</th><th>Guest / Booking</th><th>Method</th><th>Till</th><th>Cashier</th><th class="r pr-5">Amount</th></tr></thead>
          <tbody>
            <tr v-for="tx in dayTransactions" :key="tx.id">
              <td class="pl-5 text-[var(--muted)]">{{ tx.receipt_number || `#${tx.id}` }}</td>
              <td>{{ formatHotelTime(tx.received_at, { hour: 'numeric', minute: '2-digit' }) }}</td>
              <td class="font-semibold">{{ tx.guest || '—' }} <span v-if="tx.confirmation_number" class="font-normal text-[var(--muted)]">· {{ tx.confirmation_number }}</span></td>
              <td>{{ tx.method }}</td>
              <td>{{ tx.till_name || '—' }}</td>
              <td>{{ tx.cashier || '—' }}</td>
              <td class="r pr-5 font-semibold tabular-nums">{{ money(tx.amount) }}</td>
            </tr>
            <tr v-if="!dayTransactions.length"><td colspan="7" class="py-10 text-center text-[var(--muted)]">No cashier payments recorded since the last close.</td></tr>
          </tbody>
        </table>
      </div>

      <div v-else class="overflow-x-auto">
        <table class="min-w-[760px]">
          <thead><tr><th class="pl-5">Ref</th><th>Category</th><th>Payee / Detail</th><th>Method</th><th>Till</th><th>Cashier</th><th class="r pr-5">Amount</th></tr></thead>
          <tbody>
            <tr v-for="exp in dayPettyExpenses" :key="exp.id">
              <td class="pl-5 text-[var(--muted)]">{{ exp.reference || `PEX-${exp.id}` }}</td>
              <td>{{ exp.category }}</td>
              <td class="max-w-[260px] whitespace-normal">{{ exp.payee }} · <span class="text-[var(--muted)]">{{ exp.description }}</span></td>
              <td>{{ exp.method }}</td>
              <td>{{ exp.till_name || '—' }}</td>
              <td>{{ exp.cashier || '—' }}</td>
              <td class="r pr-5 font-semibold tabular-nums">{{ money(exp.amount) }}</td>
            </tr>
            <tr v-if="!dayPettyExpenses.length"><td colspan="7" class="py-10 text-center text-[var(--muted)]">No petty cash expenses recorded for {{ currentDateString }}.</td></tr>
          </tbody>
        </table>
      </div>
    </section>

    <!-- 4. Review folio balances -->
    <section class="panel overflow-hidden">
      <header class="flex flex-wrap items-center justify-between gap-3 border-b border-[var(--rule)] px-5 py-4">
        <div>
          <h2 class="section-title">Folio balances review</h2>
          <p class="hint mt-1">In-house guest and company window balances before tonight’s postings.</p>
        </div>
        <div class="flex flex-wrap items-center gap-1.5">
          <button class="chip" :class="folioFilter === 'balance' ? 'chip-on' : ''" @click="folioFilter = 'balance'">With balance</button>
          <button class="chip" :class="folioFilter === 'unguaranteed' ? 'chip-on' : ''" @click="folioFilter = 'unguaranteed'">Unguaranteed</button>
          <button class="chip" :class="folioFilter === 'all' ? 'chip-on' : ''" @click="folioFilter = 'all'">All in house ({{ folioItems.length }})</button>
          <RouterLink to="/invoices" class="btn btn-sm ml-2">Open folios <ArrowRight :size="12" /></RouterLink>
        </div>
      </header>
      <div class="overflow-x-auto">
        <table class="min-w-[820px]">
          <thead><tr><th class="pl-5">ID</th><th>Guest</th><th>Room</th><th>Check-out</th><th>Guarantee</th><th class="r">Guest (A)</th><th class="r">Company (B)</th><th class="r pr-5">Total due</th></tr></thead>
          <tbody>
            <tr v-for="item in filteredFolios" :key="item.reservation_id">
              <td class="pl-5 text-[var(--muted)]">{{ item.confirmation_number }}</td>
              <td class="font-semibold">{{ item.guest }}</td>
              <td class="tabular-nums">{{ item.room }}</td>
              <td>{{ formatDate(item.check_out) }}</td>
              <td>
                <span class="pill" :class="item.guaranteed ? 'tone-ok' : 'tone-bad'">{{ item.guarantee || 'Not guaranteed' }}</span>
              </td>
              <td class="r tabular-nums">{{ money(item.window_a_balance) }}</td>
              <td class="r tabular-nums">{{ money(item.window_b_balance) }}</td>
              <td class="r pr-5 font-semibold tabular-nums" :class="Number(item.total_balance) > 0 && !item.guaranteed ? 'text-[#9c4343]' : ''">
                {{ Number(item.total_balance) > 0 ? money(item.total_balance) : (Number(item.credit) > 0 ? `Credit ${money(item.credit)}` : money(0)) }}
              </td>
            </tr>
            <tr v-if="!filteredFolios.length"><td colspan="8" class="py-10 text-center text-[var(--muted)]">No matching in-house folios.</td></tr>
          </tbody>
        </table>
      </div>
    </section>

    <!-- 5. Tonight's room charges & estimated tax -->
    <section class="panel overflow-hidden">
      <header class="flex flex-wrap items-end justify-between gap-2 border-b border-[var(--rule)] px-5 py-4">
        <div>
          <h2 class="section-title">Tonight’s room charges &amp; applicable tax</h2>
          <p class="hint mt-1">Posted at each night’s own rate for stays continuing past {{ currentDateString }}, with {{ vatPct }}% VAT where applicable.</p>
        </div>
        <span class="hint tabular-nums">{{ inHouse.length }} stay{{ inHouse.length === 1 ? '' : 's' }} in house</span>
      </header>
      <div class="overflow-x-auto">
        <table class="min-w-[800px]">
          <thead><tr><th class="pl-5">ID</th><th>Guest</th><th>Room</th><th>Check-out</th><th>Tonight</th><th class="r">Room rate</th><th class="r">Est. tax</th><th class="r pr-5">Total</th></tr></thead>
          <tbody>
            <tr v-for="item in roomChargesForToday" :key="item.reservation.id">
              <td class="pl-5 text-[var(--muted)]">{{ item.reservation.id }}</td>
              <td class="font-semibold">{{ item.reservation.guest }}</td>
              <td class="tabular-nums">{{ item.reservation.room }}</td>
              <td>{{ formatDate(item.reservation.checkOut) }}</td>
              <td><span class="pill" :class="item.state === 'Charged' ? 'tone-ok' : item.state === 'Will charge' ? 'tone-info' : 'tone-muted'">{{ item.state }}</span></td>
              <td class="r tabular-nums">{{ item.amount ? money(item.amount) : '—' }}</td>
              <td class="r tabular-nums text-[var(--muted)]">{{ item.amount ? (item.reservation.taxExempt ? 'Exempt' : money(item.tax)) : '—' }}</td>
              <td class="r pr-5 font-semibold tabular-nums">{{ item.amount ? money(item.amount + item.tax) : '—' }}</td>
            </tr>
            <tr v-if="inHouse.length === 0"><td colspan="8" class="py-10 text-center text-[var(--muted)]">No guests are currently in house.</td></tr>
          </tbody>
        </table>
      </div>
    </section>

    <!-- 6. Night audit history -->
    <section class="panel overflow-hidden">
      <header class="flex flex-wrap items-center justify-between gap-2 border-b border-[var(--rule)] px-5 py-4">
        <div>
          <h2 class="flex items-center gap-2 section-title"><History :size="15" class="text-[var(--plum)]" /> Night audit history</h2>
          <p class="hint mt-1">Completed end-of-day closes with revenue, tax, payments, no-shows, and downloadable audit reports.</p>
        </div>
        <span class="hint tabular-nums">{{ nightAuditRuns.length }} closed date{{ nightAuditRuns.length === 1 ? '' : 's' }}</span>
      </header>
      <div class="overflow-x-auto">
        <table class="min-w-[880px]">
          <thead><tr><th class="pl-5">Business date</th><th>Advanced to</th><th class="r">Room</th><th class="r">Other &amp; fees</th><th class="r">Tax</th><th class="r">Payments</th><th class="r">No-shows</th><th>Closed by</th><th class="r pr-5">Report</th></tr></thead>
          <tbody>
            <tr v-for="run in nightAuditRuns" :key="run.id">
              <td class="pl-5 font-semibold">{{ formatDate(run.businessDate) }}</td>
              <td>{{ formatDate(run.nextBusinessDate) }}</td>
              <td class="r tabular-nums">{{ money(run.roomCharges) }}</td>
              <td class="r tabular-nums">{{ money(run.otherCharges + (run.policyFees || 0)) }}</td>
              <td class="r tabular-nums">{{ money(run.tax) }}</td>
              <td class="r tabular-nums">{{ money(run.payments) }}</td>
              <td class="r tabular-nums">{{ run.noShows.length }}</td>
              <td>{{ run.completedBy || '—' }} <span class="text-xs text-[var(--muted)]">· {{ formatHotelDate(run.completedAt, { dateStyle: 'short' }) }}</span></td>
              <td class="r pr-5">
                <div class="flex justify-end gap-1.5">
                  <button class="btn btn-sm" @click="reportTarget = { kind: 'run', run }">View</button>
                  <button class="btn btn-sm" @click="downloadReportCsv({ kind: 'run', run })">CSV</button>
                </div>
              </td>
            </tr>
            <tr v-if="!nightAuditRuns.length"><td colspan="9" class="py-10 text-center text-[var(--muted)]">No closed business dates yet.</td></tr>
          </tbody>
        </table>
      </div>
    </section>

    <section v-if="latestRun" class="flex flex-wrap items-center justify-between gap-3 border-t border-[var(--rule)] pt-4 text-sm text-[var(--muted)]">
      <span class="flex items-center gap-2"><Clock3 :size="13" class="text-[var(--plum)]" /> Last close: {{ formatDate(latestRun.businessDate) }} · {{ latestRun.noShows.length }} no-show{{ latestRun.noShows.length === 1 ? '' : 's' }} · completed by {{ latestRun.completedBy || 'Staff' }}</span>
      <span>Business date advanced <strong class="font-semibold text-[var(--ink)]">{{ formatDate(latestRun.businessDate) }} <ArrowRight :size="12" class="inline" /> {{ formatDate(latestRun.nextBusinessDate) }}</strong></span>
    </section>
  </section>

  <!-- Close day confirmation modal -->
  <div v-if="showConfirm" class="ledger backdrop" @click.self="showConfirm = false">
    <section class="dialog w-[min(520px,calc(100vw-32px))] p-6" role="dialog" aria-modal="true" aria-labelledby="audit-confirm-title">
      <div class="flex items-start justify-between gap-4">
        <div>
          <p class="text-sm text-[var(--muted)]">Night audit · close business date</p>
          <h2 id="audit-confirm-title" class="display mt-1 text-2xl leading-tight font-semibold">Close {{ currentDateString }}?</h2>
        </div>
        <button class="icon-btn" aria-label="Close confirmation" @click="showConfirm = false"><X :size="16" /></button>
      </div>
      <p class="mt-3 text-sm leading-6 text-[var(--muted)]">The checklist is complete. This posts tonight’s room charges at each night’s rate, records {{ vatPct }}% VAT on the day’s postings, and advances the business date to {{ formatDate(nextDate(businessDate)) }}. It cannot be undone.</p>
      <div class="my-5 grid grid-cols-3 gap-4 border-y border-[var(--rule)] py-4">
        <div><p class="stat-label">Room nights</p><p class="display stat-sm">{{ pendingRoomCharges.length }}</p></div>
        <div><p class="stat-label">Room (pre-tax)</p><p class="display stat-sm">{{ money(pendingRoomTotal) }}</p></div>
        <div><p class="stat-label">Day VAT ({{ vatPct }}%)</p><p class="display stat-sm">{{ money(projectedTax) }}</p></div>
      </div>
      <p v-if="auditError" class="mb-3 flex items-center gap-2 text-sm text-[#9c4343]"><AlertTriangle :size="13" />{{ auditError }}</p>
      <footer class="flex justify-end gap-2">
        <button class="btn" @click="showConfirm = false">Review again</button>
        <button class="btn btn-primary" :disabled="busy" @click="runAudit"><Check :size="13" /> Post charges &amp; close day</button>
      </footer>
    </section>
  </div>

  <!-- Audit report & run history inspector modal -->
  <div v-if="reportTarget" class="ledger backdrop" @click.self="reportTarget = null">
    <section class="dialog w-[min(760px,calc(100vw-32px))] p-6" role="dialog" aria-modal="true" aria-labelledby="audit-report-title">
      <div class="flex items-start justify-between gap-4 border-b border-[var(--rule)] pb-4">
        <div>
          <p class="text-sm text-[var(--muted)]">{{ property?.name || 'Hotel Front Office' }} · Night audit report</p>
          <h2 id="audit-report-title" class="display mt-1 text-2xl font-semibold">
            {{ reportTarget.kind === 'run' ? `End-of-day audit · ${formatDate(reportTarget.run.businessDate)}` : `Pre-close audit report · ${currentDateString}` }}
          </h2>
        </div>
        <button class="icon-btn" aria-label="Close report" @click="reportTarget = null"><X :size="16" /></button>
      </div>

      <div class="mt-4 space-y-5 overflow-y-auto pr-1">
        <template v-if="reportTarget.kind === 'run'">
          <div class="grid grid-cols-2 gap-4 rounded-lg border border-[var(--rule)] bg-[#fcfbfd] p-4 text-sm sm:grid-cols-4">
            <div><span class="hint block">Business date</span><strong>{{ formatDate(reportTarget.run.businessDate) }}</strong></div>
            <div><span class="hint block">Advanced to</span><strong>{{ formatDate(reportTarget.run.nextBusinessDate) }}</strong></div>
            <div><span class="hint block">Closed by</span><strong>{{ reportTarget.run.completedBy || '—' }}</strong></div>
            <div><span class="hint block">Closed at</span><strong>{{ formatHotelDate(reportTarget.run.completedAt, { dateStyle: 'medium' }) }} {{ formatHotelTime(reportTarget.run.completedAt, { hour: 'numeric', minute: '2-digit' }) }}</strong></div>
          </div>
          <div class="overflow-x-auto">
            <table>
              <thead><tr><th class="pl-0">Summary line</th><th class="r pr-0">Amount</th></tr></thead>
              <tbody>
                <tr><td class="pl-0">Room charges</td><td class="r pr-0 tabular-nums">{{ money(summarizeAuditRun(reportTarget.run).roomCharges) }}</td></tr>
                <tr><td class="pl-0">Other charges</td><td class="r pr-0 tabular-nums">{{ money(summarizeAuditRun(reportTarget.run).otherCharges) }}</td></tr>
                <tr><td class="pl-0">Policy fees (no-show &amp; late cancel)</td><td class="r pr-0 tabular-nums">{{ money(summarizeAuditRun(reportTarget.run).policyFees) }}</td></tr>
                <tr><td class="pl-0">Tax</td><td class="r pr-0 tabular-nums">{{ money(summarizeAuditRun(reportTarget.run).tax) }}</td></tr>
                <tr class="font-semibold"><td class="pl-0">Total charges &amp; tax</td><td class="r pr-0 tabular-nums">{{ money(summarizeAuditRun(reportTarget.run).totalCharges) }}</td></tr>
                <tr><td class="pl-0">Payments received</td><td class="r pr-0 tabular-nums">{{ money(summarizeAuditRun(reportTarget.run).payments) }}</td></tr>
                <tr class="ledger-total font-semibold"><td class="pl-0">Net for the day</td><td class="r pr-0 tabular-nums">{{ money(summarizeAuditRun(reportTarget.run).netDay) }}</td></tr>
              </tbody>
            </table>
          </div>
          <div v-if="reportTarget.run.checklist?.length">
            <h3 class="mb-2 text-xs font-semibold uppercase tracking-wider text-[var(--muted)]">Checklist snapshot</h3>
            <ul class="divide-y divide-[var(--rule)] rounded-lg border border-[var(--rule)] text-sm">
              <li v-for="step in reportTarget.run.checklist" :key="step.step" class="flex justify-between px-3.5 py-2">
                <span>{{ step.step }}</span>
                <span class="font-medium text-[#3e7752]">{{ step.result }}</span>
              </li>
            </ul>
          </div>
          <div>
            <h3 class="mb-2 text-xs font-semibold uppercase tracking-wider text-[var(--muted)]">No-shows recorded ({{ reportTarget.run.noShows.length }})</h3>
            <p v-if="!reportTarget.run.noShows.length" class="text-sm text-[var(--muted)]">None recorded.</p>
            <ul v-else class="flex flex-wrap gap-2">
              <li v-for="item in (reportTarget.run.noShowDetails?.length ? reportTarget.run.noShowDetails : reportTarget.run.noShows.map((code) => ({ confirmationNumber: code, guestName: '' })))" :key="item.confirmationNumber" class="rounded border border-[var(--rule)] px-3 py-1 text-xs">
                <strong>{{ item.confirmationNumber }}</strong><span v-if="item.guestName"> · {{ item.guestName }}</span>
              </li>
            </ul>
          </div>
        </template>

        <template v-else-if="summary">
          <div class="grid grid-cols-2 gap-4 rounded-lg border border-[var(--rule)] bg-[#fcfbfd] p-4 text-sm sm:grid-cols-4">
            <div><span class="hint block">Business date</span><strong>{{ formatDate(summary.business_date) }}</strong></div>
            <div><span class="hint block">Pending room nights</span><strong>{{ summary.revenue.pending_room_count }}</strong></div>
            <div><span class="hint block">Open tills</span><strong>{{ openTills.length }}</strong></div>
            <div><span class="hint block">No-shows today</span><strong>{{ summary.no_shows.length }}</strong></div>
          </div>
          <div class="overflow-x-auto">
            <table>
              <thead><tr><th class="pl-0">Reconciliation line</th><th class="r pr-0">Amount</th></tr></thead>
              <tbody>
                <tr><td class="pl-0">Room charges (posted + pending)</td><td class="r pr-0 tabular-nums">{{ money(summary.revenue.total_room_charges) }}</td></tr>
                <tr><td class="pl-0">Other charges</td><td class="r pr-0 tabular-nums">{{ money(summary.revenue.other_charges) }}</td></tr>
                <tr><td class="pl-0">Policy fees</td><td class="r pr-0 tabular-nums">{{ money(summary.revenue.policy_fees) }}</td></tr>
                <tr><td class="pl-0">Projected VAT ({{ vatPct }}%)</td><td class="r pr-0 tabular-nums">{{ money(summary.revenue.projected_tax) }}</td></tr>
                <tr class="font-semibold"><td class="pl-0">Projected total charges &amp; tax</td><td class="r pr-0 tabular-nums">{{ money(summary.revenue.projected_total_charges) }}</td></tr>
                <tr><td class="pl-0">Payments received ({{ summary.cashier.transactions.length }})</td><td class="r pr-0 tabular-nums">{{ money(summary.revenue.payments_received) }}</td></tr>
                <tr class="ledger-total font-semibold"><td class="pl-0">Net for the day</td><td class="r pr-0 tabular-nums">{{ money(summary.revenue.net_for_day) }}</td></tr>
                <tr><td class="pl-0">Guest ledger (in-house window A)</td><td class="r pr-0 tabular-nums">{{ money(summary.folios.guest_ledger) }}</td></tr>
                <tr><td class="pl-0">City ledger (open invoices)</td><td class="r pr-0 tabular-nums">{{ money(summary.folios.city_ledger) }}</td></tr>
              </tbody>
            </table>
          </div>
          <div v-if="summary.cashier.tills.length">
            <h3 class="mb-2 text-xs font-semibold uppercase tracking-wider text-[var(--muted)]">Cashier till summary</h3>
            <ul class="divide-y divide-[var(--rule)] rounded-lg border border-[var(--rule)] text-sm">
              <li v-for="till in summary.cashier.tills" :key="till.id" class="flex flex-wrap justify-between gap-2 px-3.5 py-2">
                <span><strong>{{ till.name }}</strong> · {{ till.opened_by || '—' }} ({{ till.status }})</span>
                <span class="tabular-nums">Takings {{ money(till.takings) }}<template v-if="till.variance !== null"> · Variance {{ money(till.variance) }}</template></span>
              </li>
            </ul>
          </div>
        </template>
      </div>

      <footer class="mt-5 flex flex-wrap justify-end gap-2 border-t border-[var(--rule)] pt-4">
        <button class="btn" @click="reportTarget = null">Close</button>
        <button class="btn" @click="downloadReportCsv(reportTarget)"><Download :size="13" /> Export CSV</button>
        <button class="btn btn-primary" @click="printReport(reportTarget)"><Printer :size="13" /> Print report</button>
      </footer>
    </section>
  </div>

  <!-- Hidden on screen; style.css makes elements marked print:visible! the only visible page content when printing -->
  <article v-if="printTarget" class="hidden print:visible! print:[&_*]:visible! print:absolute print:inset-0 print:block! print:w-full print:bg-white print:p-[36px] print:text-xs print:text-[#111]">
    <header class="flex justify-between gap-6 border-b-2 border-[#111] pb-3">
      <div>
        <h1 class="text-xl font-bold">{{ property?.name || 'Hotel Front Office' }}</h1>
        <p class="text-sm uppercase tracking-wider">Night Audit End-of-Day Report</p>
      </div>
      <div class="text-right">
        <p><strong>Business date:</strong> {{ printTarget.kind === 'run' ? printTarget.run.businessDate : summary?.business_date }}</p>
        <p v-if="printTarget.kind === 'run'"><strong>Next date:</strong> {{ printTarget.run.nextBusinessDate }}</p>
        <p v-else><strong>Status:</strong> Pre-close reconciliation</p>
      </div>
    </header>

    <template v-if="printTarget.kind === 'run'">
      <p class="mt-4">Completed by <strong>{{ printTarget.run.completedBy || 'Staff' }}</strong> at {{ printTarget.run.completedAt }}</p>
      <table class="mt-3 w-full border-collapse [&_th]:border [&_th]:border-[#999] [&_th]:bg-[#f3f3f3] [&_th]:p-2 [&_th]:text-left [&_td]:border [&_td]:border-[#999] [&_td]:p-2">
        <thead><tr><th>Item</th><th class="text-right">Amount</th></tr></thead>
        <tbody>
          <tr><td>Room charges</td><td class="text-right">{{ money(summarizeAuditRun(printTarget.run).roomCharges) }}</td></tr>
          <tr><td>Other charges</td><td class="text-right">{{ money(summarizeAuditRun(printTarget.run).otherCharges) }}</td></tr>
          <tr><td>Policy fees</td><td class="text-right">{{ money(summarizeAuditRun(printTarget.run).policyFees) }}</td></tr>
          <tr><td>Tax</td><td class="text-right">{{ money(summarizeAuditRun(printTarget.run).tax) }}</td></tr>
          <tr><td><strong>Total charges &amp; tax</strong></td><td class="text-right"><strong>{{ money(summarizeAuditRun(printTarget.run).totalCharges) }}</strong></td></tr>
          <tr><td>Payments received</td><td class="text-right">{{ money(summarizeAuditRun(printTarget.run).payments) }}</td></tr>
          <tr><td><strong>Net for the day</strong></td><td class="text-right"><strong>{{ money(summarizeAuditRun(printTarget.run).netDay) }}</strong></td></tr>
        </tbody>
      </table>
      <div v-if="printTarget.run.checklist?.length" class="mt-4">
        <h2 class="mb-1 font-bold uppercase">Checklist</h2>
        <ul><li v-for="step in printTarget.run.checklist" :key="step.step">{{ step.step }}: {{ step.result }}</li></ul>
      </div>
      <div class="mt-4">
        <h2 class="mb-1 font-bold uppercase">No-shows ({{ printTarget.run.noShows.length }})</h2>
        <p v-if="!printTarget.run.noShows.length">None recorded.</p>
        <ul v-else><li v-for="code in printTarget.run.noShows" :key="code">{{ code }}</li></ul>
      </div>
    </template>

    <template v-else-if="summary">
      <table class="mt-4 w-full border-collapse [&_th]:border [&_th]:border-[#999] [&_th]:bg-[#f3f3f3] [&_th]:p-2 [&_th]:text-left [&_td]:border [&_td]:border-[#999] [&_td]:p-2">
        <thead><tr><th>Reconciliation item</th><th class="text-right">Amount</th></tr></thead>
        <tbody>
          <tr><td>Room charges (posted + {{ summary.revenue.pending_room_count }} pending)</td><td class="text-right">{{ money(summary.revenue.total_room_charges) }}</td></tr>
          <tr><td>Other charges</td><td class="text-right">{{ money(summary.revenue.other_charges) }}</td></tr>
          <tr><td>Policy fees</td><td class="text-right">{{ money(summary.revenue.policy_fees) }}</td></tr>
          <tr><td>Projected VAT ({{ vatPct }}%)</td><td class="text-right">{{ money(summary.revenue.projected_tax) }}</td></tr>
          <tr><td><strong>Projected total charges &amp; tax</strong></td><td class="text-right"><strong>{{ money(summary.revenue.projected_total_charges) }}</strong></td></tr>
          <tr><td>Payments received</td><td class="text-right">{{ money(summary.revenue.payments_received) }}</td></tr>
          <tr><td><strong>Net for the day</strong></td><td class="text-right"><strong>{{ money(summary.revenue.net_for_day) }}</strong></td></tr>
          <tr><td>Guest ledger (in-house)</td><td class="text-right">{{ money(summary.folios.guest_ledger) }}</td></tr>
          <tr><td>City ledger (open invoices)</td><td class="text-right">{{ money(summary.folios.city_ledger) }}</td></tr>
        </tbody>
      </table>
    </template>
  </article>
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
.panel { border: 1px solid var(--rule); border-radius: 10px; background: #fff; }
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
.ledger td, .ledger th { font-size: 14px; }
.ledger .section-title { font-size: 15px; }
</style>
