<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { Check, LoaderCircle, Search, X } from '@lucide/vue'
import { api } from '@/api/frontOffice'
import { apiErrorMessage } from '@/api/http'
import { can } from '@/features/auth/session'
import { reservations, type FolioCharge, type RoutingRules } from '@/features/front-office/stores/reservations'
import { chargeCategories, hasWindowB, windowSummaries, type FolioWindow } from '@/features/front-office/stores/folio'
import { saveAndReload } from '@/features/front-office/stores/frontOfficeData'
import { formatHotelDate } from '@/utils/time'
import { peso } from '@/utils/money'

/**
 * The cashier's folio desk: find a guest's stay, see both billing windows, and take payments, refunds, charges,
 * discounts, voids, moves between windows and billing instructions. The server enforces every rule; the buttons
 * here only offer what a stay can take in its current state.
 */
const emit = defineEmits<{ notice: [message: string] }>()
// stayId: open one stay's folio only (the booking drawer on the calendar), without the stay search list.
const props = defineProps<{ stayId?: number | null }>()
const METHODS = ['Cash', 'Card', 'Mobile money', 'Bank transfer'] as const
const OPEN = ['In house', 'Confirmed', 'Pending', 'Clash']

const query = ref('')
const selectedId = ref<number | null>(null)
const error = ref('')
const saving = ref(false)
type Action = 'payment' | 'refund' | 'charge' | 'discount' | 'routing' | 'void' | 'move' | null
const action = ref<Action>(null)
const target = ref<FolioCharge | null>(null)

const stays = computed(() => reservations.value
  .filter((reservation) => reservation.apiId && [...OPEN, 'Checked out'].includes(reservation.status))
  .filter((reservation) => {
    const text = query.value.trim().toLowerCase()
    return !text || [reservation.guest, reservation.id, reservation.room, reservation.billingPerson].some((value) => value?.toLowerCase().includes(text))
  })
  .sort((a, b) => Number(b.status === 'In house') - Number(a.status === 'In house') || a.guest.localeCompare(b.guest)))
const selected = computed(() => reservations.value.find((reservation) => reservation.apiId === selectedId.value) || null)
const summaries = computed(() => selected.value ? windowSummaries(selected.value) : null)
const windows = computed<FolioWindow[]>(() => selected.value && hasWindowB(selected.value) ? ['A', 'B'] : ['A'])
const isOpen = computed(() => selected.value?.status !== 'Checked out')
const inHouse = computed(() => selected.value?.status === 'In house')
const paidIn = (window: FolioWindow) => summaries.value?.[window].paid ?? 0
const folioIdFor = (window: FolioWindow) => selected.value?.serverFolios?.[window]?.id

// Lines in a window, newest first; voided and moved lines stay visible so the audit trail reads correctly.
function linesIn(window: FolioWindow) {
  const reservation = selected.value
  if (!reservation) return []
  return [...(reservation.roomCharges || []), ...(reservation.charges || [])]
    .filter((line) => (line.window ?? 'A') === window)
    .sort((a, b) => b.date.localeCompare(a.date) || (b.id || '').localeCompare(a.id || ''))
}
function paymentsIn(window: FolioWindow) {
  return (selected.value?.payments || []).filter((payment) => (payment.window ?? 'A') === window)
}
const shownCategories = chargeCategories

watch(selectedId, () => { action.value = null; error.value = '' })
watch(() => props.stayId, (id) => { if (id) selectedId.value = id }, { immediate: true })

function startAction(kind: Action, line: FolioCharge | null = null) {
  action.value = kind
  target.value = line
  error.value = ''
  draft.value = { amount: '', method: 'Cash', reference: '', window: 'A', description: '', target: 'B' as FolioWindow }
  if (kind === 'routing') routingDraft.value = { ...(selected.value?.routing || {}) } as RoutingRules
}
const draft = ref({ amount: '', method: 'Cash', reference: '', window: 'A' as FolioWindow, description: '', target: 'B' as FolioWindow })
const reason = ref('')
const routingDraft = ref<RoutingRules>({})
const discountDraft = ref({ amount: '', reason: '' })

