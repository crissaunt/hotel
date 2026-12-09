<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { Check, CircleAlert, FileText, LoaderCircle, Plus, Search, ShoppingBag, Undo2, UsersRound, X } from '@lucide/vue'
import { RouterLink } from 'vue-router'
import { canSignOutletCharge, outletChargeTotal, reservations, type FolioCharge, type Reservation } from '@/features/front-office/stores/reservations'

type ChargeRow = { reservation: Reservation; charge: FolioCharge; category: string }
import { api, type ApiServiceCharge } from '@/api/frontOffice'
import { saveAndReload } from '@/features/front-office/stores/frontOfficeData'
import { businessDate } from '@/features/front-office/stores/nightAudit'
import { formatHotelDate } from '@/utils/time'
const today = businessDate.value
const search = ref('')
const dateFilter = ref<'All dates' | 'Today' | 'Specific date'>('All dates')
const specificDate = ref(today)
const categoryFilter = ref('All services')
const showPostForm = ref(false)
const selectedStayId = ref('')
const chargeCategory = ref('Restaurant')
const chargeDescription = ref('Dinner')
const chargeAmount = ref('')
// The service catalogue from the admin portal: picking one fills in its default price (still editable).
const serviceCatalog = ref<ApiServiceCharge[]>([])
const selectedServiceId = ref<number | ''>('')
function applyService(id: number | '') {
  selectedServiceId.value = id
  const service = serviceCatalog.value.find((item) => item.id === id)
  if (!service) return
  chargeDescription.value = service.name
  chargeAmount.value = service.amount ? Number(service.amount).toFixed(2) : ''
}
function onServicePick(event: Event) {
  const value = (event.target as HTMLSelectElement).value
  applyService(value ? Number(value) : '')
}
onMounted(() => {
  api.serviceCharges().then((list) => { serviceCatalog.value = list }).catch(() => undefined)
})
const chargeDate = ref(today)
const chargeReference = ref('')
const chargeOutlet = ref('Restaurant')
const chargeError = ref('')
const voidTarget = ref<ChargeRow | null>(null)
const voidReason = ref('')
const voidError = ref('')
const notice = ref('')

const activeStays = computed(() => reservations.value.filter((stay) => stay.status === 'In house'))
const rows = computed<ChargeRow[]>(() => reservations.value.flatMap((reservation) => (reservation.charges || []).map((charge) => ({ reservation, charge, category: charge.category || inferCategory(charge.description) }))))
const filteredRows = computed(() => rows.value.filter(({ reservation, charge, category }) => {
  if (dateFilter.value === 'Today' && charge.date !== today) return false
  if (dateFilter.value === 'Specific date' && charge.date !== specificDate.value) return false
  if (categoryFilter.value !== 'All services' && category !== categoryFilter.value) return false
  const query = search.value.trim().toLowerCase()
  return !query || [reservation.id, reservation.guest, reservation.billingPerson, reservation.room, charge.description, charge.reference || '', category].some((value) => value.toLowerCase().includes(query))
}).sort((a, b) => b.charge.date.localeCompare(a.charge.date)))
const activeRows = computed(() => rows.value.filter(({ charge }) => isActive(charge)))
const todayRows = computed(() => activeRows.value.filter(({ charge }) => charge.date === today))
const todayRevenue = computed(() => todayRows.value.reduce((sum, { charge }) => sum + charge.amount, 0))
const voidedCount = computed(() => rows.value.filter(({ charge }) => charge.status === 'Voided').length)
const serviceTypes = computed(() => ['All services', ...new Set(rows.value.map((row) => row.category))].sort((a, b) => a === 'All services' ? -1 : a.localeCompare(b)))
const selectedStay = computed(() => reservations.value.find((stay) => stay.id === selectedStayId.value) || null)

