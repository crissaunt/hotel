<script setup lang="ts">
import { peso } from '@/utils/money'
import { computed, onMounted, ref, watch } from 'vue'
import { CalendarDays, Check, CircleAlert, Clock3, FileText, ListChecks, Plus, Printer, Search, UserRound, X } from '@lucide/vue'
import { reservations } from '@/features/front-office/stores/reservations'
import { currentCashier, openTillFor, pettyExpenses, tillSessions, type CashierShift, type PettyExpense, type TillSession } from '@/features/front-office/stores/cashier'
import { api } from '@/api/frontOffice'
import { cashboxes, cashboxHeldBy, emptyCounts, countTotal, type DenominationCounts } from '@/features/front-office/stores/cashbox'
import CashboxPanel from './CashboxPanel.vue'
import FolioDesk from '@/features/front-office/components/FolioDesk.vue'
import DenominationCount from './DenominationCount.vue'
import { saveAndReload } from '@/features/front-office/stores/frontOfficeData'
import { businessDate } from '@/features/front-office/stores/nightAudit'
import { formatHotelDate, formatHotelTime, hotelHour } from '@/utils/time'

type CashierTab = 'Till' | 'Folios' | 'Cashbox' | 'Petty expense'
type Movement = { at: string; kind: string; detail: string; method: string; amount: number; cash: number }
const tabs: CashierTab[] = ['Till', 'Folios', 'Cashbox', 'Petty expense']
const tillNames = ['Front desk 1', 'Front desk 2', 'Front desk 3']
const shifts: CashierShift[] = ['Morning', 'Afternoon', 'Night']
// "Today" for cashiering is the hotel business date, not the calendar date.
const today = businessDate.value
const activeTab = ref<CashierTab>('Till')
const search = ref('')
const dateFilter = ref<'All dates' | 'Today' | 'Specific date'>('All dates')
const specificDate = ref(today)
const showExpenseForm = ref(false)
const expenseDate = ref(today)
const expenseCategory = ref('Supplies')
const expenseDescription = ref('')
const expensePayee = ref('')
const expenseMethod = ref<'Cash' | 'Mobile money' | 'Card' | 'Bank transfer'>('Cash')
const expenseAmount = ref('')
const expenseReference = ref('')
const expenseNotes = ref('')
const expenseError = ref('')
const voidExpense = ref<PettyExpense | null>(null)
const voidReason = ref('')
const voidError = ref('')
const showOpenTill = ref(false)
const tillBusinessDate = ref(today)
const tillName = ref(tillNames[0]!)
const tillShift = ref<CashierShift>('Morning')
const tillOpeningAmount = ref('')
const tillOpeningNotes = ref('')
const tillError = ref('')
const closingTill = ref<TillSession | null>(null)
const tillClosingAmount = ref('')
const tillVarianceNote = ref('')
const closeTillError = ref('')
const closeResult = ref<TillSession | null>(null)
const detailTill = ref<TillSession | null>(null)
const notice = ref('')
const autoOpeningTill = ref(false)

const myTill = computed(() => openTillFor(currentCashier.value))
const cashboxCount = computed(() => cashboxes.value.length)
const myCashbox = computed(() => cashboxHeldBy(currentCashier.value))
// Closing count by denomination (optional): fills the counted total.
const countByDenomination = ref(false)
const closingCounts = ref<DenominationCounts>(emptyCounts())
watch([closingCounts, countByDenomination], () => {
  if (countByDenomination.value) tillClosingAmount.value = String(countTotal(closingCounts.value))
}, { deep: true })

onMounted(async () => {
  if (myTill.value) return
  autoOpeningTill.value = true
  const error = await saveAndReload(() => api.ensureTillOpen())
  autoOpeningTill.value = false
  if (error) flash(error)
  else flash('Your cashier till opened automatically for this shift.')
})