async function run(change: () => Promise<unknown>, done: string) {
  saving.value = true
  error.value = await saveAndReload(change, 'The change could not be saved.')
  saving.value = false
  if (!error.value) {
    action.value = null
    emit('notice', done)
  }
}
function money(value: number) { return peso(value) }
const amountValue = () => Math.round(Number(draft.value.amount) * 100) / 100

function submit() {
  const stay = selected.value
  if (!stay?.apiId || !action.value) return
  const id = stay.apiId
  const amount = amountValue()
  const d = draft.value
  switch (action.value) {
    case 'payment': {
      if (!(amount > 0)) return void (error.value = 'Enter an amount greater than zero.')
      const balance = summaries.value?.[d.window].balance ?? 0
      if (amount > balance + 0.005) return void (error.value = `Window ${d.window} owes ${money(balance)}. Enter that amount or less.`)
      return void run(() => api.payReservation(id, { window: d.window, method: d.method, amount, reference: d.reference.trim() || undefined }), `${money(amount)} received from ${stay.guest} (${d.method}).`)
    }
    case 'refund': {
      const folio = folioIdFor(d.window)
      if (!folio) return void (error.value = 'This window has no folio yet.')
      if (!(amount > 0)) return void (error.value = 'Enter an amount greater than zero.')
      if (amount > paidIn(d.window) + 0.005) return void (error.value = `Window ${d.window} has taken ${money(paidIn(d.window))}. A refund cannot be more than that.`)
      if (!reason.value.trim()) return void (error.value = 'Give a reason for the refund.')
      return void run(() => api.refundFolio(folio, d.method, amount, reason.value.trim()), `${money(amount)} refunded to ${stay.guest}.`)
    }
    case 'charge': {
      if (!d.description.trim() || !(amount > 0)) return void (error.value = 'Enter a description and an amount greater than zero.')
      return void run(() => api.postCharge(id, { description: d.description.trim(), amount, window: d.window }), `${d.description.trim()} posted to window ${d.window}.`)
    }
    case 'discount': {
      const value = Math.round(Number(discountDraft.value.amount) * 100) / 100
      if (!(value > 0) || !discountDraft.value.reason.trim()) return void (error.value = 'Enter a discount amount and a reason.')
      return void run(() => api.applyDiscount(id, value, discountDraft.value.reason.trim()), `Discount of ${money(value)} applied to ${stay.guest}.`)
    }
    case 'routing': {
      return void run(() => api.setRouting(id, routingDraft.value as Record<string, 'A' | 'B'>), `Billing instructions saved for ${stay.guest}.`)
    }
    case 'void': {
      const line = target.value
      if (!line?.apiId) return
      if (!reason.value.trim()) return void (error.value = 'Give a reason, so the audit record is complete.')
      return void run(() => api.voidEntry(line.apiId!, reason.value.trim()), `${line.description} voided.`)
    }
    case 'move': {
      const line = target.value
      const targetFolio = folioIdFor(d.target)
      if (!line?.apiId || !targetFolio) return void (error.value = 'Choose a window to move the charge to.')
      if (d.target === line.window) return void (error.value = 'Choose the other window.')
      if (!reason.value.trim()) return void (error.value = 'Give a reason for the move.')
      const partial = amount > 0 ? amount : undefined
      return void run(() => api.moveEntry(line.apiId!, targetFolio, reason.value.trim(), partial), `${line.description} moved to window ${d.target}.`)
    }
  }
}
// Reason text is shared by refund, void and move, so reset it whenever a new action opens.
watch(action, () => { reason.value = '' })
const actionTitle = computed(() => ({
  payment: 'Receive a payment', refund: 'Refund money', charge: 'Post a charge', discount: 'Apply a discount',
  routing: 'Billing instructions', void: 'Void this line', move: 'Move charge to another window', null: '',
} as Record<string, string>)[action.value ?? 'null'])
const field = 'mt-1 block h-[38px] w-full rounded-sm border border-(--rule) bg-white px-2.5 text-sm text-(--ink) focus:border-(--plum) focus:outline-none'
</script>