function isActive(charge: FolioCharge) { return !['Voided', 'Moved', 'Split'].includes(charge.status || 'Posted') }
function inferCategory(description: string) {
  const text = description.toLowerCase()
  if (text.includes('restaurant') || text.includes('dinner') || text.includes('breakfast') || text.includes('lunch')) return 'Restaurant'
  if (text.includes('laundry')) return 'Laundry'
  if (text.includes('minibar')) return 'Minibar'
  if (text.includes('parking')) return 'Parking'
  if (text.includes('spa')) return 'Spa'
  return 'Other'
}
function formatDate(value: string) { return formatHotelDate(value, { day: '2-digit', month: 'short', year: 'numeric' }) }
function money(value: number) { return `₱${value.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}` }
function isPostable(stay: Reservation) { return stay.status === 'In house' }
function showNewCharge() {
  selectedStayId.value = activeStays.value[0]?.id || ''
  chargeCategory.value = 'Restaurant'
  chargeDescription.value = 'Dinner'
  chargeAmount.value = ''
  selectedServiceId.value = ''
  settleNow.value = false
  payMethod.value = 'Cash'
  payReference.value = ''
  chargeDate.value = today
  chargeOutlet.value = 'Restaurant'
  chargeReference.value = ''
  chargeError.value = ''
  showPostForm.value = true
}
const posting = ref(false)
// Charge to room (pays at checkout) or pay now on the guest's own window.
const settleNow = ref(false)
const payMethod = ref<'Cash' | 'Card' | 'Mobile money' | 'Bank transfer'>('Cash')
const payReference = ref('')
async function postCharge() {
  if (posting.value) return
  chargeError.value = ''
  const stay = selectedStay.value
  const amount = Math.round(Number(chargeAmount.value) * 100) / 100
  if (!stay?.apiId || !isPostable(stay)) { chargeError.value = 'Choose an active reservation to receive this charge.'; return }
  if (!chargeDescription.value.trim()) { chargeError.value = 'Enter a description for the service.'; return }
  if (!Number.isFinite(amount) || amount <= 0) { chargeError.value = 'Enter an amount greater than zero.'; return }
  const chargeTotal = outletChargeTotal(stay, amount)
  if (!canSignOutletCharge(stay, chargeTotal)) {
    chargeError.value = `Signing is not authorized for ₱${chargeTotal.toFixed(2)}. Ask the Desk to take a signing deposit first.`
    return
  }
  // Charges post on the business date; the server routes them to the right billing window.
  const reservationId = stay.apiId
  const description = `${chargeCategory.value} · ${chargeDescription.value.trim()}`
  posting.value = true
  try {
    chargeError.value = await saveAndReload(() => api.postCharge(reservationId, { description, amount, outlet: chargeOutlet.value, reference: chargeReference.value.trim() || undefined }))
    if (chargeError.value) return
    if (settleNow.value) {
      const paymentError = await saveAndReload(() => api.payReservation(reservationId, { window: 'A', method: payMethod.value, amount: chargeTotal, reference: payReference.value.trim() || undefined }))
      if (paymentError) {
        chargeError.value = `The charge is on the folio, but payment was not taken: ${paymentError}`
        return
      }
    }
  } finally {
    posting.value = false
  }
  notice.value = settleNow.value
    ? `${money(chargeTotal)} ${chargeCategory.value.toLowerCase()} charge paid by ${payMethod.value.toLowerCase()} for ${stay.guest}.`
    : `${money(amount)} ${chargeCategory.value.toLowerCase()} charge posted to ${stay.guest}’s folio.`
  showPostForm.value = false
  window.setTimeout(() => { notice.value = '' }, 4000)
}
function startVoid(row: ChargeRow) { voidTarget.value = row; voidReason.value = ''; voidError.value = '' }
async function confirmVoid() {
  if (!voidTarget.value) return
  if (!voidReason.value.trim()) { voidError.value = 'Enter a reason. The void record will be kept in the folio.'; return }
  const entryId = voidTarget.value.charge.apiId
  const description = voidTarget.value.charge.description
  if (!entryId) { voidError.value = 'This charge is not posted yet.'; return }
  voidError.value = await saveAndReload(() => api.voidEntry(entryId, voidReason.value.trim()))
  if (voidError.value) return
  notice.value = `${description} marked void. The folio record was retained.`
  voidTarget.value = null
  window.setTimeout(() => { notice.value = '' }, 4000)
}
</script>