/** Every cash and non-cash movement taken through one till, newest first. This is the shift report. */
function tillMovements(till: TillSession): Movement[] {
  const rows: Movement[] = []
  for (const reservation of reservations.value) {
    for (const payment of reservation.payments || []) {
      if (payment.tillId !== till.id) continue
      rows.push({ at: payment.receivedAt, kind: 'Folio payment', detail: `${reservation.guest} · ${reservation.id}${payment.window === 'B' ? ' · window B' : ''}`, method: payment.method, amount: payment.amount, cash: payment.method.toLowerCase() === 'cash' ? payment.amount : 0 })
    }
    for (const deposit of reservation.cashBasisDepositReceipts || []) {
      if (deposit.tillId !== till.id) continue
      rows.push({ at: deposit.receivedAt, kind: 'Signing deposit', detail: `${reservation.guest} · ${reservation.id}`, method: deposit.method, amount: deposit.amount, cash: deposit.method.toLowerCase() === 'cash' ? deposit.amount : 0 })
    }
    for (const refund of reservation.cashBasisDepositRefunds || []) {
      if (refund.tillId !== till.id) continue
      rows.push({ at: refund.receivedAt, kind: 'Deposit refund', detail: `${reservation.guest} · ${reservation.id}`, method: refund.method, amount: -refund.amount, cash: refund.method.toLowerCase() === 'cash' ? -refund.amount : 0 })
    }
  }
  for (const expense of pettyExpenses.value) {
    if (expense.tillId !== till.id || expense.status !== 'Recorded') continue
    rows.push({ at: expense.recordedAt, kind: 'Petty expense', detail: `${expense.category} · ${expense.payee}`, method: expense.method, amount: -expense.amount, cash: expense.method === 'Cash' ? -expense.amount : 0 })
  }
  return rows.sort((a, b) => b.at.localeCompare(a.at))
}
function expectedTillCash(till: TillSession) {
  return Math.round((till.openingAmount + tillMovements(till).reduce((sum, row) => sum + row.cash, 0)) * 100) / 100
}
function tillTakings(till: TillSession) {
  return tillMovements(till).filter((row) => row.amount > 0).reduce((sum, row) => sum + row.amount, 0)
}

const todaysTills = computed(() => tillSessions.value.filter((till) => till.businessDate === today))
const todaysMovements = computed(() => todaysTills.value.flatMap((till) => tillMovements(till)))
const paymentTotals = computed(() => {
  const incoming = todaysMovements.value.filter((row) => row.amount > 0)
  const byMethod = (test: (method: string) => boolean) => incoming.filter((row) => test(row.method.toLowerCase())).reduce((sum, row) => sum + row.amount, 0)
  return {
    cash: byMethod((method) => method === 'cash'),
    mobile: byMethod((method) => method.includes('mobile')),
    card: byMethod((method) => method.includes('card')),
    other: byMethod((method) => method !== 'cash' && !method.includes('mobile') && !method.includes('card')),
    received: incoming.reduce((sum, row) => sum + row.amount, 0),
  }
})
const unassignedCashToday = computed(() => reservations.value.flatMap((reservation) => reservation.payments || [])
  .filter((payment) => payment.receivedAt.slice(0, 10) === today && payment.method.toLowerCase() === 'cash' && !payment.tillId)
  .reduce((sum, payment) => sum + payment.amount, 0))
const pettyExpensesToday = computed(() => pettyExpenses.value.filter((expense) => expense.date === today && expense.status === 'Recorded'))
const pettyTotalToday = computed(() => pettyExpensesToday.value.reduce((sum, expense) => sum + expense.amount, 0))
const expectedCashToday = computed(() => todaysTills.value.filter((till) => till.status === 'Open').reduce((sum, till) => sum + expectedTillCash(till), 0))
const varianceToday = computed(() => todaysTills.value.filter((till) => till.status === 'Closed').reduce((sum, till) => sum + (till.variance || 0), 0))
const openTills = computed(() => tillSessions.value.filter((till) => till.status === 'Open'))
const filteredExpenses = computed(() => {
  const query = search.value.trim().toLowerCase()
  return pettyExpenses.value.filter((expense) => {
    const matchesQuery = !query || [expense.id, expense.category, expense.description, expense.payee, expense.reference || '', expense.cashier].some((value) => value.toLowerCase().includes(query))
    const matchesDate = dateFilter.value === 'All dates' || (dateFilter.value === 'Today' ? expense.date === today : expense.date === specificDate.value)
    return matchesQuery && matchesDate
  }).sort((a, b) => b.recordedAt.localeCompare(a.recordedAt))
})
const filteredTills = computed(() => tillSessions.value.filter((item) => (search.value === '' || [item.name, item.openedBy, item.businessDate, item.shift || ''].some((value) => value.toLowerCase().includes(search.value.trim().toLowerCase()))) && (dateFilter.value === 'All dates' || item.businessDate === today)))