<template>
  <section class="ledger grid gap-0" :class="stayId ? '[font-family:inherit]' : 'min-h-[420px] lg:grid-cols-[320px_1fr]'" aria-label="Folio desk">
    <!-- Find a stay -->
    <aside v-if="!stayId" class="border-b border-(--rule) lg:border-r lg:border-b-0">
      <label class="relative m-3 block"><span class="sr-only">Find a stay</span><Search :size="14" class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-[#8a8192]" aria-hidden="true" /><input v-model="query" class="input pl-9" placeholder="Guest, booking number, room or payer" /></label>
      <ul class="max-h-[60vh] divide-y divide-(--rule) overflow-y-auto">
        <li v-for="stay in stays" :key="stay.id">
          <button type="button" class="flex w-full items-start justify-between gap-3 px-4 py-3 text-left hover:bg-[#fbf9fc]" :class="selected?.id === stay.id ? 'bg-[#f6f1f9]' : ''" :aria-current="selected?.id === stay.id" @click="selectedId = stay.apiId ?? null">
            <span class="min-w-0"><b class="block truncate text-sm">{{ stay.guest }}</b><span class="block text-xs text-(--muted)">{{ stay.id }}<template v-if="stay.room !== 'Unassigned'"> · Room {{ stay.room }}</template> · {{ stay.status }}</span></span>
            <span class="shrink-0 text-right text-xs tabular-nums" :class="(stay.serverFolios ? Object.values(stay.serverFolios).reduce((sum, folio) => sum + (folio?.balance || 0), 0) : 0) > 0.005 ? 'font-semibold text-[#9c4343]' : 'text-(--muted)'">{{ money(Object.values(stay.serverFolios || {}).reduce((sum, folio) => sum + (folio?.balance || 0), 0)) }}<span class="block">due</span></span>
          </button>
        </li>
        <li v-if="!stays.length" class="px-4 py-8 text-center text-sm text-(--muted)">No stays match.</li>
      </ul>
    </aside>

    <!-- The selected folio -->
    <div v-if="selected && summaries" class="min-w-0 space-y-5" :class="stayId ? '' : 'p-5'">
      <header v-if="!stayId || !isOpen" class="flex flex-wrap items-start justify-between gap-3">
        <div v-if="!stayId">
          <p class="text-xs text-(--muted)">{{ selected.id }} · {{ selected.status }}<template v-if="selected.room !== 'Unassigned'"> · Room {{ selected.room }}</template></p>
          <h2 class="display text-2xl font-semibold">{{ selected.guest }}</h2>
          <p class="text-sm text-(--muted)">{{ formatHotelDate(selected.checkIn, { day: 'numeric', month: 'short' }) }} – {{ formatHotelDate(selected.checkOut, { day: 'numeric', month: 'short', year: 'numeric' }) }}</p>
        </div>
        <p v-if="!isOpen" class="rounded-sm bg-[#f3f1f5] px-3 py-2 text-sm text-(--muted)">This stay is checked out and its folio is closed. Corrections go through the company invoice.</p>
      </header>

      <!-- Both windows side by side -->
      <div class="grid gap-3 sm:grid-cols-2">
        <div v-for="window in windows" :key="window" class="rounded-sm border border-(--rule) p-4">
          <p class="text-sm font-semibold">Window {{ window }} <span class="font-normal text-(--muted)">paid by {{ summaries[window].payer }}</span></p>
          <dl class="mt-2 grid grid-cols-2 gap-x-3 gap-y-1 text-sm tabular-nums [&_dd]:text-right">
            <dt>Subtotal</dt><dd>{{ money(summaries[window].subtotal) }}</dd>
            <dt>VAT</dt><dd>{{ money(summaries[window].vat) }}</dd>
            <dt class="font-semibold">Total</dt><dd class="font-semibold">{{ money(summaries[window].total) }}</dd>
            <dt>Paid</dt><dd>{{ money(summaries[window].paid) }}</dd>
            <dt class="font-semibold">Balance</dt><dd class="font-semibold" :class="summaries[window].balance > 0.005 ? 'text-[#9c4343]' : 'text-[#2f6043]'">{{ money(summaries[window].balance) }}</dd>
          </dl>
        </div>
      </div>

      <!-- Actions the stay can take -->
      <div class="flex flex-wrap gap-2" role="group" aria-label="Folio actions">
        <button v-if="isOpen && can('take-payments')" class="btn btn-primary" @click="startAction('payment')">Receive payment</button>
        <button v-if="isOpen && can('take-payments')" class="btn" @click="startAction('refund')">Refund</button>
        <button v-if="inHouse && can('post-charges')" class="btn" @click="startAction('charge')">Post charge</button>
        <button v-if="inHouse && can('operate-front-desk')" class="btn" @click="startAction('discount')">Discount</button>
        <button v-if="isOpen && can('manage-reservations') && hasWindowB(selected)" class="btn" @click="startAction('routing')">Billing instructions</button>
      </div>

      <!-- The action form, one at a time -->
      <form v-if="action" class="rounded-sm border border-(--plum)/30 bg-[#fcfafd] p-4" @submit.prevent="submit">
        <div class="flex items-center justify-between"><h3 class="font-semibold">{{ actionTitle }}</h3><button type="button" class="rounded-sm p-1 text-(--muted) hover:bg-(--canvas)" aria-label="Close" @click="action = null"><X :size="15" /></button></div>

        <div v-if="action === 'payment' || action === 'refund' || action === 'charge'" class="mt-3 grid gap-3 sm:grid-cols-2">
          <label class="block text-sm font-semibold text-(--muted)">Window<select v-model="draft.window" :class="field"><option v-for="window in windows" :key="window" :value="window">{{ window }} · {{ summaries[window].payer }}</option></select></label>
          <label class="block text-sm font-semibold text-(--muted)">Amount (₱)<input v-model="draft.amount" type="number" min="0.01" step="0.01" :class="field" /></label>
          <label v-if="action !== 'charge'" class="block text-sm font-semibold text-(--muted)">Method<select v-model="draft.method" :class="field"><option v-for="method in METHODS" :key="method">{{ method }}</option></select></label>
          <label v-if="action === 'charge'" class="block text-sm font-semibold text-(--muted) sm:col-span-2">Description<input v-model="draft.description" maxlength="255" :class="field" placeholder="e.g. Minibar, Laundry, Restaurant" /></label>
          <label v-if="action === 'payment'" class="block text-sm font-semibold text-(--muted)">Reference (optional)<input v-model="draft.reference" maxlength="100" :class="field" placeholder="Card approval or transfer number" /></label>
          <label v-if="action === 'refund'" class="block text-sm font-semibold text-(--muted) sm:col-span-2">Reason<input v-model="reason" maxlength="100" :class="field" placeholder="Required; kept on the payment line" /></label>
        </div>

        <div v-if="action === 'discount'" class="mt-3 grid gap-3 sm:grid-cols-2">
          <label class="block text-sm font-semibold text-(--muted)">Amount (₱)<input v-model="discountDraft.amount" type="number" min="0.01" step="0.01" :class="field" /></label>
          <label class="block text-sm font-semibold text-(--muted)">Reason<input v-model="discountDraft.reason" maxlength="255" :class="field" /></label>
          <p class="text-xs text-(--muted) sm:col-span-2">Applying a new discount replaces the one on the stay.</p>
        </div>

        <div v-if="action === 'routing'" class="mt-3 grid gap-3 sm:grid-cols-2">
          <p class="text-xs text-(--muted) sm:col-span-2">Choose which window pays for each kind of charge. Window B is the company or third party.</p>
          <label v-for="category in shownCategories" :key="category" class="block text-sm font-semibold text-(--muted)">{{ category }}<select v-model="routingDraft[category]" :class="field"><option :value="undefined">Default</option><option value="A">Window A · guest</option><option value="B">Window B · payer</option></select></label>
        </div>

        <div v-if="action === 'void'" class="mt-3">
          <p class="text-sm">{{ target?.description }} · {{ money(target?.amount ?? 0) }}</p>
          <label class="mt-2 block text-sm font-semibold text-(--muted)">Reason<input v-model="reason" maxlength="255" :class="field" placeholder="Required; the line stays on the record" /></label>
        </div>

        <div v-if="action === 'move'" class="mt-3 grid gap-3 sm:grid-cols-2">
          <p class="text-sm sm:col-span-2">{{ target?.description }} · {{ money(target?.amount ?? 0) }} in window {{ target?.window }}</p>
          <label class="block text-sm font-semibold text-(--muted)">Move to<select v-model="draft.target" :class="field"><option v-for="window in windows.filter((item) => item !== target?.window)" :key="window" :value="window">Window {{ window }} · {{ summaries[window].payer }}</option></select></label>
          <label class="block text-sm font-semibold text-(--muted)">Amount to move (optional)<input v-model="draft.amount" type="number" min="0.01" step="0.01" :class="field" placeholder="Whole line if empty" /></label>
          <label class="block text-sm font-semibold text-(--muted) sm:col-span-2">Reason<input v-model="reason" maxlength="255" :class="field" /></label>
        </div>

        <p v-if="error" role="alert" class="mt-3 text-sm text-[#9c4343]">{{ error }}</p>
        <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" @click="action = null">Cancel</button><button type="submit" class="btn btn-primary" :disabled="saving"><LoaderCircle v-if="saving" :size="14" class="animate-spin" /><Check v-else :size="14" /> Save</button></div>
      </form>

      <!-- Lines and payments per window -->
      <div v-for="window in windows" :key="`lines-${window}`" class="space-y-3">
        <h3 class="section-title">Window {{ window }} · charges</h3>
        <div class="overflow-x-auto">
          <table class="w-full min-w-[560px] border-collapse text-left text-sm [&_td]:border-t [&_td]:border-(--rule) [&_td]:py-2 [&_td]:pr-3 [&_th]:py-1.5 [&_th]:pr-3 [&_th]:text-xs [&_th]:font-semibold [&_th]:text-(--muted)">
            <thead><tr><th>Date</th><th>Description</th><th>Status</th><th class="text-right">Amount</th><th><span class="sr-only">Actions</span></th></tr></thead>
            <tbody>
              <tr v-for="line in linesIn(window)" :key="`${line.id}-${line.description}`" :class="line.status && line.status !== 'Posted' ? 'text-[#9a919f]' : ''">
                <td class="tabular-nums">{{ formatHotelDate(line.date, { day: 'numeric', month: 'short' }) }}</td>
                <td>{{ line.description }}<span v-if="line.voidReason" class="block text-xs">Void: {{ line.voidReason }}</span><span v-if="line.originalAmount && line.originalAmount !== line.amount" class="block text-xs">Was {{ money(line.originalAmount) }}</span></td>
                <td><span class="pill" :class="!line.status || line.status === 'Posted' ? 'tone-ok' : 'tone-muted'">{{ line.status || 'Posted' }}</span></td>
                <td class="text-right tabular-nums" :class="line.status && line.status !== 'Posted' ? 'line-through' : ''">{{ money(line.amount) }}</td>
                <td class="text-right whitespace-nowrap">
                  <template v-if="isOpen && (!line.status || line.status === 'Posted') && line.apiId && line.type !== 'room'">
                    <button v-if="can('adjust-folios')" class="btn btn-sm" @click="startAction('move', line)">Move</button>
                    <button v-if="can('adjust-folios')" class="btn btn-sm btn-danger ml-1" @click="startAction('void', line)">Void</button>
                  </template>
                </td>
              </tr>
              <tr v-if="!linesIn(window).length"><td colspan="5" class="py-4 text-center text-(--muted)">No charges in this window.</td></tr>
            </tbody>
          </table>
        </div>
        <h3 class="section-title">Window {{ window }} · payments</h3>
        <ul class="divide-y divide-(--rule) text-sm">
          <li v-for="payment in paymentsIn(window)" :key="`${payment.receivedAt}-${payment.amount}`" class="flex flex-wrap justify-between gap-2 py-2">
            <span>{{ payment.method }}<span class="text-xs text-(--muted)"> · {{ formatHotelDate(payment.receivedAt, { day: 'numeric', month: 'short' }) }}<template v-if="payment.cashier"> · {{ payment.cashier }}</template><template v-if="payment.receiptNumber"> · {{ payment.receiptNumber }}</template></span></span>
            <span class="tabular-nums" :class="payment.amount < 0 ? 'text-[#9c4343]' : ''">{{ money(payment.amount) }}</span>
          </li>
          <li v-if="!paymentsIn(window).length" class="py-3 text-(--muted)">No payments yet.</li>
        </ul>
      </div>
    </div>
    <div v-else class="flex items-center justify-center p-10 text-sm text-(--muted)">Choose a stay to open its folio.</div>
  </section>
</template>

<style scoped src="../views/cashiering.css"></style>