<template>
  <section class="space-y-6 text-[var(--ink)] [--plum:#35004b] [--plum-soft:#f4eef8] [--ink:#22182a] [--muted:#6b6275] [--line:#e6e0eb] [&_button:focus-visible]:outline-2 [&_button:focus-visible]:outline-[var(--plum)] [&_button:focus-visible]:outline-offset-2 [&_input:focus-visible]:outline-2 [&_input:focus-visible]:outline-[var(--plum)] [&_select:focus-visible]:outline-2 [&_select:focus-visible]:outline-[var(--plum)]">
    <header class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
      <div>
        <h1 class="mt-1 text-3xl leading-tight font-bold tracking-[-0.02em] text-[var(--plum)]">Service charges</h1>
        <p class="mt-1.5 max-w-[60ch] text-sm text-[var(--muted)]">Post restaurant, laundry, minibar and other services directly to a guest’s folio.</p>
      </div>
      <button
        type="button"
        class="inline-flex h-11 shrink-0 items-center justify-center gap-2 self-start rounded-md bg-[var(--plum)] px-5 text-sm font-semibold text-white hover:enabled:bg-[#4a0a66] disabled:cursor-not-allowed disabled:opacity-45 sm:self-auto"
        :disabled="activeStays.length === 0"
        @click="showNewCharge"
      >
        <Plus :size="15" /> Post a charge
      </button>
    </header>

    <div v-if="notice" role="status" class="flex items-start gap-3 rounded-md border border-[#cfe3d6] bg-[#f1f8f3] px-4 py-3 text-sm text-[#2f6043]">
      <Check :size="16" class="mt-0.5 shrink-0" />
      <span>{{ notice }}</span>
    </div>

    <!-- Summary -->
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
      <div class="rounded-md border border-[var(--line)] bg-white p-4 ">
        <p class="flex items-center gap-2 text-sm text-[var(--muted)]"><ShoppingBag :size="14" class="text-[var(--plum)]" /> Charges today</p>
        <p class="mt-2 text-2xl leading-none font-bold tabular-nums text-[var(--ink)]">{{ todayRows.length }}</p>
        <p class="mt-1.5 text-xs text-[#8c858f]">Posted to active folios</p>
      </div>
      <div class="rounded-md border border-[var(--line)] bg-white p-4 ">
        <p class="flex items-center gap-2 text-sm text-[var(--muted)]"><FileText :size="14" class="text-[var(--plum)]" /> Service revenue today</p>
        <p class="mt-2 text-2xl leading-none font-bold tabular-nums text-[var(--ink)]">{{ money(todayRevenue) }}</p>
        <p class="mt-1.5 text-xs text-[#8c858f]">Before folio VAT</p>
      </div>
      <div class="rounded-md border border-[var(--line)] bg-white p-4 ">
        <p class="flex items-center gap-2 text-sm text-[var(--muted)]"><CircleAlert :size="14" class="text-[var(--plum)]" /> Voided records</p>
        <p class="mt-2 text-2xl leading-none font-bold tabular-nums text-[var(--ink)]">{{ voidedCount }}</p>
        <p class="mt-1.5 text-xs text-[#8c858f]">Retained for audit trail</p>
      </div>
      <div class="rounded-md border border-[var(--line)] bg-white p-4 ">
        <p class="flex items-center gap-2 text-sm text-[var(--muted)]"><UsersRound :size="14" class="text-[var(--plum)]" /> Active stays</p>
        <p class="mt-2 text-2xl leading-none font-bold tabular-nums text-[var(--ink)]">{{ activeStays.length }}</p>
        <p class="mt-1.5 text-xs text-[#8c858f]">Available folio destinations</p>
      </div>
    </div>

    <!-- Ledger -->
    <section class="overflow-hidden rounded-md border border-[var(--line)] bg-white shadow-[0_1px_2px_rgba(34,24,42,0.04)]">
      <div class="flex flex-col gap-4 border-b border-[var(--line)] px-5 py-4 lg:flex-row lg:items-center lg:justify-between">
        <div>
          <h2 class="text-sm font-semibold text-[#3b3045]">Posted charges</h2>
          <p class="mt-0.5 text-xs text-[#8c858f]">Service charges stay on the guest folio. Void records remain visible.</p>
        </div>
        <RouterLink to="/invoices" class="text-sm font-medium text-[var(--plum)] hover:underline">Open folios &amp; invoices →</RouterLink>
      </div>

      <div class="flex flex-col gap-3 border-b border-[var(--line)] bg-gray-100 px-5 py-3 xl:flex-row xl:items-center xl:justify-between">
        <div class="flex flex-col gap-2 sm:flex-row">
          <label class="relative block w-full sm:w-[300px]">
            <span class="sr-only">Search service charges</span>
            <Search :size="14" class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-[#8c858f]" />
            <input v-model="search" placeholder="Search guest, room, description, reference" class="h-10 w-full rounded-md border border-[var(--line)] bg-white pr-3 pl-9 text-sm text-[var(--ink)] focus:border-[var(--plum)] focus:shadow-[0_0_0_3px_var(--plum-soft)] focus:outline-none" />
          </label>
          <label class="sr-only" for="service-category">Filter by service</label>
          <select id="service-category" v-model="categoryFilter" class="h-10 rounded-md border border-[var(--line)] bg-white px-3 text-sm text-[var(--ink)] focus:border-[var(--plum)] focus:shadow-[0_0_0_3px_var(--plum-soft)] focus:outline-none">
            <option v-for="category in serviceTypes" :key="category">{{ category }}</option>
          </select>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <span class="text-xs text-[#8c858f]">Date</span>
          <div class="inline-flex rounded-md border border-[var(--line)] bg-white p-0.5">
            <button
              v-for="mode in (['All dates', 'Today', 'Specific date'] as const)"
              :key="mode"
              type="button"
              class="h-8 rounded-[5px] px-3 text-sm transition-colors"
              :class="dateFilter === mode ? 'bg-[var(--plum)] font-semibold text-white' : 'text-[var(--muted)] hover:bg-[#f4f0f5]'"
              :aria-pressed="dateFilter === mode"
              @click="dateFilter = mode"
            >{{ mode }}</button>
          </div>
          <input v-if="dateFilter === 'Specific date'" v-model="specificDate" type="date" class="h-9 rounded-md border border-[var(--line)] bg-white px-2.5 text-sm text-[var(--ink)] focus:border-[var(--plum)] focus:shadow-[0_0_0_3px_var(--plum-soft)] focus:outline-none" />
        </div>
      </div>

      <div class="flex items-center justify-between px-5 py-2.5 text-xs text-[#8c858f]">
        <span>{{ filteredRows.length }} charge{{ filteredRows.length === 1 ? '' : 's' }}</span>
        <span class="hidden sm:inline">Each charge shows its service details and folio destination</span>
      </div>

      <div class="overflow-x-auto">
        <table class="w-full min-w-[980px] text-left text-sm">
          <thead class="border-y border-[var(--line)] bg-gray-100 text-xs font-semibold text-[var(--muted)]">
            <tr>
              <th scope="col" class="px-5 py-2.5 font-semibold">Date</th>
              <th scope="col" class="px-5 py-2.5 font-semibold">Guest / stay</th>
              <th scope="col" class="px-5 py-2.5 font-semibold">Room</th>
              <th scope="col" class="px-5 py-2.5 font-semibold">Service</th>
              <th scope="col" class="px-5 py-2.5 font-semibold">Outlet</th>
              <th scope="col" class="px-5 py-2.5 font-semibold">Reference</th>
              <th scope="col" class="px-5 py-2.5 font-semibold">Posted by</th>
              <th scope="col" class="px-5 py-2.5 text-right font-semibold">Amount</th>
              <th scope="col" class="px-5 py-2.5 font-semibold">Status</th>
              <th scope="col" class="px-5 py-2.5"><span class="sr-only">Actions</span></th>
            </tr>
          </thead>
          <tbody class="divide-y divide-[#f0edf1]">
            <tr v-for="row in filteredRows" :key="row.charge.id" class="hover:bg-[#fbf9fc]" :class="!isActive(row.charge) ? 'text-[#98909b]' : 'text-[var(--ink)]'">
              <td class="whitespace-nowrap px-5 py-3 text-[var(--muted)]">{{ formatDate(row.charge.date) }}</td>
              <td class="whitespace-nowrap px-5 py-3">
                <span class="block font-medium">{{ row.reservation.guest }}</span>
                <span class="block text-xs text-[#8c858f]">{{ row.reservation.id }} · {{ row.reservation.billingPerson }}</span>
              </td>
              <td class="whitespace-nowrap px-5 py-3">
                <span class="inline-flex min-w-[32px] justify-center rounded-full bg-[#e4f3e9] px-2 py-0.5 text-xs font-semibold text-[#2f6043]">{{ row.reservation.room }}</span>
              </td>
              <td class="px-5 py-3">
                <span class="inline-flex rounded-full bg-[var(--plum-soft)] px-2.5 py-0.5 text-xs font-semibold text-[var(--plum)]">{{ row.category }}</span>
                <span class="mt-1 block text-xs text-[#837a89]">{{ row.charge.description }}<span v-if="row.charge.voidReason"> · Void: {{ row.charge.voidReason }}</span></span>
              </td>
              <td class="whitespace-nowrap px-5 py-3 text-[var(--muted)]">{{ row.charge.outlet || '—' }}</td>
              <td class="whitespace-nowrap px-5 py-3 text-[var(--muted)]">{{ row.charge.reference || '—' }}</td>
              <td class="whitespace-nowrap px-5 py-3 text-[var(--muted)]">{{ row.charge.postedBy || '—' }}</td>
              <td class="whitespace-nowrap px-5 py-3 text-right font-semibold tabular-nums" :class="isActive(row.charge) ? 'text-[var(--ink)]' : 'line-through text-[#948b98]'">{{ money(row.charge.amount) }}</td>
              <td class="whitespace-nowrap px-5 py-3">
                <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold" :class="!isActive(row.charge) ? 'bg-[#f0edf1] text-[#827b87]' : 'bg-[#e6f3ec] text-[#1f7a55]'">{{ row.charge.status || 'Posted' }}</span>
              </td>
              <td class="whitespace-nowrap px-5 py-3 text-right">
                <button v-if="isActive(row.charge)" type="button" class="inline-flex h-8 items-center gap-1.5 rounded-md border border-[#ead9d7] bg-white px-2.5 text-xs font-medium text-[#a35d5a] hover:bg-[#fcf3f2]" @click="startVoid(row)">
                  <Undo2 :size="12" /> Void
                </button>
              </td>
            </tr>
            <tr v-if="filteredRows.length === 0">
              <td colspan="10" class="px-5 py-14 text-center">
                <ShoppingBag :size="20" class="mx-auto text-[#a79aaf]" />
                <p class="mt-2 text-sm font-medium text-[#3b3045]">No service charges found</p>
                <p class="mt-1 text-sm text-[var(--muted)]">Post a charge to an active guest stay to see it in this ledger.</p>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <!-- Post charge dialog -->
    <div v-if="showPostForm" class="fixed inset-0 z-[60] flex items-center justify-center overflow-y-auto bg-[rgb(34_24_42/40%)] p-4" @click.self="showPostForm = false">
      <section class="max-h-[90vh] w-full max-w-[480px] overflow-y-auto rounded-md border border-[var(--line)] bg-white p-6 text-left text-[var(--ink)] shadow-[0_18px_55px_rgb(34_24_42/18%)]" role="dialog" aria-modal="true" aria-labelledby="post-charge-title">
        <header class="flex items-start justify-between gap-3">
          <div>
            <p class="text-xs font-semibold uppercase tracking-[0.08em] text-[var(--muted)]">Service charges</p>
            <h2 id="post-charge-title" class="mt-1 text-xl font-bold text-[var(--plum)]">Post a service charge</h2>
            <p class="mt-1 text-sm text-[#8c858f]">This charge will appear in the selected stay’s folio and invoice.</p>
          </div>
          <button type="button" class="rounded-md p-1.5 text-[#8c858f] hover:bg-[#f4f0f5]" aria-label="Close charge form" @click="showPostForm = false"><X :size="16" /></button>
        </header>

        <div class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2">
          <label class="block text-sm font-semibold text-[var(--muted)] sm:col-span-2">
            Guest stay
            <select v-model="selectedStayId" class="mt-1.5 block h-10 w-full rounded-md border border-[var(--line)] bg-white px-3 text-sm font-normal text-[var(--ink)] focus:border-[var(--plum)] focus:shadow-[0_0_0_3px_var(--plum-soft)] focus:outline-none">
              <option value="">Choose an active stay</option>
              <option v-for="stay in activeStays" :key="stay.id" :value="stay.id">{{ stay.guest }} · Room {{ stay.room }} · {{ stay.id }} · {{ stay.status }}</option>
            </select>
          </label>

          <div v-if="selectedStay" class="flex flex-wrap items-center justify-between gap-2 rounded-md bg-[var(--plum-soft)] px-3.5 py-2.5 text-sm text-[var(--muted)] sm:col-span-2">
            <span>Billing person <strong class="ml-1 font-semibold text-[var(--ink)]">{{ selectedStay.billingPerson }}</strong></span>
            <span>Stay balance <strong class="ml-1 font-semibold text-[var(--ink)]">{{ money(Math.max(0, selectedStay.rate + selectedStay.otherCharges - (selectedStay.amountPaid || 0))) }}</strong></span>
          </div>

          <label class="block text-sm font-semibold text-[var(--muted)]">
            Service category
            <select v-model="chargeCategory" class="mt-1.5 block h-10 w-full rounded-md border border-[var(--line)] bg-white px-3 text-sm font-normal text-[var(--ink)] focus:border-[var(--plum)] focus:shadow-[0_0_0_3px_var(--plum-soft)] focus:outline-none">
              <option>Restaurant</option><option>Room service</option><option>Laundry</option><option>Minibar</option><option>Parking</option><option>Spa</option><option>Other</option>
            </select>
          </label>
          <label class="block text-sm font-semibold text-[var(--muted)]">
            Outlet / department
            <select v-model="chargeOutlet" class="mt-1.5 block h-10 w-full rounded-md border border-[var(--line)] bg-white px-3 text-sm font-normal text-[var(--ink)] focus:border-[var(--plum)] focus:shadow-[0_0_0_3px_var(--plum-soft)] focus:outline-none">
              <option>Restaurant</option><option>Room service</option><option>Housekeeping</option><option>Front desk</option><option>Spa</option><option>Other</option>
            </select>
          </label>
          <label class="block text-sm font-semibold text-[var(--muted)]">
            Service
            <select :value="selectedServiceId" class="mt-1.5 block h-10 w-full rounded-md border border-[var(--line)] bg-white px-3 text-sm font-normal text-[var(--ink)] focus:border-[var(--plum)] focus:shadow-[0_0_0_3px_var(--plum-soft)] focus:outline-none" @change="onServicePick">
              <option value="">Custom</option>
              <option v-for="service in serviceCatalog" :key="service.id" :value="service.id">{{ service.name }} · ₱{{ service.amount ?? '0.00' }}</option>
            </select>
          </label>
          <label class="block text-sm font-semibold text-[var(--muted)]">
            Description
            <input v-model="chargeDescription" class="mt-1.5 block h-10 w-full rounded-md border border-[var(--line)] bg-white px-3 text-sm font-normal text-[var(--ink)] focus:border-[var(--plum)] focus:shadow-[0_0_0_3px_var(--plum-soft)] focus:outline-none" placeholder="e.g. Dinner, shirt pressing" />
          </label>
          <label class="block text-sm font-semibold text-[var(--muted)]">
            Amount (₱)
            <input v-model="chargeAmount" type="number" min="0.01" step="0.01" placeholder="0.00" class="mt-1.5 block h-10 w-full rounded-md border border-[var(--line)] bg-white px-3 text-sm font-normal text-[var(--ink)] focus:border-[var(--plum)] focus:shadow-[0_0_0_3px_var(--plum-soft)] focus:outline-none" />
          </label>
          <label class="block text-sm font-semibold text-[var(--muted)]">
            Charge date
            <input v-model="chargeDate" type="date" :max="today" class="mt-1.5 block h-10 w-full rounded-md border border-[var(--line)] bg-white px-3 text-sm font-normal text-[var(--ink)] focus:border-[var(--plum)] focus:shadow-[0_0_0_3px_var(--plum-soft)] focus:outline-none" />
          </label>
          <div class="block text-sm font-semibold text-[var(--muted)] sm:col-span-2">
            Payment
            <div class="mt-1.5 grid grid-cols-2 gap-2">
              <button type="button" class="h-10 rounded-md border px-3 text-sm font-medium" :class="!settleNow ? 'border-[var(--plum)] bg-[var(--plum-soft)] text-[var(--plum)]' : 'border-[var(--line)] bg-white text-[var(--ink)]'" @click="settleNow = false">Charge to room</button>
              <button type="button" class="h-10 rounded-md border px-3 text-sm font-medium" :class="settleNow ? 'border-[var(--plum)] bg-[var(--plum-soft)] text-[var(--plum)]' : 'border-[var(--line)] bg-white text-[var(--ink)]'" @click="settleNow = true">Pay now</button>
            </div>
            <p class="mt-1.5 text-xs font-normal text-[#8c858f]">{{ settleNow ? 'Paid now on the guest’s own window, including VAT.' : 'Added to the guest’s folio and settled at checkout.' }}</p>
          </div>
          <template v-if="settleNow">
            <label class="block text-sm font-semibold text-[var(--muted)]">
              Payment method
              <select v-model="payMethod" class="mt-1.5 block h-10 w-full rounded-md border border-[var(--line)] bg-white px-3 text-sm font-normal text-[var(--ink)] focus:border-[var(--plum)] focus:shadow-[0_0_0_3px_var(--plum-soft)] focus:outline-none">
                <option>Cash</option><option>Card</option><option>Mobile money</option><option>Bank transfer</option>
              </select>
            </label>
            <label class="block text-sm font-semibold text-[var(--muted)]">
              Payment reference
              <input v-model="payReference" placeholder="Optional" class="mt-1.5 block h-10 w-full rounded-md border border-[var(--line)] bg-white px-3 text-sm font-normal text-[var(--ink)] focus:border-[var(--plum)] focus:shadow-[0_0_0_3px_var(--plum-soft)] focus:outline-none" />
            </label>
          </template>
          <label class="block text-sm font-semibold text-[var(--muted)]">
            Receipt / reference
            <input v-model="chargeReference" placeholder="Optional receipt number" class="mt-1.5 block h-10 w-full rounded-md border border-[var(--line)] bg-white px-3 text-sm font-normal text-[var(--ink)] focus:border-[var(--plum)] focus:shadow-[0_0_0_3px_var(--plum-soft)] focus:outline-none" />
          </label>
        </div>

        <p v-if="chargeError" class="mt-4 flex items-center gap-2 text-sm text-[#a25454]"><CircleAlert :size="14" />{{ chargeError }}</p>

        <footer class="mt-5 flex flex-col-reverse gap-3 border-t border-[var(--line)] pt-4 sm:flex-row sm:items-center sm:justify-between">
          <p class="text-xs text-[#8c858f]">VAT is calculated in the folio total.</p>
          <div class="flex gap-2">
            <button type="button" class="h-10 rounded-md border border-[var(--line)] bg-white px-4 text-sm font-medium text-[var(--ink)] hover:bg-[#f7f5f9]" @click="showPostForm = false">Cancel</button>
            <button type="button" :disabled="posting" class="inline-flex h-10 items-center gap-2 rounded-md bg-[var(--plum)] px-4 text-sm font-semibold text-white hover:enabled:bg-[#4a0a66] disabled:cursor-wait disabled:opacity-70" @click="postCharge"><LoaderCircle v-if="posting" :size="14" class="animate-spin" /><Check v-else :size="14" /> {{ posting ? 'Posting…' : (settleNow ? 'Post & pay' : 'Post to folio') }}</button>
          </div>
        </footer>
      </section>
    </div>

    <!-- Void dialog -->
    <div v-if="voidTarget" class="fixed inset-0 z-[60] flex items-center justify-center overflow-y-auto bg-[rgb(34_24_42/40%)] p-4" @click.self="voidTarget = null">
      <section class="w-full max-w-[440px] rounded-md border border-[var(--line)] bg-white p-6 text-left text-[var(--ink)] shadow-[0_18px_55px_rgb(34_24_42/18%)]" role="dialog" aria-modal="true" aria-labelledby="void-service-title">
        <p class="text-xs font-semibold uppercase tracking-[0.08em] text-[var(--muted)]">Audit trail</p>
        <h2 id="void-service-title" class="mt-1 text-xl font-bold text-[var(--plum)]">Void this charge?</h2>
        <p class="mt-3 text-sm text-[var(--ink)]">{{ voidTarget.reservation.guest }} · {{ voidTarget.charge.description }} · <span class="font-semibold">{{ money(voidTarget.charge.amount) }}</span></p>
        <p class="mt-1.5 text-sm text-[#8c858f]">The entry will remain visible in the folio as voided.</p>

        <label class="mt-5 block text-sm font-semibold text-[var(--muted)]">
          Void reason
          <input v-model="voidReason" placeholder="Reason required" class="mt-1.5 block h-10 w-full rounded-md border border-[var(--line)] bg-white px-3 text-sm font-normal text-[var(--ink)] focus:border-[var(--plum)] focus:shadow-[0_0_0_3px_var(--plum-soft)] focus:outline-none" />
        </label>
        <p v-if="voidError" class="mt-2 text-sm text-[#a25454]">{{ voidError }}</p>

        <footer class="mt-5 flex justify-end gap-2 border-t border-[var(--line)] pt-4">
          <button type="button" class="h-10 rounded-md border border-[var(--line)] bg-white px-4 text-sm font-medium text-[var(--ink)] hover:bg-[#f7f5f9]" @click="voidTarget = null">Cancel</button>
          <button type="button" class="inline-flex h-10 items-center gap-2 rounded-md bg-[#a75e59] px-4 text-sm font-semibold text-white hover:bg-[#8f4d49]" @click="confirmVoid"><Undo2 :size="14" /> Void charge</button>
        </footer>
      </section>
    </div>
  </section>
</template>