function money(value: number) {
  return `${value < 0 ? '−' : ''}${peso(Math.abs(value))}`
}
function formatDate(value: string) {
  return formatHotelDate(value, { day: '2-digit', month: 'short', year: 'numeric' })
}
function formatTime(value: string) {
  return formatHotelTime(value, { hour: 'numeric', minute: '2-digit' })
}
function flash(message: string) {
  notice.value = message
  window.setTimeout(() => { if (notice.value === message) notice.value = '' }, 5000)
}
function resetExpenseForm() {
  expenseDate.value = today
  expenseCategory.value = 'Supplies'
  expenseDescription.value = ''
  expensePayee.value = ''
  expenseMethod.value = 'Cash'
  expenseAmount.value = ''
  expenseReference.value = ''
  expenseNotes.value = ''
  expenseError.value = ''
}
async function recordExpense() {
  expenseError.value = ''
  const amount = Math.round(Number(expenseAmount.value) * 100) / 100
  if (!expenseCategory.value || !expenseDescription.value.trim() || !expensePayee.value.trim() || !Number.isFinite(amount) || amount <= 0) {
    expenseError.value = 'Enter a category, description, payee, and amount greater than zero.'
    return
  }
  // The server records it against the business date and, for cash, against your open till.
  const error = await saveAndReload(() => api.recordPettyExpense({
    category: expenseCategory.value,
    description: expenseDescription.value.trim(),
    payee: expensePayee.value.trim(),
    method: expenseMethod.value,
    amount,
    reference: expenseReference.value.trim() || null,
    notes: expenseNotes.value.trim() || null,
  }))
  if (error) {
    expenseError.value = error
    return
  }
  showExpenseForm.value = false
  resetExpenseForm()
  flash(`${money(amount)} petty expense recorded${expenseMethod.value === 'Cash' ? ' against your till' : ''}.`)
}
function startVoidExpense(expense: PettyExpense) {
  voidExpense.value = expense
  voidReason.value = ''
  voidError.value = ''
}
async function confirmVoidExpense() {
  const expense = voidExpense.value
  if (!expense?.apiId) return
  if (!voidReason.value.trim()) {
    voidError.value = 'Enter a reason to keep the audit record complete.'
    return
  }
  const id = expense.apiId
  const error = await saveAndReload(() => api.voidPettyExpense(id, voidReason.value.trim()))
  if (error) {
    voidError.value = error
    return
  }
  voidExpense.value = null
  voidReason.value = ''
}
function openTillForm() {
  tillBusinessDate.value = today
  tillName.value = tillNames.find((name) => !tillSessions.value.some((till) => till.name === name && till.status === 'Open')) || tillNames[0]!
  const hour = hotelHour()
  tillShift.value = hour < 14 ? 'Morning' : hour < 22 ? 'Afternoon' : 'Night'
  tillOpeningAmount.value = String(myCashbox.value?.float ?? 2000)
  tillOpeningNotes.value = myCashbox.value ? `Float from ${myCashbox.value.name}` : ''
  tillError.value = myTill.value ? `${currentCashier.value} already has ${myTill.value.name} open. Close it before opening another.` : ''
  showOpenTill.value = true
}
async function createTill() {
  const openingAmount = Math.round(Number(tillOpeningAmount.value) * 100) / 100
  if (!Number.isFinite(openingAmount) || openingAmount < 0) {
    tillError.value = 'Enter the opening cash amount you counted into the drawer.'
    return
  }
  const error = await saveAndReload(() => api.openTill({ name: tillName.value, shift: tillShift.value, opening_amount: openingAmount, opening_notes: tillOpeningNotes.value.trim() || undefined }))
  if (error) {
    tillError.value = error
    return
  }
  showOpenTill.value = false
  flash(`${tillName.value} opened by ${currentCashier.value} with a ${money(openingAmount)} float.`)
}
function startCloseTill(till: TillSession) {
  closingTill.value = till
  tillClosingAmount.value = ''
  tillVarianceNote.value = ''
  closeTillError.value = ''
  countByDenomination.value = false
  closingCounts.value = emptyCounts()
}
async function closeTill() {
  const till = closingTill.value
  if (!till?.apiId) return
  const closingAmount = Math.round(Number(tillClosingAmount.value) * 100) / 100
  if (tillClosingAmount.value === '' || !Number.isFinite(closingAmount) || closingAmount < 0) {
    closeTillError.value = 'Count the drawer and enter the cash you counted.'
    return
  }
  // Blind close: the server compares the count with what it expected and reveals the difference only now.
  const tillId = till.apiId
  let closed: TillSession | null = null
  const error = await saveAndReload(async () => {
    const result = await api.closeTill(tillId, closingAmount, tillVarianceNote.value.trim() || undefined)
    closed = { ...till, status: 'Closed', closingAmount, expectedAmount: Number(result.expected_amount), variance: Number(result.variance), varianceNote: result.variance_note || undefined, closedBy: currentCashier.value, closedAt: result.closed_at || undefined }
  })
  if (error) {
    closeTillError.value = error
    return
  }
  closingTill.value = null
  closeResult.value = closed
}
function printExpenses() {
  window.print()
}
</script>

<template>
  <section class="ledger space-y-6">
    <header class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
      <div>
        <h1 class="display text-3xl leading-tight font-semibold text-[var(--plum)]">Cashiering</h1>
        <p class="mt-1.5 max-w-[60ch] text-sm text-[var(--muted)]">Manage front desk tills and track petty cash expenses.</p>
      </div>
      <div class="flex flex-wrap items-center gap-x-5 gap-y-2 text-sm">
        <span class="text-[var(--muted)]">Signed in as <strong class="font-semibold text-[var(--ink)]">{{ currentCashier }}</strong></span>
        <span class="inline-flex items-center gap-2" :class="myTill ? 'text-[#2f6043]' : 'text-[#8a6234]'"><Clock3 :size="14" /> {{ myTill ? `${myTill.name} · ${myTill.shift} shift open` : autoOpeningTill ? 'Opening your shift till…' : 'No till open' }}</span>
      </div>
    </header>

    <p v-if="notice" role="status" class="flex items-center gap-2 border-l-2 border-[#4f8a66] bg-[#f2f8f4] px-4 py-2.5 text-sm text-[#2f6043]"><Check :size="15" />{{ notice }}</p>

    <div class="panel overflow-hidden">
      <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[var(--rule)] px-3">
        <div role="tablist" aria-label="Cashiering views" class="flex gap-1">
          <button v-for="tab in tabs" :key="tab" role="tab" :aria-selected="activeTab === tab" class="tab" :class="activeTab === tab ? 'tab-on' : ''" @click="activeTab = tab">
            {{ tab }}<span class="tab-count">{{ tab === 'Till' ? tillSessions.length : tab === 'Folios' ? reservations.filter((item) => item.status === 'In house').length : tab === 'Cashbox' ? cashboxCount : pettyExpenses.length }}</span>
          </button>
        </div>
        <div class="py-2">
          <button v-if="activeTab === 'Till' && !myTill && !autoOpeningTill" class="btn btn-primary" @click="openTillForm"><Plus :size="14" /> Open till</button>
          <div v-else-if="activeTab === 'Till' || activeTab === 'Petty expense'" class="flex gap-2">
            <button class="btn" @click="printExpenses"><Printer :size="14" /> Print</button>
            <button class="btn btn-primary" @click="showExpenseForm = true; resetExpenseForm()"><Plus :size="14" /> Record petty expense</button>
          </div>
        </div>
      </div>

      <CashboxPanel v-if="activeTab === 'Cashbox'" @notice="flash" />
      <FolioDesk v-else-if="activeTab === 'Folios'" @notice="flash" />

      <template v-else-if="activeTab === 'Till'">
        <div class="flex flex-col gap-3 border-b border-[var(--rule)] px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
          <label class="relative block w-full sm:w-[300px]">
            <span class="sr-only">Search till records</span>
            <Search :size="14" class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-[#8a8192]" />
            <input v-model="search" class="input pl-9" placeholder="Search cashier or business date" />
          </label>
          <div class="flex flex-wrap items-center gap-1">
            <span class="mr-2 text-xs text-[var(--muted)]">Date</span>
            <button v-for="dateOption in (['All dates', 'Today'] as const)" :key="dateOption" class="chip" :class="dateFilter === dateOption ? 'chip-on' : ''" @click="dateFilter = dateOption">{{ dateOption }}</button>
          </div>
        </div>

        <section class="space-y-4 border-b border-[var(--rule)] px-5 py-6">
          <h2 class="section-title">Takings through tills · {{ formatDate(today) }}</h2>
          <div class="grid grid-cols-2 gap-x-8 gap-y-5 sm:grid-cols-3 lg:grid-cols-5">
            <div><p class="stat-label">Cash in open drawers</p><p class="display stat-sm">{{ money(expectedCashToday) }}</p></div>
            <div><p class="stat-label">Received</p><p class="display stat-sm">{{ money(paymentTotals.received) }}</p></div>
            <div><p class="stat-label">Cash</p><p class="display stat-sm">{{ money(paymentTotals.cash) }}</p></div>
            <div><p class="stat-label">Card</p><p class="display stat-sm">{{ money(paymentTotals.card) }}</p></div>
            <div><p class="stat-label">Mobile money</p><p class="display stat-sm">{{ money(paymentTotals.mobile) }}</p></div>
            <div><p class="stat-label">Other</p><p class="display stat-sm">{{ money(paymentTotals.other) }}</p></div>
            <div><p class="stat-label">Petty expenses</p><p class="display stat-sm text-[#9c4343]">{{ money(pettyTotalToday) }}</p></div>
            <div><p class="stat-label">Open tills</p><p class="display stat-sm">{{ openTills.length }}</p></div>
            <div><p class="stat-label">Over / short (closed tills)</p><p class="display stat-sm" :class="varianceToday < -0.005 ? 'text-[#9c4343]' : varianceToday > 0.005 ? 'text-[#8a6234]' : 'text-[#3f7a54]'">{{ money(varianceToday) }}</p></div>
            <div><p class="stat-label">Cash not linked to a till</p><p class="display stat-sm" :class="unassignedCashToday > 0 ? 'text-[#9c4343]' : ''">{{ money(unassignedCashToday) }}</p></div>
          </div>
          <p class="hint max-w-[80ch]">Each payment is stamped with the cashier who took it and their open till. A till’s expected cash = its opening float + cash it took − cash it paid out. Expected cash stays hidden until the cashier has counted the drawer.</p>
        </section>

        <div class="overflow-x-auto">
          <table class="min-w-[980px]">
            <thead>
              <tr>
                <th>Business date</th>
                <th>Till</th>
                <th>Shift</th>
                <th>Cashier</th>
                <th>Status</th>
                <th class="r">Opening float</th>
                <th class="r">Taken</th>
                <th class="r">Expected cash</th>
                <th class="r">Counted</th>
                <th class="r">Over / short</th>
                <th class="pr-5 text-right">Action</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="till in filteredTills" :key="till.id">
                <td class="text-[var(--muted)]">{{ formatDate(till.businessDate) }}</td>
                <td class="font-medium">{{ till.name }}</td>
                <td class="text-[var(--muted)]">{{ till.shift || '—' }}</td>
                <td class="text-[var(--muted)]">{{ till.openedBy }}<span v-if="till.openedBy === currentCashier" class="tag ml-2">You</span></td>
                <td><span class="pill" :class="till.status === 'Open' ? 'tone-info' : 'tone-warn'">{{ till.status }}</span></td>
                <td class="r tabular-nums">{{ money(till.openingAmount) }}</td>
                <td class="r tabular-nums">{{ money(tillTakings(till)) }}</td>
                <td class="r tabular-nums text-[var(--muted)]">{{ till.status === 'Closed' ? money(till.expectedAmount ?? 0) : 'Hidden until count' }}</td>
                <td class="r tabular-nums">{{ till.closingAmount === undefined ? '—' : money(till.closingAmount) }}</td>
                <td class="r font-semibold tabular-nums" :class="(till.variance || 0) < -0.005 ? 'text-[#9c4343]' : (till.variance || 0) > 0.005 ? 'text-[#8a6234]' : 'text-[#3f7a54]'">{{ till.variance === undefined ? '—' : money(till.variance) }}</td>
                <td class="pr-5 text-right">
                  <div class="flex justify-end gap-2">
                    <button class="btn btn-sm" @click="detailTill = till"><ListChecks :size="12" /> Shift report</button>
                    <button v-if="till.status === 'Open' && till.openedBy === currentCashier" class="btn btn-primary btn-sm" @click="startCloseTill(till)">Count &amp; close</button>
                    <span v-else-if="till.status === 'Open'" class="hint self-center">Only {{ till.openedBy }} can close</span>
                  </div>
                </td>
              </tr>
              <tr v-if="filteredTills.length === 0">
                <td colspan="11" class="py-14 text-center">
                  <p class="font-medium">No till sessions recorded</p>
                  <p class="hint mt-1">Open a till to record the starting cash float.</p>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </template>

      <template v-else>
        <div class="flex flex-col gap-3 border-b border-[var(--rule)] px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
          <div class="flex flex-wrap items-center gap-3">
            <label class="relative block w-full sm:w-[300px]">
              <span class="sr-only">Search petty expenses</span>
              <Search :size="14" class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-[#8a8192]" />
              <input v-model="search" class="input pl-9" placeholder="Search expense, payee, reference" />
            </label>
            <span class="hint tabular-nums">{{ filteredExpenses.length }} records</span>
          </div>
          <div class="flex flex-wrap items-center gap-1">
            <span class="mr-2 text-xs text-[var(--muted)]">Date</span>
            <button v-for="dateOption in (['All dates', 'Today', 'Specific date'] as const)" :key="dateOption" class="chip" :class="dateFilter === dateOption ? 'chip-on' : ''" @click="dateFilter = dateOption">{{ dateOption }}</button>
            <label v-if="dateFilter === 'Specific date'" class="ml-2"><span class="sr-only">Expense date</span><input v-model="specificDate" type="date" class="input w-[150px]" /></label>
          </div>
        </div>

        <div class="grid grid-cols-2 gap-x-8 gap-y-5 border-b border-[var(--rule)] px-5 py-5 sm:grid-cols-4">
          <div><p class="stat-label">Recorded expenses</p><p class="display stat-sm">{{ filteredExpenses.filter((item) => item.status === 'Recorded').length }}</p></div>
          <div><p class="stat-label">Total outflow</p><p class="display stat-sm">{{ money(filteredExpenses.filter((item) => item.status === 'Recorded').reduce((sum, item) => sum + item.amount, 0)) }}</p></div>
          <div><p class="stat-label">Paid in cash</p><p class="display stat-sm">{{ money(filteredExpenses.filter((item) => item.status === 'Recorded' && item.method === 'Cash').reduce((sum, item) => sum + item.amount, 0)) }}</p></div>
          <div><p class="stat-label">Voided</p><p class="display stat-sm">{{ filteredExpenses.filter((item) => item.status === 'Voided').length }}</p></div>
        </div>

        <div class="overflow-x-auto">
          <table class="min-w-[980px]">
            <thead>
              <tr>
                <th>Date</th>
                <th>Reference</th>
                <th>Category / description</th>
                <th>Payee</th>
                <th>Method</th>
                <th>Cashier</th>
                <th class="r">Amount</th>
                <th>Status</th>
                <th class="pr-5"><span class="sr-only">Actions</span></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="expense in filteredExpenses" :key="expense.id" :class="expense.status === 'Voided' ? 'text-[#9a919f]' : ''">
                <td class="text-[var(--muted)]">{{ formatDate(expense.date) }}</td>
                <td class="text-[var(--plum)] tabular-nums">{{ expense.reference || expense.id }}</td>
                <td class="whitespace-normal">
                  <span class="block font-medium">{{ expense.category }}</span>
                  <span class="block text-xs text-[var(--muted)]">{{ expense.description }}<span v-if="expense.voidReason"> · Void: {{ expense.voidReason }}</span></span>
                </td>
                <td>{{ expense.payee }}</td>
                <td class="text-[var(--muted)]">{{ expense.method }}</td>
                <td class="text-[var(--muted)]">{{ expense.cashier }}</td>
                <td class="r font-semibold tabular-nums" :class="expense.status === 'Voided' ? 'line-through' : 'text-[#9c4343]'">{{ money(expense.amount) }}</td>
                <td><span class="pill" :class="expense.status === 'Voided' ? 'tone-muted' : 'tone-ok'">{{ expense.status }}</span></td>
                <td class="pr-5 text-right"><button v-if="expense.status === 'Recorded'" class="btn btn-sm btn-danger" @click="startVoidExpense(expense)">Void record</button></td>
              </tr>
              <tr v-if="filteredExpenses.length === 0">
                <td colspan="9" class="py-14 text-center">
                  <p class="font-medium">No petty expenses recorded</p>
                  <p class="hint mt-1">Use Record petty expense to add a cash or other payment outflow.</p>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </template>
    </div>
  </section>

  <div v-if="showExpenseForm" class="ledger backdrop" @click.self="showExpenseForm = false">
    <section class="dialog w-[min(620px,calc(100vw-32px))]" role="dialog" aria-modal="true" aria-labelledby="expense-title">
      <header class="flex items-start justify-between gap-4 border-b border-[var(--rule)] px-6 py-5">
        <div>
          <p class="text-sm text-[var(--muted)]">Cash control</p>
          <h2 id="expense-title" class="display mt-1 text-2xl leading-tight font-semibold">Record petty expense</h2>
          <p class="mt-1 text-sm text-[var(--muted)]">Record an expense and keep the receipt details on file.</p>
        </div>
        <button class="icon-btn" aria-label="Close expense form" @click="showExpenseForm = false"><X :size="16" /></button>
      </header>
      <div class="grid grid-cols-1 gap-4 overflow-y-auto px-6 py-5 sm:grid-cols-2">
        <label class="field">Business date
          <input :value="businessDate" type="date" class="input" disabled title="Expenses are recorded on the current business date" />
        </label>
        <label class="field">Category
          <select v-model="expenseCategory" class="select"><option>Supplies</option><option>Food &amp; beverage</option><option>Transport</option><option>Maintenance</option><option>Guest amenity</option><option>Staff expense</option><option>Other</option></select>
        </label>
        <label class="field sm:col-span-2">Description
          <input v-model="expenseDescription" class="input" placeholder="What was purchased or paid for?" />
        </label>
        <label class="field">Paid to
          <input v-model="expensePayee" class="input" placeholder="Vendor or recipient" />
        </label>
        <label class="field">Amount (₱)
          <input v-model="expenseAmount" class="input tabular-nums" type="number" min="0.01" step="0.01" placeholder="0.00" />
        </label>
        <label class="field">Payment method
          <select v-model="expenseMethod" class="select"><option>Cash</option><option>Mobile money</option><option>Card</option><option>Bank transfer</option></select>
        </label>
        <label class="field">Receipt / reference
          <input v-model="expenseReference" class="input" placeholder="Receipt number (optional)" />
        </label>
        <label class="field sm:col-span-2">Notes
          <textarea v-model="expenseNotes" class="input h-20 py-2" placeholder="Optional notes for the cashier log"></textarea>
        </label>
        <p v-if="expenseError" class="sm:col-span-2 text-sm text-[#9c4343]">{{ expenseError }}</p>
      </div>
      <footer class="flex justify-end gap-2 border-t border-[var(--rule)] px-6 py-4">
        <button class="btn" @click="showExpenseForm = false">Cancel</button>
        <button class="btn btn-primary" @click="recordExpense"><Check :size="14" /> Record expense</button>
      </footer>
    </section>
  </div>

  <div v-if="voidExpense" class="ledger backdrop" @click.self="voidExpense = null">
    <section class="dialog w-[min(460px,calc(100vw-32px))] p-6" role="dialog" aria-modal="true" aria-labelledby="void-expense-title">
      <h2 id="void-expense-title" class="display text-2xl font-semibold">Void petty expense?</h2>
      <p class="mt-2 text-sm text-[var(--muted)]">{{ voidExpense.id }} · {{ voidExpense.description }} · {{ money(voidExpense.amount) }}</p>
      <label class="field mt-5">Reason
        <input v-model="voidReason" class="input" placeholder="Reason required; the record is kept" />
      </label>
      <p v-if="voidError" class="mt-2 text-sm text-[#9c4343]">{{ voidError }}</p>
      <div class="mt-6 flex justify-end gap-2">
        <button class="btn" @click="voidExpense = null">Cancel</button>
        <button class="btn btn-danger" @click="confirmVoidExpense">Void record</button>
      </div>
    </section>
  </div>

  <div v-if="showOpenTill" class="ledger backdrop" @click.self="showOpenTill = false">
    <section class="dialog w-[min(620px,calc(100vw-32px))]" role="dialog" aria-modal="true" aria-labelledby="open-till-title">
      <header class="flex items-start justify-between gap-4 border-b border-[var(--rule)] px-6 py-5">
        <div>
          <p class="text-sm text-[var(--muted)]">Shift control</p>
          <h2 id="open-till-title" class="display mt-1 text-2xl leading-tight font-semibold">Open front desk till</h2>
        </div>
        <button class="icon-btn" aria-label="Close till form" @click="showOpenTill = false"><X :size="16" /></button>
      </header>
      <div class="grid grid-cols-1 gap-4 overflow-y-auto px-6 py-5 sm:grid-cols-2">
        <p class="sm:col-span-2 border-l-2 border-[var(--plum)] bg-[var(--plum-wash)] px-4 py-2.5 text-sm">Cashier: <strong>{{ currentCashier }}</strong>. Every payment you take while this till is open will be counted against it.<template v-if="myCashbox"> Float taken from your cashbox, <strong>{{ myCashbox.name }}</strong>.</template></p>
        <label class="field">Business date
          <input :value="businessDate" type="date" class="input" disabled title="Tills open on the current business date" />
        </label>
        <label class="field">Shift
          <select v-model="tillShift" class="select"><option v-for="shift in shifts" :key="shift">{{ shift }}</option></select>
        </label>
        <label class="field">Till
          <select v-model="tillName" class="select"><option v-for="name in tillNames" :key="name">{{ name }}</option></select>
        </label>
        <label class="field">Opening float (₱)
          <input v-model="tillOpeningAmount" class="input tabular-nums" type="number" min="0" step="0.01" placeholder="0.00" />
        </label>
        <label class="field sm:col-span-2">Notes (optional)
          <input v-model="tillOpeningNotes" class="input" placeholder="Opening float notes" />
        </label>
        <p v-if="tillError" class="sm:col-span-2 text-sm text-[#9c4343]">{{ tillError }}</p>
      </div>
      <footer class="flex justify-end gap-2 border-t border-[var(--rule)] px-6 py-4">
        <button class="btn" @click="showOpenTill = false">Cancel</button>
        <button class="btn btn-primary" @click="createTill"><Check :size="14" /> Open shift</button>
      </footer>
    </section>
  </div>

  <div v-if="closingTill" class="ledger backdrop" @click.self="closingTill = null">
    <section class="dialog w-[min(460px,calc(100vw-32px))] p-6" role="dialog" aria-modal="true" aria-labelledby="close-till-title">
      <p class="text-sm text-[var(--muted)]">Blind count</p>
      <h2 id="close-till-title" class="display mt-1 text-2xl font-semibold">Count and close {{ closingTill.name }}</h2>
      <p class="mt-2 text-sm leading-5 text-[var(--muted)]">Count the cash in the drawer, including the {{ money(closingTill.openingAmount) }} float. The expected amount is shown only after you enter your count, so the count stays honest.</p>
      <label class="mt-5 flex items-center gap-2 text-sm text-[var(--muted)]"><input v-model="countByDenomination" type="checkbox" class="accent-[#35004b]" /> Count by denomination</label>
      <div v-if="countByDenomination" class="mt-3">
        <DenominationCount v-model="closingCounts" />
      </div>
      <label class="field mt-5">Cash counted (₱)
        <input v-model="tillClosingAmount" class="input tabular-nums" type="number" min="0" step="0.01" placeholder="0.00" :readonly="countByDenomination" />
      </label>
      <label v-if="closeTillError" class="field mt-4">Explain the difference
        <input v-model="tillVarianceNote" class="input" placeholder="e.g. change given wrongly to room 203" />
      </label>
      <p v-if="closeTillError" class="mt-2 text-sm text-[#9c4343]">{{ closeTillError }}</p>
      <div class="mt-6 flex justify-end gap-2">
        <button class="btn" @click="closingTill = null">Cancel</button>
        <button class="btn btn-primary" @click="closeTill">Submit count &amp; close</button>
      </div>
    </section>
  </div>

  <div v-if="closeResult" class="ledger backdrop" @click.self="closeResult = null">
    <section class="dialog w-[min(460px,calc(100vw-32px))] p-6" role="dialog" aria-modal="true" aria-labelledby="close-result-title">
      <p class="text-sm text-[var(--muted)]">Till closed</p>
      <h2 id="close-result-title" class="display mt-1 text-2xl font-semibold">{{ closeResult.name }} · {{ closeResult.shift }} shift</h2>
      <p class="mt-1 text-sm text-[var(--muted)]">Closed by {{ closeResult.closedBy }}</p>
      <div class="mt-5 grid grid-cols-3 gap-5">
        <div><p class="stat-label">Expected</p><p class="display stat-sm">{{ money(closeResult.expectedAmount || 0) }}</p></div>
        <div><p class="stat-label">Counted</p><p class="display stat-sm">{{ money(closeResult.closingAmount || 0) }}</p></div>
        <div><p class="stat-label">{{ (closeResult.variance || 0) < 0 ? 'Short' : (closeResult.variance || 0) > 0 ? 'Over' : 'Balanced' }}</p><p class="display stat-sm" :class="(closeResult.variance || 0) < -0.005 ? 'text-[#9c4343]' : 'text-[#3f7a54]'">{{ money(closeResult.variance || 0) }}</p></div>
      </div>
      <p v-if="closeResult.varianceNote" class="mt-4 text-sm text-[var(--muted)]">Note: {{ closeResult.varianceNote }}</p>
      <div class="mt-6 flex justify-end"><button class="btn btn-primary" @click="closeResult = null">Done</button></div>
    </section>
  </div>

  <div v-if="detailTill" class="ledger backdrop" @click.self="detailTill = null">
    <section class="dialog w-[min(680px,calc(100vw-32px))]" role="dialog" aria-modal="true" aria-labelledby="shift-report-title">
      <header class="flex items-start justify-between gap-4 border-b border-[var(--rule)] px-6 py-5">
        <div>
          <p class="text-sm text-[var(--muted)]">Shift report</p>
          <h2 id="shift-report-title" class="display mt-1 text-2xl leading-tight font-semibold">{{ detailTill.name }} · {{ detailTill.shift || 'Shift' }}</h2>
          <p class="mt-1 text-sm text-[var(--muted)]">{{ detailTill.openedBy }} · opened {{ formatTime(detailTill.openedAt) }}<span v-if="detailTill.closedAt"> · closed {{ formatTime(detailTill.closedAt) }}</span></p>
        </div>
        <button class="icon-btn" aria-label="Close shift report" @click="detailTill = null"><X :size="16" /></button>
      </header>
      <div class="flex-1 overflow-y-auto px-2 py-2">
        <table class="min-w-[560px]">
          <thead>
            <tr><th>Time</th><th>Type</th><th>Detail</th><th>Method</th><th class="r">Amount</th></tr>
          </thead>
          <tbody>
            <tr>
              <td>{{ formatTime(detailTill.openedAt) }}</td>
              <td>Opening float</td>
              <td>{{ detailTill.openingNotes || '—' }}</td>
              <td>Cash</td>
              <td class="r tabular-nums">{{ money(detailTill.openingAmount) }}</td>
            </tr>
            <tr v-for="(row, index) in tillMovements(detailTill)" :key="index">
              <td>{{ formatTime(row.at) }}</td>
              <td>{{ row.kind }}</td>
              <td class="whitespace-normal">{{ row.detail }}</td>
              <td>{{ row.method }}</td>
              <td class="r font-semibold tabular-nums" :class="row.amount < 0 ? 'text-[#9c4343]' : 'text-[#3f7a54]'">{{ money(row.amount) }}</td>
            </tr>
            <tr v-if="tillMovements(detailTill).length === 0">
              <td colspan="5" class="py-6 text-center text-[var(--muted)]">No payments taken through this till yet.</td>
            </tr>
          </tbody>
        </table>
      </div>
      <footer class="flex items-center justify-between gap-5 border-t border-[var(--rule)] px-6 py-4 text-sm">
        <span class="text-[var(--muted)]">Taken <span class="font-semibold text-[var(--ink)] tabular-nums">{{ money(tillTakings(detailTill)) }}</span></span>
        <span v-if="detailTill.status === 'Closed'" class="font-semibold tabular-nums">Expected cash {{ money(detailTill.expectedAmount || 0) }}</span>
        <span v-else class="text-[var(--muted)]">Expected cash hidden until count</span>
      </footer>
    </section>
  </div>
</template>


<style scoped src="./cashiering.css"></style>
