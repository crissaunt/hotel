<script setup lang="ts">
import SkeletonTable from '@/features/shared/components/SkeletonTable.vue'
import { peso } from '@/utils/money'
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { ArrowDownLeft, ArrowLeftRight, ArrowUpRight, Building2, Check, FileText, Mail, Plus, Search, Split, Undo2, X } from '@lucide/vue'
import { canSignOutletCharge, isCashBasisReservation, outletChargeTotal, reservations, VAT_RATE, type FolioCharge, type Reservation } from '@/features/front-office/stores/reservations'
import { agingBuckets, chargeCategories, chargeWindow, defaultPaymentWindow, folioBalance, folioPaid, folioSubtotal, folioTotal, folioVat, hasWindowB, isActiveCharge as isActiveFolioCharge, rateForNight, routedWindow, stayNights, windowSummaries, type ChargeCategory, type FolioWindow } from '@/features/front-office/stores/folio'
import { api } from '@/api/frontOffice'
import type { ApiInvoice } from '@/api/types'
import { companies, property, saveAndReload } from '@/features/front-office/stores/frontOfficeData'
import GuestDocumentPrint from '@/features/front-office/documents/GuestDocumentPrint.vue'
import { buildCreditNote } from '@/features/front-office/documents/guestDocuments'
import { usePrintDocument } from '@/features/front-office/documents/usePrintDocument'
import { businessDate } from '@/features/front-office/stores/nightAudit'
import { formatHotelDate, formatHotelTime } from '@/utils/time'

type InvoicesTab = 'Folios' | 'Invoices' | 'Payments' | 'Company ledgers'
const tabs: InvoicesTab[] = ['Folios', 'Invoices', 'Payments', 'Company ledgers']
const vatLabel = computed(() => `VAT · ${Math.round(VAT_RATE * 100)}%`)
const today = businessDate.value
// Company invoices (city ledger) from the API, keyed by the stay they were raised for.
const invoicesByStay = ref<Record<number, ApiInvoice>>({})
const SERVER_BUCKETS: Record<string, (typeof agingBuckets)[number]> = { '0-30': '0–30 days', '31-60': '31–60 days', '61-90': '61–90 days', '90+': 'Over 90 days' }
// False until the first answer, so the Invoices and Company ledgers tabs show a skeleton instead of empty rows.
const invoicesLoaded = ref(false)
async function loadInvoices() {
  try {
    const rows = await api.cityLedger()
    const ledgers = await Promise.all(rows.map((row) => api.companyLedger(row.company_id)))
    invoicesByStay.value = Object.fromEntries(ledgers.flatMap((ledger) => ledger.invoices).filter((invoice) => invoice.reservation_id).map((invoice) => [invoice.reservation_id, invoice]))
  } catch {
    invoicesByStay.value = {}
  } finally {
    invoicesLoaded.value = true
  }
}
onMounted(loadInvoices)
watch(reservations, (list) => {
  // After every save the list is reloaded from the API; keep the open folio pointing at its fresh copy.
  if (selectedReservation.value) selectedReservation.value = list.find((item) => item.apiId === selectedReservation.value?.apiId) || null
  void loadInvoices()
})
function invoiceFor(stay: Reservation) {
  return stay.apiId ? invoicesByStay.value[stay.apiId] : undefined
}
const activeTab = ref<InvoicesTab>('Folios')
const search = ref('')
const statusFilter = ref('All statuses')
const payerFilter = ref('All payers')
const balanceFilter = ref('All balances')
const selectedReservation = ref<Reservation | null>(null)
const printMode = ref<'folio' | 'guest-id' | 'credit-note'>('folio')
const { printDocument, printError, printGuestDocument } = usePrintDocument()
async function printCreditNote(charge: FolioCharge) {
  const reservation = selectedReservation.value
  const info = property.value
  if (!reservation || !info) return
  printMode.value = 'credit-note'
  await printGuestDocument(() => buildCreditNote(charge, reservation, info))
}
const showChargeForm = ref(false)
const selectedCompany = ref('')
const notice = ref('')
const chargeDescription = ref('Restaurant - Dinner')
const customChargeDescription = ref('')
const chargeReference = ref('')
const chargeAmount = ref('')
const chargeError = ref('')
const paymentMethod = ref('Cash')
const paymentAmount = ref('')
const paymentError = ref('')
const voidTarget = ref<{ charge: FolioCharge; category: 'room' | 'service' } | null>(null)
const voidReason = ref('')
const voidError = ref('')
const chargeOperation = ref<{ mode: 'move' | 'split'; charge: FolioCharge; category: 'room' | 'service' } | null>(null)
const targetReservationId = ref('')
const splitAmount = ref('')
const operationReason = ref('')
const operationError = ref('')
const companyPaymentAmount = ref('')
const companyPaymentMethod = ref('Bank transfer')
const companyPaymentError = ref('')
const paymentWindow = ref<FolioWindow>('A')
const showRouting = ref(false)

function isActiveCharge(charge: FolioCharge) {
  return isActiveFolioCharge(charge)
}
function nightCount(reservation: Reservation) {
  return Math.max(1, Math.round((new Date(`${reservation.checkOut}T00:00:00`).getTime() - new Date(`${reservation.checkIn}T00:00:00`).getTime()) / 86400000))
}
// All bill arithmetic comes from the shared folio module so the Desk, folios and night audit agree.
const subtotal = folioSubtotal
const vat = folioVat
const total = folioTotal
const paid = folioPaid
const balance = folioBalance
function windowBalance(reservation: Reservation) {
  return hasWindowB(reservation) ? windowSummaries(reservation)[paymentWindow.value].balance : balance(reservation)
}
/** Accounts receivable only covers stays that have started: future bookings owe nothing yet. */
function isCityLedgerStay(reservation: Reservation) {
  return reservation.billingType === 'Company' && ['In house', 'Checked out'].includes(reservation.status)
}
/** What the company owes on a stay: window B. */
function companyOwes(stay: Reservation) {
  // Once the guest has left, the company's bill is its city-ledger invoice; before that, window B of the folio.
  const invoice = invoiceFor(stay)
  if (invoice) return { total: Number(invoice.total_amount), paid: Number(invoice.amount_paid), balance: Number(invoice.balance) }
  return windowSummaries(stay).B
}
function stayAging(stay: Reservation) {
  if (stay.status !== 'Checked out') return 'In house'
  const bucket = invoiceFor(stay)?.aging_bucket
  return bucket ? SERVER_BUCKETS[bucket] || bucket : 'Not invoiced'
}
async function setRouting(category: ChargeCategory, window: FolioWindow) {
  const reservation = selectedReservation.value
  if (!reservation?.apiId) return
  const reservationId = reservation.apiId
  // Saving routing re-routes the charges already posted in that category on the server.
  notice.value = await saveAndReload(() => api.setRouting(reservationId, { ...(reservation.routing || {}), [category]: window }))
  if (selectedReservation.value) {
    paymentWindow.value = defaultPaymentWindow(selectedReservation.value)
    paymentAmount.value = windowBalance(selectedReservation.value).toFixed(2)
  }
}
async function flipChargeWindow(charge: FolioCharge, kind: 'room' | 'service') {
  const reservation = selectedReservation.value
  if (!reservation || !charge.apiId) return
  const targetWindow = chargeWindow(reservation, charge, kind) === 'A' ? 'B' : 'A'
  const folio = reservation.serverFolios?.[targetWindow]
  if (!folio) {
    notice.value = `Window ${targetWindow} is not open on this stay.`
    return
  }
  const entryId = charge.apiId
  notice.value = await saveAndReload(() => api.moveEntry(entryId, folio.id, `Moved to window ${targetWindow}`))
}
const rateSchedule = computed(() => {
  const reservation = selectedReservation.value
  if (!reservation) return []
  return stayNights(reservation).map((date) => {
    const posted = (reservation.roomCharges || []).find((charge) => charge.date === date && charge.type === 'room' && isActiveCharge(charge))
    return { date, amount: posted ? posted.amount : rateForNight(reservation, date), posted: Boolean(posted), custom: reservation.nightlyRates?.some((night) => night.date === date) }
  })
})
async function setNightRate(date: string, value: string) {
  const reservation = selectedReservation.value
  const amount = Math.round(Number(value) * 100) / 100
  if (!reservation?.apiId || !Number.isFinite(amount) || amount <= 0) return
  const others = (reservation.nightlyRates || []).filter((night) => night.date !== date)
  const nights = amount === reservation.rate ? others : [...others, { date, amount }]
  const reservationId = reservation.apiId
  notice.value = await saveAndReload(() => api.setNightlyRates(reservationId, nights))
}
function formatDate(value: string) {
  return formatHotelDate(value, { day: '2-digit', month: 'short', year: 'numeric' })
}
function formatTime(value: string) {
  return formatHotelTime(value, { hour: 'numeric', minute: '2-digit' })
}
function folioId(reservation: Reservation) {
  const folio = reservation.serverFolios?.A || reservation.serverFolios?.B
  return folio ? `FOL-${String(folio.id).padStart(6, '0')}` : '—'
}
function invoiceId(reservation: Reservation) {
  return invoiceFor(reservation)?.invoice_number || '—'
}
function statusLabel(reservation: Reservation) {
  if (reservation.status === 'In house') return 'In-house'
  if (reservation.status === 'Checked out') return 'Checked out'
  if (reservation.status === 'Cancelled') return 'Cancelled'
  if (reservation.status === 'No show') return 'No show'
  if (reservation.checkIn === today) return 'Arriving'
  return reservation.status
}
function statusStyle(reservation: Reservation) {
  const label = statusLabel(reservation)
  return label === 'In-house' ? 'bg-[#e8eef7] text-[#36588a]' : label === 'Arriving' || label === 'Confirmed' ? 'bg-[#e3f1f3] text-[#1d6e78]' : label === 'Cancelled' ? 'bg-[#f1eff3] text-[#6b6373]' : 'bg-[#fcebd2] text-[#9a5a00]'
}

/** A guest folio exists only for a checked-in stay: it is opened at check-in, so arrivals, cancellations and no-shows are not listed here. */
const folioStatusesOnStay = ['In-house', 'Check-out', 'Checked out']
function isVisibleFolio(reservation: Reservation) {
  return folioStatusesOnStay.includes(statusLabel(reservation))
}
const filteredFolios = computed(() => {
  const query = search.value.trim().toLowerCase()
  return reservations.value.filter((reservation) => {
    const hasFolio = Object.keys(reservation.serverFolios || {}).length > 0
    const invoice = invoiceFor(reservation)
    if (activeTab.value === 'Invoices' ? !invoice : !hasFolio) return false
    if (activeTab.value === 'Folios' && !isVisibleFolio(reservation)) return false
    const payerKind = reservation.billingType === 'Company' ? 'Company' : reservation.billingType === 'Third party' ? 'Third party' : 'Guest'
    const matchesQuery = !query || [reservation.id, reservation.guest, reservation.billingPerson, reservation.room, invoice?.invoice_number || ''].some((value) => value.toLowerCase().includes(query))
    const matchesStatus = statusFilter.value === 'All statuses' || statusLabel(reservation) === statusFilter.value
    const matchesPayer = payerFilter.value === 'All payers' || payerKind === payerFilter.value
    const matchesBalance = balanceFilter.value === 'All balances' || (balanceFilter.value === 'Outstanding' ? balance(reservation) > 0 : balance(reservation) <= 0)
    return matchesQuery && matchesStatus && matchesPayer && matchesBalance
  }).sort((a, b) => b.checkIn.localeCompare(a.checkIn))
})
const folioCount = computed(() => reservations.value.filter((reservation) => Object.keys(reservation.serverFolios || {}).length > 0 && isVisibleFolio(reservation)).length)
const invoiceCount = computed(() => Object.keys(invoicesByStay.value).length)
const paymentRows = computed(() => reservations.value.flatMap((reservation) =>
  (reservation.payments || []).map((payment) => ({ reservation, payment })),
).sort((a, b) => b.payment.receivedAt.localeCompare(a.payment.receivedAt)))
const paymentCount = computed(() => paymentRows.value.length)
const companyAccounts = computed(() => {
  const companies = new Map<string, Reservation[]>()
  reservations.value.filter(isCityLedgerStay).forEach((reservation) => {
    const stays = companies.get(reservation.billingPerson) || []
    stays.push(reservation)
    companies.set(reservation.billingPerson, stays)
  })
  return [...companies.entries()].map(([name, stays]) => ({
    name,
    stays: stays.length,
    total: stays.reduce((sum, stay) => sum + companyOwes(stay).total, 0),
    paid: stays.reduce((sum, stay) => sum + companyOwes(stay).paid, 0),
    due: stays.reduce((sum, stay) => sum + companyOwes(stay).balance, 0),
    inHouse: stays.filter((stay) => stayAging(stay) === 'In house').reduce((sum, stay) => sum + companyOwes(stay).balance, 0),
    aging: Object.fromEntries(agingBuckets.map((bucket) => [bucket, stays.filter((stay) => stayAging(stay) === bucket).reduce((sum, stay) => sum + companyOwes(stay).balance, 0)])) as Record<string, number>,
  })).sort((a, b) => b.due - a.due)
})
const selectedCompanyStays = computed(() => reservations.value.filter((reservation) => isCityLedgerStay(reservation) && reservation.billingPerson === selectedCompany.value).sort((a, b) => a.checkIn.localeCompare(b.checkIn)))
const companyDue = computed(() => selectedCompanyStays.value.reduce((sum, stay) => sum + companyOwes(stay).balance, 0))
const roomChargeRows = computed<FolioCharge[]>(() => selectedReservation.value?.roomCharges || [])
const folioPrintRows = computed(() => {
  const reservation = selectedReservation.value
  if (!reservation) return []
  const rows: { date: string; reference: string; description: string; amount: number; remarks: string }[] = []
  roomChargeRows.value.forEach((charge) => rows.push({ date: charge.date, reference: charge.reference || charge.id || '—', description: charge.description, amount: isActiveCharge(charge) ? charge.amount : 0, remarks: charge.status && charge.status !== 'Posted' ? `${charge.status}${charge.voidReason ? `: ${charge.voidReason}` : ''}` : '' }))
  if (reservation.otherCharges > 0) rows.push({ date: reservation.checkIn, reference: '—', description: 'Other stay charges', amount: reservation.otherCharges, remarks: '' })
  ;(reservation.charges || []).forEach((charge) => rows.push({ date: charge.date, reference: charge.reference || charge.id || '—', description: charge.description, amount: isActiveCharge(charge) ? charge.amount : 0, remarks: charge.status && charge.status !== 'Posted' ? `${charge.status}${charge.voidReason ? `: ${charge.voidReason}` : ''}` : '' }))
  if (reservation.discount?.amount) rows.push({ date: reservation.checkIn, reference: '—', description: `Discount · ${reservation.discount.reason}`, amount: -reservation.discount.amount, remarks: 'Discount applied' })
  rows.push({ date: reservation.checkOut, reference: reservation.taxExemptionRef || '—', description: reservation.taxExempt ? 'VAT exempt' : vatLabel.value, amount: vat(reservation), remarks: reservation.taxExempt ? 'Exempt' : '' })
  const recordedPayments = reservation.payments || []
  recordedPayments.forEach((payment) => rows.push({ date: payment.receivedAt.slice(0, 10), reference: payment.receiptNumber || payment.corporateBatchId || '—', description: `Payment · ${payment.method}`, amount: -payment.amount, remarks: payment.corporateBatchId ? 'Company account allocation' : '' }))
  rows.sort((a, b) => a.date.localeCompare(b.date))
  let runningBalance = 0
  return rows.map((row) => {
    runningBalance = Math.round((runningBalance + row.amount) * 100) / 100
    return { ...row, balance: Math.max(0, runningBalance) }
  })
})
const depositApplied = computed(() => selectedReservation.value ? Math.min(selectedReservation.value.depositPaid || 0, paid(selectedReservation.value)) : 0)

function openFolio(reservation: Reservation) {
  selectedReservation.value = reservation
  showChargeForm.value = false
  chargeError.value = ''
  paymentError.value = ''
  paymentWindow.value = defaultPaymentWindow(reservation)
  paymentAmount.value = windowBalance(reservation).toFixed(2)
  showRouting.value = false
  voidTarget.value = null
  chargeOperation.value = null
}
function closeFolio() {
  selectedReservation.value = null
  voidTarget.value = null
  chargeOperation.value = null
}
async function addCharge() {
  chargeError.value = ''
  const reservation = selectedReservation.value
  const amount = Math.round(Number(chargeAmount.value) * 100) / 100
  const description = chargeDescription.value === 'Other' ? customChargeDescription.value.trim() : chargeDescription.value.trim()
  if (!reservation?.apiId || !description || !Number.isFinite(amount) || amount <= 0) {
    chargeError.value = 'Enter a description and an amount greater than zero.'
    return
  }
  const chargeTotal = outletChargeTotal(reservation, amount)
  if (!canSignOutletCharge(reservation, chargeTotal)) {
    chargeError.value = `This guest cannot sign ${peso(chargeTotal)}. Record a signing deposit or ask the guest to pay now.`
    return
  }
  const reservationId = reservation.apiId
  chargeError.value = await saveAndReload(() => api.postCharge(reservationId, { description, amount, reference: chargeReference.value.trim() || undefined }))
  if (chargeError.value) return
  chargeAmount.value = ''
  chargeReference.value = ''
  customChargeDescription.value = ''
  showChargeForm.value = false
  if (selectedReservation.value) paymentAmount.value = windowBalance(selectedReservation.value).toFixed(2)
  notice.value = `Charge posted to ${reservation.guest}’s folio.`
  window.setTimeout(() => { notice.value = '' }, 4000)
}
async function recordReceipt() {
  paymentError.value = ''
  const reservation = selectedReservation.value
  const amount = Math.round(Number(paymentAmount.value) * 100) / 100
  if (!reservation?.apiId || !Number.isFinite(amount) || amount <= 0) {
    paymentError.value = 'Enter a payment amount greater than zero.'
    return
  }
  const reservationId = reservation.apiId
  paymentError.value = await saveAndReload(() => api.payReservation(reservationId, { window: hasWindowB(reservation) ? paymentWindow.value : 'A', method: paymentMethod.value, amount }))
  if (paymentError.value || !selectedReservation.value) return
  paymentWindow.value = defaultPaymentWindow(selectedReservation.value)
  paymentAmount.value = windowBalance(selectedReservation.value).toFixed(2)
}
function startVoid(charge: FolioCharge, category: 'room' | 'service' = 'service') {
  voidTarget.value = { charge, category }
  voidReason.value = ''
  voidError.value = ''
  chargeOperation.value = null
}
async function voidCharge() {
  if (!selectedReservation.value || !voidTarget.value) return
  if (!voidReason.value.trim()) {
    voidError.value = 'Enter a reason. The void will remain in the folio history.'
    return
  }
  const entryId = voidTarget.value.charge.apiId
  if (!entryId) {
    voidError.value = 'This line is not posted yet. Night audit posts room charges.'
    return
  }
  voidError.value = await saveAndReload(() => api.voidEntry(entryId, voidReason.value.trim()))
  if (voidError.value) return
  voidTarget.value = null
  voidReason.value = ''
  if (selectedReservation.value) paymentAmount.value = windowBalance(selectedReservation.value).toFixed(2)
}
function startChargeOperation(mode: 'move' | 'split', charge: FolioCharge, category: 'room' | 'service' = 'service') {
  chargeOperation.value = { mode, charge, category }
  targetReservationId.value = ''
  splitAmount.value = ''
  operationReason.value = ''
  operationError.value = ''
  voidTarget.value = null
}
async function confirmChargeOperation() {
  const source = selectedReservation.value
  const operation = chargeOperation.value
  const target = reservations.value.find((reservation) => reservation.id === targetReservationId.value)
  if (!source || !operation || !target || target.id === source.id || !isActiveCharge(operation.charge)) {
    operationError.value = 'Choose another active stay as the destination.'
    return
  }
  if (!operationReason.value.trim()) {
    operationError.value = 'Enter a reason for this adjustment.'
    return
  }
  const movedAmount = operation.mode === 'move' ? operation.charge.amount : Math.round(Number(splitAmount.value) * 100) / 100
  if (!Number.isFinite(movedAmount) || movedAmount <= 0 || movedAmount > operation.charge.amount || (operation.mode === 'split' && movedAmount >= operation.charge.amount)) {
    operationError.value = operation.mode === 'split' ? 'Enter an amount greater than zero and less than the original charge.' : 'This charge cannot be moved.'
    return
  }
  // The charge lands on the destination stay's guest window; routing there can move it on.
  const targetFolio = target.serverFolios?.A
  const entryId = operation.charge.apiId
  if (!entryId || !targetFolio) {
    operationError.value = !entryId ? 'This line is not posted yet.' : `${target.guest}’s folio is not open yet. Charges can only move to a checked-in stay.`
    return
  }
  operationError.value = await saveAndReload(() => api.moveEntry(entryId, targetFolio.id, operationReason.value.trim(), operation.mode === 'split' ? movedAmount : undefined))
  if (!operationError.value) chargeOperation.value = null
}
function openCompany(name: string) {
  selectedCompany.value = name
  companyPaymentAmount.value = ''
  companyPaymentError.value = ''
}
async function applyCompanyPayment() {
  companyPaymentError.value = ''
  const amount = Math.round(Number(companyPaymentAmount.value) * 100) / 100
  const company = companies.value.find((item) => item.name === selectedCompany.value)
  if (!company || !Number.isFinite(amount) || amount <= 0 || amount > companyDue.value + 0.001) {
    companyPaymentError.value = 'Enter a lump-sum payment no greater than the company’s outstanding balance.'
    return
  }
  // The server applies it to the oldest open invoice first.
  companyPaymentError.value = await saveAndReload(() => api.payCompany(company.id, companyPaymentMethod.value, amount))
  if (companyPaymentError.value) return
  notice.value = `Payment of ${peso(amount)} applied to ${selectedCompany.value}’s oldest invoices first.`
  selectedCompany.value = ''
  window.setTimeout(() => { notice.value = '' }, 5000)
}
async function markStatementSent(stay: Reservation) {
  const invoice = invoiceFor(stay)
  if (!invoice) return
  notice.value = await saveAndReload(() => api.markStatementSent(invoice.id))
}
async function printInvoice() {
  printMode.value = 'folio'
  await nextTick()
  window.print()
}
async function printGuestId() {
  const reservation = selectedReservation.value
  if (!reservation || balance(reservation) > 0 || ['Cancelled', 'No show'].includes(reservation.status)) return
  reservation.guestIdNumber ||= `GID-${reservation.id.replace('RES-', '')}`
  reservation.guestIdIssuedAt ||= new Date().toISOString()
  printMode.value = 'guest-id'
  await nextTick()
  window.print()
}
</script>

<template>
  <section class="[--plum:#35004b] [--plum-soft:#f1e9f5] [--ink:#22182a] [--muted:#675e70] [--line:#e6e0eb] [--canvas:#f7f5f9] text-[var(--ink)] [&_button:focus-visible]:outline-2 [&_button:focus-visible]:outline-[var(--plum)] [&_button:focus-visible]:outline-offset-[2px] [&_input:focus-visible]:outline-2 [&_input:focus-visible]:outline-[var(--plum)] [&_input:focus-visible]:outline-offset-[2px]">
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end"><div><h1 class="text-3xl leading-[1.15] font-bold tracking-[-0.02em] text-[var(--plum)]">Invoices &amp; payments</h1><p class="mt-1.5 max-w-[70ch] text-sm text-[#675e70]">Guest folios, receipts, and company account balances in one place.</p></div><div class="flex items-center gap-2 rounded-sm border border-[#e7dfed] bg-[#fffdfb] px-3 py-2 text-sm text-[#74647f]"><FileText :size="14" class="text-[#35004b]" /> {{ folioCount }} folios · {{ paymentCount }} receipts</div></div>

    <div v-if="notice" class="mt-4 flex items-center gap-2 rounded-sm border border-[#d9e8de] bg-white px-3 py-2 text-sm text-[#4a7356]"><Check :size="14" />{{ notice }}</div>

    <div class="mt-7 overflow-hidden rounded-sm border border-[#e6e1e8] ">
      <div class="flex flex-wrap gap-1 border-b border-[#ece7ee] px-4 pt-3 sm:px-5" role="tablist" aria-label="Guest accounting views"><button v-for="tab in tabs" :key="tab" class="inline-flex items-center gap-[6px] rounded-sm px-[12px] py-[7px] text-sm hover:bg-[#f7f5f9] hover:text-[#22182a] [&_span]:text-sm [&_span]:tabular-nums" :class="activeTab === tab ? 'bg-[#f1e9f5] font-semibold text-[#35004b] [&_span]:text-[#35004b]' : 'text-[#675e70] [&_span]:text-[#675e70]'" role="tab" :aria-selected="activeTab === tab" @click="activeTab = tab">{{ tab }}<span>{{ tab === 'Folios' ? folioCount : tab === 'Invoices' ? invoiceCount : tab === 'Payments' ? paymentCount : companyAccounts.length }}</span></button></div>

      <div v-if="activeTab === 'Folios' || activeTab === 'Invoices'" class="flex flex-col gap-3 border-b border-[#ece7ee] px-4 py-3 sm:px-5 xl:flex-row xl:items-center xl:justify-between">
        <div class="flex flex-wrap gap-2"><label class="flex h-[38px] min-w-[min(100%,280px)] items-center gap-[8px] border border-[#e6e0eb] rounded-sm bg-white px-[10px] text-[#675e70] focus-within:border-[#35004b] focus-within:shadow-[0_0_0_3px_#f1e9f5] [&_input]:w-full [&_input]:border-0 [&_input]:bg-transparent [&_input]:text-sm [&_input]:text-[#22182a] [&_input]:outline-none"><Search :size="14" /><span class="sr-only">Search folios</span><input v-model="search" placeholder="Search guest, room, company, or ID" /></label><label><span class="sr-only">Filter by status</span><select v-model="statusFilter" class="h-[38px] max-w-[200px] appearance-none border border-[#e6e0eb] rounded-sm bg-white bg-[url(data:image/svg+xml,%3Csvg%20xmlns=%27http://www.w3.org/2000/svg%27%20width=%2714%27%20height=%2714%27%20viewBox=%270%200%2024%2024%27%20fill=%27none%27%20stroke=%27%23675e70%27%20stroke-width=%272%27%20stroke-linecap=%27round%27%20stroke-linejoin=%27round%27%3E%3Cpath%20d=%27m6%209%206%206%206-6%27/%3E%3C/svg%3E)] bg-no-repeat bg-[position:right_10px_center] pr-[32px] pl-[10px] text-sm text-[#22182a] outline-none focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5]"><option>All statuses</option><option>Arriving</option><option>In-house</option><option>Checked out</option><option>Cancelled</option><option>No show</option></select></label><label><span class="sr-only">Filter by payer</span><select v-model="payerFilter" class="h-[38px] max-w-[200px] appearance-none border border-[#e6e0eb] rounded-sm bg-white bg-[url(data:image/svg+xml,%3Csvg%20xmlns=%27http://www.w3.org/2000/svg%27%20width=%2714%27%20height=%2714%27%20viewBox=%270%200%2024%2024%27%20fill=%27none%27%20stroke=%27%23675e70%27%20stroke-width=%272%27%20stroke-linecap=%27round%27%20stroke-linejoin=%27round%27%3E%3Cpath%20d=%27m6%209%206%206%206-6%27/%3E%3C/svg%3E)] bg-no-repeat bg-[position:right_10px_center] pr-[32px] pl-[10px] text-sm text-[#22182a] outline-none focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5]"><option>All payers</option><option>Guest</option><option>Company</option><option>Third party</option></select></label><label><span class="sr-only">Filter by balance</span><select v-model="balanceFilter" class="h-[38px] max-w-[200px] appearance-none border border-[#e6e0eb] rounded-sm bg-white bg-[url(data:image/svg+xml,%3Csvg%20xmlns=%27http://www.w3.org/2000/svg%27%20width=%2714%27%20height=%2714%27%20viewBox=%270%200%2024%2024%27%20fill=%27none%27%20stroke=%27%23675e70%27%20stroke-width=%272%27%20stroke-linecap=%27round%27%20stroke-linejoin=%27round%27%3E%3Cpath%20d=%27m6%209%206%206%206-6%27/%3E%3C/svg%3E)] bg-no-repeat bg-[position:right_10px_center] pr-[32px] pl-[10px] text-sm text-[#22182a] outline-none focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5]"><option>All balances</option><option>Outstanding</option><option>Settled</option></select></label></div>
        <span class="text-xs text-[#8c858f]">{{ filteredFolios.length }} {{ activeTab === 'Invoices' ? 'invoices' : 'folios' }}</span>
      </div>

      <div v-if="!invoicesLoaded && (activeTab === 'Invoices' || activeTab === 'Company ledgers')" role="status" aria-label="Loading company invoices"><SkeletonTable :rows="7" :cols="7" :bordered="false" /></div>
      <div v-else-if="activeTab === 'Folios' || activeTab === 'Invoices'" class="overflow-x-auto"><table class="w-full border-collapse text-left text-sm [&_th]:bg-[var(--canvas,#f7f5f9)] [&_th]:px-[12px] [&_th]:py-[8px] [&_th]:text-sm [&_th]:font-semibold [&_th]:whitespace-nowrap [&_th]:text-[var(--muted,#675e70)] [&_th]:border [&_th]:border-[#d8d0df] [&_th]:align-middle [&_td]:border [&_td]:border-[#d8d0df] [&_td]:align-middle [&_td]:px-[12px] [&_td]:py-[10px] [&_tr>:first-child]:border-l-0 [&_tr>:last-child]:border-r-0 [&_thead_tr>*]:border-t-0 [&_tbody_tr:last-child>*]:border-b-0 [&_tbody_tr:hover>td]:bg-[#fbf9fc] min-w-[1050px]"><thead><tr class="bg-[#faf8fb]"><th class="h-auto bg-[#f7f5f9] px-[12px] py-[8px] border border-[#d8d0df] text-left text-sm font-semibold whitespace-nowrap text-[#675e70] first:border-l-0 last:border-r-0 pl-5">{{ activeTab === 'Invoices' ? 'Invoice' : 'Folio' }}</th><th class="h-auto bg-[#f7f5f9] px-[12px] py-[8px] border border-[#d8d0df] text-left text-sm font-semibold whitespace-nowrap text-[#675e70] first:border-l-0 last:border-r-0">Billing person</th><th class="h-auto bg-[#f7f5f9] px-[12px] py-[8px] border border-[#d8d0df] text-left text-sm font-semibold whitespace-nowrap text-[#675e70] first:border-l-0 last:border-r-0">Status</th><th class="h-auto bg-[#f7f5f9] px-[12px] py-[8px] border border-[#d8d0df] text-left text-sm font-semibold whitespace-nowrap text-[#675e70] first:border-l-0 last:border-r-0">Room</th><th class="h-auto bg-[#f7f5f9] px-[12px] py-[8px] border border-[#d8d0df] text-left text-sm font-semibold whitespace-nowrap text-[#675e70] first:border-l-0 last:border-r-0">Check-in</th><th class="h-auto bg-[#f7f5f9] px-[12px] py-[8px] border border-[#d8d0df] text-left text-sm font-semibold whitespace-nowrap text-[#675e70] first:border-l-0 last:border-r-0">Check-out</th><th class="h-auto bg-[#f7f5f9] px-[12px] py-[8px] border border-[#d8d0df] text-left text-sm font-semibold whitespace-nowrap text-[#675e70] first:border-l-0 last:border-r-0">Guest</th><th class="h-auto bg-[#f7f5f9] px-[12px] py-[8px] border border-[#d8d0df] text-sm font-semibold whitespace-nowrap text-[#675e70] first:border-l-0 last:border-r-0 text-right">Charges</th><th class="h-auto bg-[#f7f5f9] px-[12px] py-[8px] border border-[#d8d0df] text-sm font-semibold whitespace-nowrap text-[#675e70] first:border-l-0 last:border-r-0 text-right">Paid</th><th class="h-auto bg-[#f7f5f9] px-[12px] py-[8px] border border-[#d8d0df] text-sm font-semibold whitespace-nowrap text-[#675e70] first:border-l-0 last:border-r-0 text-right pr-5">Balance due</th></tr></thead><tbody>
        <tr v-for="reservation in filteredFolios" :key="reservation.id" class="hover:bg-[#fbf9fc]"><td class="h-auto px-[12px] py-[10px] border border-[#d8d0df] text-sm whitespace-nowrap text-[#22182a] align-middle first:border-l-0 last:border-r-0 pl-5"><button class="inline-flex min-h-[30px] items-center rounded-sm border border-[#35004b] bg-[#35004b] px-[10px] text-sm font-semibold whitespace-nowrap text-white hover:bg-[#4a0a66]" @click="openFolio(reservation)">{{ activeTab === 'Invoices' ? invoiceId(reservation) : folioId(reservation) }}</button></td><td class="h-auto px-[12px] py-[10px] border border-[#d8d0df] text-sm align-middle first:border-l-0 last:border-r-0 max-w-[155px] truncate font-medium text-[#52616a]">{{ reservation.billingPerson }}<span v-if="reservation.billingType !== 'Guest'" class="ml-1 inline-flex rounded-xs bg-[#f1edf4] px-1.5 py-0.5 text-xs text-[#35004b]">{{ reservation.billingType === 'Company' ? 'Company' : 'Third party' }}</span></td><td class="h-auto px-[12px] py-[10px] border border-[#d8d0df] text-sm whitespace-nowrap text-[#22182a] align-middle first:border-l-0 last:border-r-0"><span class="inline-flex items-center rounded-sm px-[9px] py-[3px] text-sm font-semibold whitespace-nowrap" :class="statusStyle(reservation)">{{ statusLabel(reservation) }}</span></td><td class="h-auto px-[12px] py-[10px] border border-[#d8d0df] text-sm whitespace-nowrap text-[#22182a] align-middle first:border-l-0 last:border-r-0"><span class="inline-flex min-w-[25px] justify-center rounded-[99px] bg-[#e4f3e9] p-[3px_7px] text-[#447653] text-xs">{{ reservation.room }}</span></td><td class="h-auto px-[12px] py-[10px] border border-[#d8d0df] text-sm whitespace-nowrap align-middle first:border-l-0 last:border-r-0 text-[#5f6d74]">{{ formatDate(reservation.checkIn) }}</td><td class="h-auto px-[12px] py-[10px] border border-[#d8d0df] text-sm whitespace-nowrap align-middle first:border-l-0 last:border-r-0 text-[#5f6d74]">{{ formatDate(reservation.checkOut) }}</td><td class="h-auto px-[12px] py-[10px] border border-[#d8d0df] text-sm whitespace-nowrap align-middle first:border-l-0 last:border-r-0 font-medium text-[#46565f]">{{ reservation.guest }}<span v-if="reservation.additionalGuests?.length" class="text-xs text-[#8c858f]"> +{{ reservation.additionalGuests.length }}</span></td><td class="h-auto px-[12px] py-[10px] border border-[#d8d0df] text-sm whitespace-nowrap align-middle first:border-l-0 last:border-r-0 text-right text-[#52616a]">{{ peso(total(reservation)) }}</td><td class="h-auto px-[12px] py-[10px] border border-[#d8d0df] text-sm whitespace-nowrap align-middle first:border-l-0 last:border-r-0 text-right text-[#44815a]">{{ peso(paid(reservation)) }}</td><td class="h-auto px-[12px] py-[10px] border border-[#d8d0df] text-sm whitespace-nowrap align-middle first:border-l-0 last:border-r-0 pr-5 text-right font-semibold" :class="balance(reservation) ? 'text-[#a25454]' : 'text-[#44815a]'">{{ peso(balance(reservation)) }}</td></tr>
        <tr v-if="filteredFolios.length === 0"><td colspan="10" class="py-14 text-center text-sm text-[#8c858f]">No folios match these filters.</td></tr>
      </tbody></table></div>

      <div v-else-if="activeTab === 'Payments'" class="overflow-x-auto"><table class="w-full border-collapse text-left text-sm [&_th]:bg-[var(--canvas,#f7f5f9)] [&_th]:px-[12px] [&_th]:py-[8px] [&_th]:text-sm [&_th]:font-semibold [&_th]:whitespace-nowrap [&_th]:text-[var(--muted,#675e70)] [&_th]:border [&_th]:border-[#d8d0df] [&_th]:align-middle [&_td]:border [&_td]:border-[#d8d0df] [&_td]:align-middle [&_td]:px-[12px] [&_td]:py-[10px] [&_tr>:first-child]:border-l-0 [&_tr>:last-child]:border-r-0 [&_thead_tr>*]:border-t-0 [&_tbody_tr:last-child>*]:border-b-0 [&_tbody_tr:hover>td]:bg-[#fbf9fc] min-w-[720px]"><thead><tr class="bg-[#faf8fb]"><th class="h-auto bg-[#f7f5f9] px-[12px] py-[8px] border border-[#d8d0df] text-left text-sm font-semibold whitespace-nowrap text-[#675e70] first:border-l-0 last:border-r-0 pl-5">Date</th><th class="h-auto bg-[#f7f5f9] px-[12px] py-[8px] border border-[#d8d0df] text-left text-sm font-semibold whitespace-nowrap text-[#675e70] first:border-l-0 last:border-r-0">Receipt</th><th class="h-auto bg-[#f7f5f9] px-[12px] py-[8px] border border-[#d8d0df] text-left text-sm font-semibold whitespace-nowrap text-[#675e70] first:border-l-0 last:border-r-0">Guest / company</th><th class="h-auto bg-[#f7f5f9] px-[12px] py-[8px] border border-[#d8d0df] text-left text-sm font-semibold whitespace-nowrap text-[#675e70] first:border-l-0 last:border-r-0">Folio</th><th class="h-auto bg-[#f7f5f9] px-[12px] py-[8px] border border-[#d8d0df] text-left text-sm font-semibold whitespace-nowrap text-[#675e70] first:border-l-0 last:border-r-0">Method</th><th class="h-auto bg-[#f7f5f9] px-[12px] py-[8px] border border-[#d8d0df] text-sm font-semibold whitespace-nowrap text-[#675e70] first:border-l-0 last:border-r-0 text-right pr-5">Amount</th></tr></thead><tbody><tr v-for="({ reservation, payment }, index) in paymentRows" :key="`${reservation.id}-${payment.receivedAt}-${index}`" class="hover:bg-[#fbf9fc]"><td class="h-auto px-[12px] py-[10px] border border-[#d8d0df] text-sm whitespace-nowrap align-middle first:border-l-0 last:border-r-0 pl-5 text-[#69767c]">{{ formatDate(payment.receivedAt.slice(0, 10)) }}</td><td class="h-auto px-[12px] py-[10px] border border-[#d8d0df] text-sm whitespace-nowrap align-middle first:border-l-0 last:border-r-0 text-[#35004b]">{{ payment.receiptNumber || '—' }}</td><td class="h-auto px-[12px] py-[10px] border border-[#d8d0df] text-sm whitespace-nowrap align-middle first:border-l-0 last:border-r-0 font-medium text-[#46565f]">{{ reservation.billingPerson }}</td><td class="h-auto px-[12px] py-[10px] border border-[#d8d0df] text-sm whitespace-nowrap align-middle first:border-l-0 last:border-r-0 text-[#69767c]">{{ folioId(reservation) }}</td><td class="h-auto px-[12px] py-[10px] border border-[#d8d0df] text-sm whitespace-nowrap align-middle first:border-l-0 last:border-r-0 text-[#69767c]">{{ payment.method }}<span v-if="payment.corporateBatchId" class="ml-1 text-xs text-[#35004b]">Company allocation</span></td><td class="h-auto px-[12px] py-[10px] border border-[#d8d0df] text-sm whitespace-nowrap align-middle first:border-l-0 last:border-r-0 pr-5 text-right font-medium text-[#44815a]">{{ peso(payment.amount) }}</td></tr><tr v-if="paymentRows.length === 0"><td colspan="6" class="py-14 text-center text-sm text-[#8c858f]">No payments have been recorded.</td></tr></tbody></table></div>

      <div v-else><p class="border-b border-[#ece7ee] bg-[#fcfafc] px-5 py-2.5 text-xs text-[#7d7583]">City ledger (accounts receivable). Shows only what each company owes on window B of its stays. Balances age from the day the guest checked out and the bill moved to the company.</p><div class="overflow-x-auto"><table class="w-full border-collapse text-left text-sm [&_th]:bg-[var(--canvas,#f7f5f9)] [&_th]:px-[12px] [&_th]:py-[8px] [&_th]:text-sm [&_th]:font-semibold [&_th]:whitespace-nowrap [&_th]:text-[var(--muted,#675e70)] [&_th]:border [&_th]:border-[#d8d0df] [&_th]:align-middle [&_td]:border [&_td]:border-[#d8d0df] [&_td]:align-middle [&_td]:px-[12px] [&_td]:py-[10px] [&_tr>:first-child]:border-l-0 [&_tr>:last-child]:border-r-0 [&_thead_tr>*]:border-t-0 [&_tbody_tr:last-child>*]:border-b-0 [&_tbody_tr:hover>td]:bg-[#fbf9fc] min-w-[1000px]"><thead><tr class="bg-[#faf8fb]"><th class="h-auto bg-[#f7f5f9] px-[12px] py-[8px] border border-[#d8d0df] text-left text-sm font-semibold whitespace-nowrap text-[#675e70] first:border-l-0 last:border-r-0 pl-5">Company</th><th class="h-auto bg-[#f7f5f9] px-[12px] py-[8px] border border-[#d8d0df] text-sm font-semibold whitespace-nowrap text-[#675e70] first:border-l-0 last:border-r-0 text-right">Stays</th><th class="h-auto bg-[#f7f5f9] px-[12px] py-[8px] border border-[#d8d0df] text-sm font-semibold whitespace-nowrap text-[#675e70] first:border-l-0 last:border-r-0 text-right">Billed</th><th class="h-auto bg-[#f7f5f9] px-[12px] py-[8px] border border-[#d8d0df] text-sm font-semibold whitespace-nowrap text-[#675e70] first:border-l-0 last:border-r-0 text-right">Paid</th><th class="h-auto bg-[#f7f5f9] px-[12px] py-[8px] border border-[#d8d0df] text-sm font-semibold whitespace-nowrap text-[#675e70] first:border-l-0 last:border-r-0 text-right">Guests in house</th><th v-for="bucket in agingBuckets" :key="bucket" class="h-auto bg-[#f7f5f9] px-[12px] py-[8px] border border-[#d8d0df] text-sm font-semibold whitespace-nowrap text-[#675e70] first:border-l-0 last:border-r-0 text-right">{{ bucket }}</th><th class="h-auto bg-[#f7f5f9] px-[12px] py-[8px] border border-[#d8d0df] text-sm font-semibold whitespace-nowrap text-[#675e70] first:border-l-0 last:border-r-0 text-right">Outstanding</th><th class="h-auto bg-[#f7f5f9] px-[12px] py-[8px] border border-[#d8d0df] text-left text-sm font-semibold whitespace-nowrap text-[#675e70] first:border-l-0 last:border-r-0 pr-5"></th></tr></thead><tbody><tr v-for="account in companyAccounts" :key="account.name" class="hover:bg-[#fbf9fc]"><td class="h-auto px-[12px] py-[10px] border border-[#d8d0df] text-sm whitespace-nowrap align-middle first:border-l-0 last:border-r-0 pl-5 font-medium text-[#46565f]"><span class="mr-2 inline-flex size-7 items-center justify-center rounded-sm bg-[#f2ebf8] text-[#35004b]"><Building2 :size="14" /></span>{{ account.name }}</td><td class="h-auto px-[12px] py-[10px] border border-[#d8d0df] text-sm whitespace-nowrap align-middle first:border-l-0 last:border-r-0 text-right text-[#69767c]">{{ account.stays }}</td><td class="h-auto px-[12px] py-[10px] border border-[#d8d0df] text-sm whitespace-nowrap align-middle first:border-l-0 last:border-r-0 text-right text-[#52616a]">{{ peso(account.total) }}</td><td class="h-auto px-[12px] py-[10px] border border-[#d8d0df] text-sm whitespace-nowrap align-middle first:border-l-0 last:border-r-0 text-right text-[#44815a]">{{ peso(account.paid) }}</td><td class="h-auto px-[12px] py-[10px] border border-[#d8d0df] text-sm whitespace-nowrap align-middle first:border-l-0 last:border-r-0 text-right text-[#52616a]">{{ peso(account.inHouse) }}</td><td v-for="bucket in agingBuckets" :key="bucket" class="h-auto px-[12px] py-[10px] border border-[#d8d0df] text-sm whitespace-nowrap align-middle first:border-l-0 last:border-r-0 text-right" :class="(account.aging[bucket] || 0) > 0 && bucket !== '0–30 days' ? 'font-semibold text-[#a25454]' : 'text-[#69767c]'">{{ peso((account.aging[bucket] || 0)) }}</td><td class="h-auto px-[12px] py-[10px] border border-[#d8d0df] text-sm whitespace-nowrap align-middle first:border-l-0 last:border-r-0 text-right font-semibold" :class="account.due ? 'text-[#a25454]' : 'text-[#44815a]'">{{ peso(account.due) }}</td><td class="h-auto px-[12px] py-[10px] border border-[#d8d0df] text-sm whitespace-nowrap text-[#22182a] align-middle first:border-l-0 last:border-r-0 pr-5 text-right"><button class="inline-flex min-h-[38px] items-center justify-center gap-[6px] border border-[#35004b] rounded-sm bg-[#35004b] px-[14px] text-sm font-semibold whitespace-nowrap text-white hover:enabled:bg-[#4a0a66] disabled:cursor-not-allowed disabled:opacity-[.45] in-data-shell:border-[#35004b] in-data-shell:bg-[#35004b] in-data-shell:text-white in-data-shell:enabled:hover:border-[#4a0a66] in-data-shell:enabled:hover:bg-[#4a0a66]" @click="openCompany(account.name)">Open ledger</button></td></tr><tr v-if="companyAccounts.length === 0"><td colspan="11" class="py-14 text-center text-sm text-[#8c858f]">No corporate stays are on account yet.</td></tr></tbody></table></div></div>
    </div>
  </section>

  <div v-if="selectedReservation" class="fixed inset-0 z-[60] flex items-center justify-center overflow-y-auto bg-[rgb(24_34_39_/_38%)] p-[16px]" @click.self="closeFolio">
    <section class="flex w-[min(100%,_980px)] max-h-[calc(100vh_-_28px)] flex-col overflow-hidden border border-[#e6dfeb] rounded-[10px] bg-[#fbf9fc] shadow-[0_24px_70px_rgb(35_25_45_/_24%)]" role="dialog" aria-modal="true" aria-labelledby="folio-title">
      <header class="flex items-start justify-between bg-[#2a2032] p-[16px_20px]"><div><p class="text-xs font-semibold uppercase tracking-[0.13em] text-white/70">Guest folio · {{ folioId(selectedReservation) }}<span v-if="isCashBasisReservation(selectedReservation)" class="ml-2 rounded-xs bg-white/15 px-1.5 py-0.5 text-white">CASH BASIS · PA</span></p><h2 id="folio-title" class="mt-1 font-serif text-xl text-white">{{ selectedReservation.guest }}</h2><p class="mt-1 text-xs text-white/75">{{ selectedReservation.id }} · Room {{ selectedReservation.room }} · {{ formatDate(selectedReservation.checkIn) }} – {{ formatDate(selectedReservation.checkOut) }} · {{ nightCount(selectedReservation) }} nights</p></div><button class="rounded-sm p-1.5 text-white/70 hover:bg-white/10" aria-label="Close folio" @click="closeFolio"><X :size="16" /></button></header>
      <div class="flex flex-col gap-[11px] overflow-y-auto p-[14px_16px]">
        <div class="grid grid-cols-3 gap-2"><div class="flex min-h-[56px] flex-col justify-center gap-[3px] border border-[#e6e0eb] rounded-sm bg-[#f7f5f9] px-[12px] py-[8px] [&_span]:text-xs [&_span]:text-[#675e70] [&_strong]:text-base [&_strong]:font-semibold [&_strong]:text-[#22182a] [&_strong]:tabular-nums"><span>Total charges incl. VAT</span><strong>{{ peso(total(selectedReservation)) }}</strong></div><div class="flex min-h-[56px] flex-col justify-center gap-[3px] border border-[#e6e0eb] rounded-sm bg-[#f7f5f9] px-[12px] py-[8px] [&_span]:text-xs [&_span]:text-[#675e70] [&_strong]:text-base [&_strong]:font-semibold [&_strong]:text-[#22182a] [&_strong]:tabular-nums"><span>Payments</span><strong class="text-[#44815a]">{{ peso(paid(selectedReservation)) }}</strong></div><div class="flex min-h-[56px] flex-col justify-center gap-[3px] border border-[#e6e0eb] rounded-sm bg-[#f7f5f9] px-[12px] py-[8px] [&_span]:text-xs [&_span]:text-[#675e70] [&_strong]:text-base [&_strong]:font-semibold [&_strong]:text-[#22182a] [&_strong]:tabular-nums"><span>Amount due</span><strong :class="balance(selectedReservation) ? 'text-[#a25454]' : 'text-[#44815a]'">{{ peso(balance(selectedReservation)) }}</strong></div></div>
        <div v-if="isCashBasisReservation(selectedReservation)" class="rounded-sm border border-[#efd7a3] bg-[#fffdf7] px-3 py-2 text-xs text-[#785920]"><strong>CASH BASIS · PA</strong><span class="ml-2">Signing deposit available: {{ peso((selectedReservation.cashBasisDepositBalance || 0)) }}</span><span v-if="selectedReservation.cashBasisDepositAlert" class="mt-1 block text-[#9a5555]">{{ selectedReservation.cashBasisDepositAlert }}</span></div>
        <div class="flex flex-wrap gap-2"><button class="inline-flex min-h-[38px] items-center justify-center gap-[6px] border border-[#35004b] rounded-sm bg-[#35004b] px-[14px] text-sm font-semibold whitespace-nowrap text-white hover:enabled:bg-[#4a0a66] disabled:cursor-not-allowed disabled:opacity-[.45] in-data-shell:border-[#35004b] in-data-shell:bg-[#35004b] in-data-shell:text-white in-data-shell:enabled:hover:border-[#4a0a66] in-data-shell:enabled:hover:bg-[#4a0a66]" @click="printInvoice"><FileText :size="13" /> Print guest folio</button><button v-if="balance(selectedReservation) <= 0 && !['Cancelled', 'No show'].includes(selectedReservation.status)" class="inline-flex min-h-[38px] items-center justify-center gap-[6px] border border-[#35004b] rounded-sm bg-[#35004b] px-[14px] text-sm font-semibold whitespace-nowrap text-white hover:enabled:bg-[#4a0a66] disabled:cursor-not-allowed disabled:opacity-[.45] in-data-shell:border-[#35004b] in-data-shell:bg-[#35004b] in-data-shell:text-white in-data-shell:enabled:hover:border-[#4a0a66] in-data-shell:enabled:hover:bg-[#4a0a66]" @click="printGuestId"><FileText :size="13" /> Prepare guest ID</button><span v-else-if="balance(selectedReservation) > 0" class="self-center text-xs text-[#8c858f]">Guest ID available after bill settlement</span><button class="inline-flex items-center justify-center gap-[6px] border border-[#e6e0eb] rounded-sm bg-white px-[12px] py-[7px] text-sm font-medium whitespace-nowrap text-[#35004b] hover:border-[#35004b] hover:bg-[#f1e9f5]" @click="showChargeForm = !showChargeForm; chargeError = ''"><Plus :size="13" /> {{ showChargeForm ? 'Cancel charge' : 'Add charge' }}</button><button class="inline-flex items-center justify-center gap-[6px] border border-[#e6e0eb] rounded-sm bg-white px-[12px] py-[7px] text-sm font-medium whitespace-nowrap text-[#35004b] hover:border-[#35004b] hover:bg-[#f1e9f5]" @click="paymentAmount = windowBalance(selectedReservation).toFixed(2); paymentError = ''"><ArrowDownLeft :size="13" /> Record receipt</button></div>
        <div v-if="showChargeForm" class="grid grid-cols-[repeat(auto-fit,_minmax(130px,_1fr))] gap-[7px] border border-[#ece7ee] rounded-[6px] bg-[#fffdfb] p-[9px]"><label class="sr-only" for="folio-charge-choice">Charge description</label><select id="folio-charge-choice" v-model="chargeDescription" class="block h-[40px] w-full border border-[#e6e0eb] rounded-sm bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none mt-0"><option>Restaurant - Dinner</option><option>Room service</option><option>Laundry</option><option>Minibar</option><option>Parking</option><option>Other service</option><option>Other</option></select><input v-if="chargeDescription === 'Other'" v-model="customChargeDescription" class="block h-[40px] w-full border border-[#e6e0eb] rounded-sm bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none mt-0" placeholder="Describe the service" aria-label="Other charge description" /><label class="sr-only" for="folio-charge-reference-2">Charge reference</label><input id="folio-charge-reference-2" v-model="chargeReference" class="block h-[40px] w-full border border-[#e6e0eb] rounded-sm bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none mt-0" placeholder="Reference (optional)" /><label class="sr-only" for="folio-charge-amount-2">Charge amount</label><input id="folio-charge-amount-2" v-model="chargeAmount" class="block h-[40px] w-full border border-[#e6e0eb] rounded-sm bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none mt-0" type="number" min="0.01" step="0.01" placeholder="Amount" /><button class="inline-flex min-h-[38px] items-center justify-center gap-[6px] border border-[#35004b] rounded-sm bg-[#35004b] px-[14px] text-sm font-semibold whitespace-nowrap text-white hover:enabled:bg-[#4a0a66] disabled:cursor-not-allowed disabled:opacity-[.45] in-data-shell:border-[#35004b] in-data-shell:bg-[#35004b] in-data-shell:text-white in-data-shell:enabled:hover:border-[#4a0a66] in-data-shell:enabled:hover:bg-[#4a0a66]" @click="addCharge"><Plus :size="12" /> Post</button><p v-if="chargeError" class="text-xs text-[#a25454]">{{ chargeError }}</p></div>

        <section v-if="hasWindowB(selectedReservation)" class="min-w-0 border border-[#ebe6ed] rounded-[6px] bg-[#fffdfb] p-[11px]">
          <div class="flex flex-wrap items-center justify-between gap-2"><div><h3 class="text-sm font-semibold text-[#4d4355]">Billing windows</h3><p class="mt-0.5 text-xs text-[#8c858f]">One stay, two bills. Routing rules decide which bill each charge lands on.</p></div><button class="inline-flex items-center justify-center gap-[6px] border border-[#e6e0eb] rounded-sm bg-white px-[12px] py-[7px] text-sm font-medium whitespace-nowrap text-[#35004b] hover:border-[#35004b] hover:bg-[#f1e9f5]" @click="showRouting = !showRouting"><ArrowLeftRight :size="12" /> {{ showRouting ? 'Hide routing' : 'Edit routing' }}</button></div>
          <div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2"><div v-for="summary in [windowSummaries(selectedReservation).A, windowSummaries(selectedReservation).B]" :key="summary.window" class="rounded-sm border p-3" :class="summary.window === 'A' ? 'border-[#e3dcea] bg-[#fbf9fd]' : 'border-[#d9e3ef] bg-[#f7fafd]'"><div class="flex items-center justify-between"><span class="text-sm font-semibold" :class="summary.window === 'A' ? 'text-[#5d3f7e]' : 'text-[#3f5f86]'">Window {{ summary.window }} · {{ summary.window === 'A' ? 'Guest' : 'Company' }}</span><span class="text-xs text-[#7d7583]">{{ summary.payer }}</span></div><div class="mt-2 grid grid-cols-3 gap-1 text-xs text-[#7d7583]"><span>Total<strong class="block text-xs text-[#3d3346]">{{ peso(summary.total) }}</strong></span><span>Paid<strong class="block text-xs text-[#44815a]">{{ peso(summary.paid) }}</strong></span><span>Balance<strong class="block text-xs" :class="summary.balance > 0.005 ? 'text-[#a25454]' : 'text-[#44815a]'">{{ peso(summary.balance) }}</strong></span></div></div></div>
          <div v-if="showRouting" class="mt-3 overflow-hidden rounded-sm border border-[#ece7ee]"><div v-for="category in chargeCategories" :key="category" class="flex items-center justify-between border-b border-[#f1edf2] px-3 py-2 last:border-b-0"><span class="text-sm text-[#4d4355]">{{ category }}</span><div class="flex overflow-hidden rounded-sm border border-[#e3dcea] text-xs font-medium"><button v-for="window in (['A', 'B'] as const)" :key="window" class="px-3 py-1" :class="routedWindow(selectedReservation, category) === window ? (window === 'A' ? 'bg-[#35004b] text-white' : 'bg-[#3f6a9a] text-white') : 'bg-white text-[#7d7583]'" @click="setRouting(category, window)">{{ window === 'A' ? 'A · Guest' : 'B · Company' }}</button></div></div></div>
        </section>

        <section class="min-w-0 border border-[#ebe6ed] rounded-[6px] bg-[#fffdfb] p-[11px]"><div class="flex items-center justify-between"><h3 class="text-sm font-semibold text-[#4d4355]">Rate by night</h3><span class="text-xs text-[#8c858f]">Posted nights are locked. Change a future night’s price here.</span></div><div class="mt-2 flex flex-wrap gap-2"><label v-for="night in rateSchedule" :key="night.date" class="flex flex-col rounded-sm border px-2.5 py-1.5 text-xs" :class="night.posted ? 'border-[#e4efe7] bg-[#f5faf6] text-[#5b7a64]' : night.custom ? 'border-[#e6d8f2] bg-[#fbf7fe] text-[#6a4a8a]' : 'border-[#ece7ee] bg-white text-[#7d7583]'"><span>{{ formatHotelDate(night.date, { weekday: 'short', day: '2-digit', month: 'short' }) }} · {{ night.posted ? 'Posted' : night.custom ? 'Custom' : 'Scheduled' }}</span><input class="mt-0.5 w-24 bg-transparent text-sm font-semibold text-[#3d3346] outline-none" type="number" min="1" step="0.01" :value="night.amount" :disabled="night.posted" :aria-label="`Rate for ${night.date}`" @change="setNightRate(night.date, ($event.target as HTMLInputElement).value)" /></label></div></section>

        <section class="min-w-0 border border-[#ebe6ed] rounded-[6px] bg-[#fffdfb] p-[11px]"><div class="flex items-center justify-between"><h3 class="text-sm font-semibold text-[#4d4355]">Account activity</h3><button class="text-xs font-medium text-[#35004b]" @click="printInvoice">Preview / print guest folio</button></div><div class="mt-2 overflow-x-auto"><table class="w-full border-collapse text-left text-sm [&_th]:bg-[var(--canvas,#f7f5f9)] [&_th]:px-[12px] [&_th]:py-[8px] [&_th]:text-sm [&_th]:font-semibold [&_th]:whitespace-nowrap [&_th]:text-[var(--muted,#675e70)] [&_th]:border [&_th]:border-[#d8d0df] [&_th]:align-middle [&_td]:border [&_td]:border-[#d8d0df] [&_td]:align-middle [&_td]:px-[12px] [&_td]:py-[10px] [&_tr>:first-child]:border-l-0 [&_tr>:last-child]:border-r-0 [&_thead_tr>*]:border-t-0 [&_tbody_tr:last-child>*]:border-b-0 [&_tbody_tr:hover>td]:bg-[#fbf9fc] min-w-[850px]"><thead><tr class="[&_th]:h-auto [&_th]:bg-[#f7f5f9]! [&_th]:px-[12px] [&_th]:py-[8px] [&_th]:border [&_th]:border-[#d8d0df] [&_th]:text-left [&_th]:text-sm [&_th]:font-semibold [&_th]:whitespace-nowrap [&_th]:text-[#675e70]!"><th>Date</th><th>Description</th><th>Reference</th><th v-if="hasWindowB(selectedReservation)">Window</th><th class="text-right">Charge</th><th>Status</th><th class="min-w-[180px]">Actions</th></tr></thead><tbody>
          <tr v-for="(charge, index) in roomChargeRows" :key="charge.id || `room-${index}`" class="[&_td:last-child]:min-w-[180px] [&_td]:border [&_td]:border-[#d8d0df] [&_td]:px-[12px] [&_td]:py-[9px]! [&_td]:text-sm [&_td]:align-middle" :class="!isActiveCharge(charge) ? '[&_td]:text-[#98909b]' : '[&_td]:text-[#22182a]'"><td>{{ formatDate(charge.date) }}</td><td>{{ charge.description }}<span v-if="charge.movedToReservationId" class="block text-xs">{{ charge.status === 'Moved' ? 'Moved' : 'Split' }} to {{ charge.movedToReservationId }}</span><span v-if="charge.voidReason" class="block text-xs">{{ charge.status === 'Voided' ? 'Void' : 'Adjustment' }} reason: {{ charge.voidReason }}</span></td><td>{{ charge.reference || '—' }}</td><td v-if="hasWindowB(selectedReservation)"><button class="rounded-xs px-1.5 py-0.5 text-xs font-semibold" :class="chargeWindow(selectedReservation, charge, 'room') === 'A' ? 'bg-[#f1eaf8] text-[#35004b]' : 'bg-[#e8f0f9] text-[#3f6a9a]'" title="Move to the other window" :disabled="!isActiveCharge(charge)" @click="flipChargeWindow(charge, 'room')">{{ chargeWindow(selectedReservation, charge, 'room') }}</button></td><td class="text-right">{{ peso(charge.amount) }}</td><td><span class="inline-flex rounded-sm px-[8px] py-[2px] text-xs font-semibold whitespace-nowrap" :class="!isActiveCharge(charge) ? 'bg-[#f0edf1] text-[#827b87]' : 'bg-[#e6f3ec] text-[#1f7a55]'">{{ charge.status || 'Posted' }}</span></td><td><div v-if="isActiveCharge(charge)" class="flex min-w-[164px] justify-end gap-[4px]"><button class="inline-flex min-h-[24px] items-center justify-center gap-[3px] border border-[#e8e2eb] rounded-[4px] bg-white p-[0_5px] text-[#6f5b80] text-xs font-medium whitespace-nowrap hover:border-[#d1bfdf] hover:bg-[#f6f0fa]" title="Split this room charge between stays" @click="startChargeOperation('split', charge, 'room')"><Split :size="11" /> Split</button><button class="inline-flex min-h-[24px] items-center justify-center gap-[3px] border border-[#e8e2eb] rounded-[4px] bg-white p-[0_5px] text-[#6f5b80] text-xs font-medium whitespace-nowrap hover:border-[#d1bfdf] hover:bg-[#f6f0fa]" title="Move this room charge to another stay" @click="startChargeOperation('move', charge, 'room')"><ArrowUpRight :size="11" /> Move</button><button class="inline-flex min-h-[24px] items-center justify-center gap-[3px] border border-[#e8e2eb] rounded-[4px] bg-white p-[0_5px] text-xs font-medium whitespace-nowrap text-[#a35d5a] hover:border-[#e5c5c2] hover:bg-[#fcf3f2]" title="Void this room charge" @click="startVoid(charge, 'room')"><Undo2 :size="11" /> Void</button></div><button v-else-if="charge.status === 'Voided'" class="inline-flex min-h-[24px] items-center justify-center gap-[3px] border border-[#e8e2eb] rounded-[4px] bg-white p-[0_5px] text-[#6f5b80] text-xs font-medium whitespace-nowrap hover:border-[#d1bfdf] hover:bg-[#f6f0fa]" title="Print a credit note for this voided charge" @click="printCreditNote(charge)">Credit note</button></td></tr>
          <tr v-if="selectedReservation.otherCharges > 0" class="[&_td:last-child]:min-w-[180px] [&_td]:border [&_td]:border-[#d8d0df] [&_td]:px-[12px] [&_td]:py-[9px]! [&_td]:text-sm [&_td]:align-middle [&_td]:text-[#22182a]"><td>{{ formatDate(selectedReservation.checkIn) }}</td><td>Other stay charges</td><td>—</td><td v-if="hasWindowB(selectedReservation)">{{ routedWindow(selectedReservation, 'Other') }}</td><td class="text-right">{{ peso(selectedReservation.otherCharges) }}</td><td><span class="inline-flex rounded-sm bg-[#e6f3ec] px-[8px] py-[2px] text-xs font-semibold whitespace-nowrap text-[#1f7a55]">Posted</span></td><td></td></tr>
          <tr v-for="(charge, index) in selectedReservation.charges || []" :key="charge.id || `${charge.date}-${index}`" class="[&_td:last-child]:min-w-[180px] [&_td]:border [&_td]:border-[#d8d0df] [&_td]:px-[12px] [&_td]:py-[9px]! [&_td]:text-sm [&_td]:align-middle" :class="!isActiveCharge(charge) ? '[&_td]:text-[#98909b]' : '[&_td]:text-[#22182a]'"><td>{{ formatDate(charge.date) }}</td><td>{{ charge.description }}<span v-if="charge.movedToReservationId" class="block text-xs">{{ charge.status === 'Moved' ? 'Moved' : 'Split' }} to {{ charge.movedToReservationId }}</span><span v-if="charge.voidReason" class="block text-xs">{{ charge.status === 'Voided' ? 'Void' : 'Adjustment' }} reason: {{ charge.voidReason }}</span></td><td>{{ charge.reference || '—' }}</td><td v-if="hasWindowB(selectedReservation)"><button class="rounded-xs px-1.5 py-0.5 text-xs font-semibold" :class="chargeWindow(selectedReservation, charge, 'service') === 'A' ? 'bg-[#f1eaf8] text-[#35004b]' : 'bg-[#e8f0f9] text-[#3f6a9a]'" title="Move to the other window" :disabled="!isActiveCharge(charge)" @click="flipChargeWindow(charge, 'service')">{{ chargeWindow(selectedReservation, charge, 'service') }}</button></td><td class="text-right">{{ peso(charge.amount) }}</td><td><span class="inline-flex rounded-sm px-[8px] py-[2px] text-xs font-semibold whitespace-nowrap" :class="!isActiveCharge(charge) ? 'bg-[#f0edf1] text-[#827b87]' : 'bg-[#e6f3ec] text-[#1f7a55]'">{{ charge.status || 'Posted' }}</span></td><td><div v-if="isActiveCharge(charge)" class="flex min-w-[164px] justify-end gap-[4px]"><button class="inline-flex min-h-[24px] items-center justify-center gap-[3px] border border-[#e8e2eb] rounded-[4px] bg-white p-[0_5px] text-[#6f5b80] text-xs font-medium whitespace-nowrap hover:border-[#d1bfdf] hover:bg-[#f6f0fa]" title="Split this charge between stays" @click="startChargeOperation('split', charge)"><Split :size="11" /> Split</button><button class="inline-flex min-h-[24px] items-center justify-center gap-[3px] border border-[#e8e2eb] rounded-[4px] bg-white p-[0_5px] text-[#6f5b80] text-xs font-medium whitespace-nowrap hover:border-[#d1bfdf] hover:bg-[#f6f0fa]" title="Move this charge to another stay" @click="startChargeOperation('move', charge)"><ArrowUpRight :size="11" /> Move</button><button class="inline-flex min-h-[24px] items-center justify-center gap-[3px] border border-[#e8e2eb] rounded-[4px] bg-white p-[0_5px] text-xs font-medium whitespace-nowrap text-[#a35d5a] hover:border-[#e5c5c2] hover:bg-[#fcf3f2]" title="Void this charge" @click="startVoid(charge)"><Undo2 :size="11" /> Void</button></div><button v-else-if="charge.status === 'Voided'" class="inline-flex min-h-[24px] items-center justify-center gap-[3px] border border-[#e8e2eb] rounded-[4px] bg-white p-[0_5px] text-[#6f5b80] text-xs font-medium whitespace-nowrap hover:border-[#d1bfdf] hover:bg-[#f6f0fa]" title="Print a credit note for this voided charge" @click="printCreditNote(charge)">Credit note</button></td></tr>
          <tr v-if="selectedReservation.discount" class="[&_td:last-child]:min-w-[180px] [&_td]:border [&_td]:border-[#d8d0df] [&_td]:px-[12px] [&_td]:py-[9px]! [&_td]:text-sm [&_td]:align-middle [&_td]:text-[#715392]"><td>{{ formatDate(selectedReservation.checkIn) }}</td><td>Discount · {{ selectedReservation.discount.reason }}</td><td>—</td><td v-if="hasWindowB(selectedReservation)">{{ routedWindow(selectedReservation, 'Room') }}</td><td class="text-right">−{{ peso(selectedReservation.discount.amount) }}</td><td><span class="inline-flex rounded-sm bg-[#e6f3ec] px-[8px] py-[2px] text-xs font-semibold whitespace-nowrap text-[#1f7a55]">Applied</span></td><td></td></tr>
          <tr class="[&_td:last-child]:min-w-[180px] [&_td]:border [&_td]:border-[#d8d0df] [&_td]:px-[12px] [&_td]:py-[9px]! [&_td]:text-sm [&_td]:align-middle [&_td]:text-[#22182a]"><td>{{ formatDate(selectedReservation.checkIn) }}</td><td>{{ selectedReservation.taxExempt ? 'VAT exempt' : vatLabel }}</td><td>{{ selectedReservation.taxExemptionRef || '—' }}</td><td v-if="hasWindowB(selectedReservation)">A+B</td><td class="text-right">{{ peso(vat(selectedReservation)) }}</td><td><span class="inline-flex rounded-sm bg-[#e6f3ec] px-[8px] py-[2px] text-xs font-semibold whitespace-nowrap text-[#1f7a55]">{{ selectedReservation.taxExempt ? 'Exempt' : 'Posted' }}</span></td><td></td></tr>
          <tr v-if="(selectedReservation.charges || []).length === 0 && selectedReservation.otherCharges === 0"><td :colspan="hasWindowB(selectedReservation) ? 7 : 6" class="py-5 text-center text-xs text-[#938b98]">No service charges posted yet.</td></tr>
        </tbody></table></div>
        <div class="mt-2 flex flex-wrap justify-end gap-x-5 gap-y-1 text-xs text-[#7d7583]"><span>Subtotal {{ peso(subtotal(selectedReservation)) }}</span><span>VAT {{ peso(vat(selectedReservation)) }}</span><strong class="text-[#4c3a5e]">Folio total {{ peso(total(selectedReservation)) }}</strong></div></section>

        <div class="grid grid-cols-1 gap-3 lg:grid-cols-[1fr_1fr]">
          <section class="min-w-0 border border-[#ebe6ed] rounded-[6px] bg-[#fffdfb] p-[11px]"><div class="flex items-center justify-between"><h3 class="text-sm font-semibold text-[#4d4355]">Record payment</h3><span class="text-xs text-[#8c858f]">No overpayment · stamped to your till</span></div><div v-if="hasWindowB(selectedReservation)" class="mt-2 flex gap-1"><button v-for="window in (['A', 'B'] as const)" :key="window" class="rounded-sm px-[10px] py-[6px] text-sm whitespace-nowrap hover:text-[#22182a]" :class="paymentWindow === window ? 'bg-[#f1e9f5] font-semibold text-[#35004b]' : 'font-medium text-[#675e70]'" @click="paymentWindow = window; paymentAmount = windowBalance(selectedReservation).toFixed(2)">Pay window {{ window }} · {{ peso(windowSummaries(selectedReservation)[window].balance) }}</button></div><div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-[1fr_110px_auto]"><label class="sr-only" for="folio-payment-method">Payment method</label><select id="folio-payment-method" v-model="paymentMethod" class="block h-[40px] w-full border border-[#e6e0eb] rounded-sm bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none mt-0"><option>Cash</option><option>Card</option><option>Mobile money</option><option>Bank transfer</option></select><label class="sr-only" for="folio-payment-amount">Payment amount</label><input id="folio-payment-amount" v-model="paymentAmount" type="number" min="0.01" step="0.01" class="block h-[40px] w-full border border-[#e6e0eb] rounded-sm bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none mt-0" placeholder="Amount" /><button class="inline-flex min-h-[38px] items-center justify-center gap-[6px] border border-[#35004b] rounded-sm bg-[#35004b] px-[14px] text-sm font-semibold whitespace-nowrap text-white hover:enabled:bg-[#4a0a66] disabled:cursor-not-allowed disabled:opacity-[.45] in-data-shell:border-[#35004b] in-data-shell:bg-[#35004b] in-data-shell:text-white in-data-shell:enabled:hover:border-[#4a0a66] in-data-shell:enabled:hover:bg-[#4a0a66]" :disabled="balance(selectedReservation) <= 0" @click="recordReceipt">Receive</button></div><p v-if="paymentError" class="mt-2 text-xs text-[#a25454]">{{ paymentError }}</p><div v-if="selectedReservation.payments?.length" class="mt-2 space-y-1 border-t border-[#eee9ef] pt-2"><p v-for="(payment, index) in selectedReservation.payments" :key="index" class="flex justify-between text-xs text-[#7b747f]"><span>{{ payment.method }}<template v-if="payment.window"> · window {{ payment.window }}</template> · {{ formatDate(payment.receivedAt.slice(0, 10)) }}<template v-if="payment.cashier"> · {{ payment.cashier }}</template></span><span class="font-medium text-[#44815a]">{{ peso(payment.amount) }}</span></p></div></section>
          <p v-if="printError" role="alert" class="mb-2 text-sm text-[#8f3b3b]">{{ printError }}</p>
          <section v-if="voidTarget" class="border border-[#e6ddec] rounded-[6px] bg-[#fcf9ff] p-[11px]"><h3 class="text-sm font-semibold text-[#6b4f4c]">Void charge · audit record retained</h3><p class="mt-1 text-xs text-[#81797d]">{{ voidTarget.charge.description }} · {{ peso(voidTarget.charge.amount) }}</p><label class="block text-sm font-semibold text-[#675e70] mt-2">Void reason<input v-model="voidReason" class="mt-[6px] block h-[40px] w-full border border-[#e6e0eb] rounded-sm bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" placeholder="Reason required" /></label><p v-if="voidError" class="mt-1 text-xs text-[#a25454]">{{ voidError }}</p><div class="mt-2 flex justify-end gap-2"><button class="inline-flex min-h-[38px] items-center justify-center gap-[6px] border border-[#e6e0eb] rounded-sm bg-white px-[14px] text-sm font-medium text-[#22182a] hover:bg-[#f7f5f9]" @click="voidTarget = null">Cancel</button><button class="inline-flex min-h-[34px] items-center border border-[#a75e59] rounded-[5px] bg-[#a75e59] p-[0_10px] text-white text-xs font-semibold" @click="voidCharge">Void charge</button></div></section>
          <section v-else-if="chargeOperation" class="border border-[#e6ddec] rounded-[6px] bg-[#fcf9ff] p-[11px]"><h3 class="text-sm font-semibold text-[#4c3a5e]">{{ chargeOperation.mode === 'split' ? 'Split charge between stays' : 'Move charge to another stay' }}</h3><p class="mt-1 text-xs text-[#81798a]">The original charge will remain in this folio’s activity as {{ chargeOperation.mode === 'split' ? 'Split' : 'Moved' }}.</p><div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2"><label class="block text-sm font-semibold text-[#675e70]">Destination stay<select v-model="targetReservationId" class="mt-[6px] block h-[40px] w-full border border-[#e6e0eb] rounded-sm bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none"><option value="">Choose a stay</option><option v-for="stay in reservations.filter((item) => item.id !== selectedReservation?.id && !['Cancelled', 'No show', 'Checked out'].includes(item.status))" :key="stay.id" :value="stay.id">{{ stay.guest }} · {{ stay.id }} · {{ stay.room }}</option></select></label><label v-if="chargeOperation.mode === 'split'" class="block text-sm font-semibold text-[#675e70]">Amount to move<input v-model="splitAmount" type="number" min="0.01" :max="chargeOperation.charge.amount - 0.01" step="0.01" class="mt-[6px] block h-[40px] w-full border border-[#e6e0eb] rounded-sm bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" /></label></div><label class="block text-sm font-semibold text-[#675e70] mt-2">Reason<input v-model="operationReason" class="mt-[6px] block h-[40px] w-full border border-[#e6e0eb] rounded-sm bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" placeholder="Reason required for the audit trail" /></label><p v-if="operationError" class="mt-1 text-xs text-[#a25454]">{{ operationError }}</p><div class="mt-2 flex justify-end gap-2"><button class="inline-flex min-h-[38px] items-center justify-center gap-[6px] border border-[#e6e0eb] rounded-sm bg-white px-[14px] text-sm font-medium text-[#22182a] hover:bg-[#f7f5f9]" @click="chargeOperation = null">Cancel</button><button class="inline-flex min-h-[38px] items-center justify-center gap-[6px] border border-[#35004b] rounded-sm bg-[#35004b] px-[14px] text-sm font-semibold whitespace-nowrap text-white hover:enabled:bg-[#4a0a66] disabled:cursor-not-allowed disabled:opacity-[.45] in-data-shell:border-[#35004b] in-data-shell:bg-[#35004b] in-data-shell:text-white in-data-shell:enabled:hover:border-[#4a0a66] in-data-shell:enabled:hover:bg-[#4a0a66]" @click="confirmChargeOperation">{{ chargeOperation.mode === 'split' ? 'Split charge' : 'Move charge' }}</button></div></section>
        </div>
      </div>
      <footer class="flex justify-end border-t border-[#ece7ee] px-5 py-3"><button class="inline-flex min-h-[38px] items-center justify-center gap-[6px] border border-[#e6e0eb] rounded-sm bg-white px-[14px] text-sm font-medium text-[#22182a] hover:bg-[#f7f5f9]" @click="closeFolio">Close folio</button></footer>
    </section>
  </div>

  <div v-if="selectedCompany" class="fixed inset-0 z-[60] flex items-center justify-center overflow-y-auto bg-[rgb(24_34_39_/_38%)] p-[16px]" @click.self="selectedCompany = ''">
    <section class="flex max-h-[calc(100vh_-_28px)] flex-col overflow-hidden border border-[#e6dfeb] rounded-[10px] shadow-[0_24px_70px_rgb(35_25_45_/_24%)] w-[min(100%,_820px)] bg-[#fffdfb]" role="dialog" aria-modal="true" aria-labelledby="company-ledger-title">
      <header class="flex items-start justify-between border-b border-[#ece7ee] px-5 py-4"><div><p class="text-sm leading-[1.4] font-medium text-[#675e70]">Corporate account · ledger</p><h2 id="company-ledger-title" class="mt-1 font-serif text-2xl text-[#30243e]">{{ selectedCompany }}</h2><p class="mt-1 text-sm text-[#7d7583]">Window B of every stay billed to this company, aged from checkout.</p></div><button class="rounded-sm p-1.5 text-[#8c858f] hover:bg-[#f4f0f5]" aria-label="Close company ledger" @click="selectedCompany = ''"><X :size="16" /></button></header>
      <div class="flex flex-col gap-[11px] overflow-y-auto p-[16px_20px]"><div class="grid grid-cols-3 gap-2"><div class="flex min-h-[56px] flex-col justify-center gap-[3px] border border-[#e6e0eb] rounded-sm bg-[#f7f5f9] px-[12px] py-[8px] [&_span]:text-xs [&_span]:text-[#675e70] [&_strong]:text-base [&_strong]:font-semibold [&_strong]:text-[#22182a] [&_strong]:tabular-nums"><span>Total billed to company</span><strong>{{ peso(selectedCompanyStays.reduce((sum, stay) => sum + companyOwes(stay).total, 0)) }}</strong></div><div class="flex min-h-[56px] flex-col justify-center gap-[3px] border border-[#e6e0eb] rounded-sm bg-[#f7f5f9] px-[12px] py-[8px] [&_span]:text-xs [&_span]:text-[#675e70] [&_strong]:text-base [&_strong]:font-semibold [&_strong]:text-[#22182a] [&_strong]:tabular-nums"><span>Paid</span><strong class="text-[#44815a]">{{ peso(selectedCompanyStays.reduce((sum, stay) => sum + companyOwes(stay).paid, 0)) }}</strong></div><div class="flex min-h-[56px] flex-col justify-center gap-[3px] border border-[#e6e0eb] rounded-sm bg-[#f7f5f9] px-[12px] py-[8px] [&_span]:text-xs [&_span]:text-[#675e70] [&_strong]:text-base [&_strong]:font-semibold [&_strong]:text-[#22182a] [&_strong]:tabular-nums"><span>Outstanding</span><strong class="text-[#a25454]">{{ peso(companyDue) }}</strong></div></div>
        <div class="mt-3 overflow-x-auto"><table class="w-full border-collapse text-left text-sm [&_th]:bg-[var(--canvas,#f7f5f9)] [&_th]:px-[12px] [&_th]:py-[8px] [&_th]:text-sm [&_th]:font-semibold [&_th]:whitespace-nowrap [&_th]:text-[var(--muted,#675e70)] [&_th]:border [&_th]:border-[#d8d0df] [&_th]:align-middle [&_td]:border [&_td]:border-[#d8d0df] [&_td]:align-middle [&_td]:px-[12px] [&_td]:py-[10px] [&_tr>:first-child]:border-l-0 [&_tr>:last-child]:border-r-0 [&_thead_tr>*]:border-t-0 [&_tbody_tr:last-child>*]:border-b-0 [&_tbody_tr:hover>td]:bg-[#fbf9fc] min-w-[760px]"><thead><tr class="[&_th]:h-auto [&_th]:bg-[#f7f5f9]! [&_th]:px-[12px] [&_th]:py-[8px] [&_th]:border [&_th]:border-[#d8d0df] [&_th]:text-left [&_th]:text-sm [&_th]:font-semibold [&_th]:whitespace-nowrap [&_th]:text-[#675e70]!"><th>Stay / guest</th><th>Room</th><th>Dates</th><th>Age</th><th>Statement</th><th class="text-right">Company bill (B)</th><th class="text-right">Due</th></tr></thead><tbody><tr v-for="stay in selectedCompanyStays" :key="stay.id" class="[&_td:last-child]:min-w-[180px] [&_td]:border [&_td]:border-[#d8d0df] [&_td]:px-[12px] [&_td]:py-[9px]! [&_td]:text-sm [&_td]:align-middle [&_td]:text-[#22182a]"><td>{{ stay.guest }}<span class="block text-xs text-[#958c99]">{{ invoiceId(stay) }}</span></td><td>{{ stay.room }}</td><td>{{ formatDate(stay.checkIn) }} – {{ formatDate(stay.checkOut) }}</td><td><span class="rounded-sm px-2 py-0.5 text-xs font-medium" :class="stayAging(stay) === 'In house' ? 'bg-[#e8f1fd] text-[#426c9a]' : stayAging(stay) === '0–30 days' ? 'bg-[#e8f5ed] text-[#3e7752]' : 'bg-[#fdecec] text-[#a04848]'">{{ stayAging(stay) }}</span><span v-if="invoiceFor(stay)?.is_overdue" class="ml-1 text-xs font-semibold text-[#a04848]">Overdue</span></td><td><span v-if="invoiceFor(stay)?.statement_sent_at" class="text-xs text-[#5b7a64]">Sent {{ formatDate(invoiceFor(stay)!.statement_sent_at!.slice(0, 10)) }}</span><button v-else-if="invoiceFor(stay) && companyOwes(stay).balance > 0" class="inline-flex min-h-[24px] items-center justify-center gap-[3px] border border-[#e8e2eb] rounded-[4px] bg-white p-[0_5px] text-[#6f5b80] text-xs font-medium whitespace-nowrap hover:border-[#d1bfdf] hover:bg-[#f6f0fa]" @click="markStatementSent(stay)"><Mail :size="11" /> Mark sent</button><span v-else class="text-xs text-[#9a919e]">—</span></td><td class="text-right">{{ peso(companyOwes(stay).total) }}</td><td class="text-right font-medium" :class="companyOwes(stay).balance ? 'text-[#a25454]' : 'text-[#44815a]'">{{ peso(companyOwes(stay).balance) }}</td></tr></tbody></table></div>
        <section class="mt-4 rounded-sm border border-[#e8e0ef] bg-[#fcf9ff] p-3"><h3 class="text-sm font-semibold text-[#4c3a5e]">Apply one payment across open bills</h3><p class="mt-1 text-xs text-[#827989]">We allocate it to the oldest outstanding stay first and continue until it is fully applied.</p><div class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-[1fr_150px_auto]"><label class="sr-only" for="company-payment-amount">Company payment amount</label><input id="company-payment-amount" v-model="companyPaymentAmount" type="number" min="0.01" :max="companyDue" step="0.01" class="block h-[40px] w-full border border-[#e6e0eb] rounded-sm bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none mt-0" placeholder="Amount" /><label class="sr-only" for="company-payment-method">Payment method</label><select id="company-payment-method" v-model="companyPaymentMethod" class="block h-[40px] w-full border border-[#e6e0eb] rounded-sm bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none mt-0"><option>Bank transfer</option><option>Card</option><option>Cash</option><option>Mobile money</option></select><button class="inline-flex min-h-[38px] items-center justify-center gap-[6px] border border-[#35004b] rounded-sm bg-[#35004b] px-[14px] text-sm font-semibold whitespace-nowrap text-white hover:enabled:bg-[#4a0a66] disabled:cursor-not-allowed disabled:opacity-[.45] in-data-shell:border-[#35004b] in-data-shell:bg-[#35004b] in-data-shell:text-white in-data-shell:enabled:hover:border-[#4a0a66] in-data-shell:enabled:hover:bg-[#4a0a66]" :disabled="companyDue <= 0" @click="applyCompanyPayment"><ArrowDownLeft :size="13" /> Apply payment</button></div><p v-if="companyPaymentError" class="mt-2 text-xs text-[#a25454]">{{ companyPaymentError }}</p></section>
      </div>
      <footer class="flex justify-end border-t border-[#ece7ee] px-5 py-3"><button class="inline-flex min-h-[38px] items-center justify-center gap-[6px] border border-[#e6e0eb] rounded-sm bg-white px-[14px] text-sm font-medium text-[#22182a] hover:bg-[#f7f5f9]" @click="selectedCompany = ''">Close ledger</button></footer>
    </section>
  </div>

  <article v-if="selectedReservation && printMode !== 'credit-note'" class="hidden [&_header]:flex [&_header]:items-end [&_header]:justify-between [&_header]:border-b-[2px] [&_header]:border-b-[#65428e] [&_header]:pb-[14px] [&_header_p]:text-[#766b7e] [&_header_p]:text-xs [&_header_p]:tracking-[.1em] [&_h1]:font-[Georgia,_serif] [&_h1]:text-2xl [&_header_span]:text-[#65428e] [&_header_span]:text-xs [&_header_span]:font-semibold [&_h2]:mt-[22px] [&_h2]:text-base [&>p]:mt-[5px] [&>p]:text-[#5f5666] [&>p]:text-xs [&_table]:w-full [&_table]:mt-[24px] [&_table]:border-collapse [&_td]:border-b [&_td]:border-b-[#e5e0e8] [&_td]:p-[10px_4px] [&_td]:text-xs [&_td:last-child]:text-right print:visible! print:[&_*]:visible! print:absolute print:inset-0 print:block! print:w-full print:bg-white print:text-[#111] group/print" :data-mode="printMode" :class="printMode === 'guest-id' ? 'print:p-[24px]!' : 'print:p-[38px]'">
    <template v-if="printMode === 'folio'">
      <header><div><p>CTHM HOTEL · FRONT OFFICE<span v-if="isCashBasisReservation(selectedReservation)" class="ml-2 rounded bg-[#fff0ce] px-2 py-1 text-[#785920]">CASH BASIS · PA</span></p><h1>Guest folio</h1></div><span>{{ folioId(selectedReservation) }}</span></header>
      <div class="grid grid-cols-[repeat(3,_1fr)] gap-[10px_18px] mt-[18px] [&_p]:flex [&_p]:flex-col [&_p]:gap-[3px] [&_p]:border-b [&_p]:border-b-[#e5e0e8] [&_p]:pb-[5px] [&_p]:text-xs [&_b]:text-[#766b7e] [&_b]:text-xs [&_b]:font-medium [&_b]:uppercase [&_b]:tracking-[.06em]">
        <p><b>Guest name(s)</b><span>{{ [selectedReservation.guest, ...(selectedReservation.additionalGuests || [])].join(', ') }}</span></p>
        <p><b>Company</b><span>{{ selectedReservation.companyName || (selectedReservation.billingType === 'Company' ? selectedReservation.billingPerson : '—') }}</span></p>
        <p><b>Number of guests</b><span>{{ selectedReservation.guestCount || 1 }}</span></p>
        <p><b>Room no. / type</b><span>{{ selectedReservation.room }} · {{ selectedReservation.roomType || '—' }}</span></p>
        <p><b>Room rate</b><span>{{ peso(selectedReservation.rate) }} / night</span></p>
        <p><b>Address</b><span>{{ selectedReservation.homeAddress || selectedReservation.companyAddress || '—' }}</span></p>
        <p><b>Nationality</b><span>{{ selectedReservation.nationality || '—' }}</span></p>
        <p><b>Phone no.</b><span>{{ selectedReservation.guestPhone || selectedReservation.guestLandline || '—' }}</span></p>
        <p><b>Arrival date</b><span>{{ formatDate(selectedReservation.checkIn) }} · {{ formatTime(selectedReservation.arrivalTime) }}</span></p>
        <p><b>Departure date</b><span>{{ formatDate(selectedReservation.checkOut) }}</span></p>
        <p><b>Billing arrangement</b><span>{{ selectedReservation.billSettlementMethod || selectedReservation.paymentOption || 'Guest account' }}</span></p>
        <p><b>Charge to</b><span>{{ selectedReservation.billingPerson }}</span></p>
        <p><b>Prepared on</b><span>{{ formatDate(today) }}</span></p>
      </div>
      <table class="w-full mt-[18px] border-collapse [&_th]:border-b! [&_th]:border-b-[#8e8194]! [&_th]:p-[7px_4px]! [&_th]:text-[#55445e]! [&_th]:text-xs! [&_th]:text-left! [&_td]:p-[7px_4px]! [&_td]:text-xs! [&_td]:text-left! [&_td:nth-child(4)]:text-right!"><thead><tr><th>Date</th><th>Reference</th><th>Charges / payments</th><th>Balance</th><th>Remarks</th></tr></thead><tbody><tr v-for="(row, index) in folioPrintRows" :key="`${row.reference}-${index}`"><td>{{ formatDate(row.date) }}</td><td>{{ row.reference }}</td><td>{{ row.amount < 0 ? '−' : '' }}{{ peso(Math.abs(row.amount)) }} · {{ row.description }}</td><td>{{ peso(row.balance) }}</td><td>{{ row.remarks || '—' }}</td></tr></tbody></table>
      <div class="w-[min(360px,_100%)] m-[14px_0_0_auto] [&_p]:flex [&_p]:justify-between [&_p]:gap-[16px] [&_p]:border-b [&_p]:border-b-[#e5e0e8] [&_p]:p-[6px_3px] [&_p]:text-xs"><p><span>Total balance</span><b>{{ peso(total(selectedReservation)) }}</b></p><p><span>Less deposit received</span><b>−{{ peso(depositApplied) }}</b></p><p><span>Other payments received</span><b>−{{ peso(Math.max(0, paid(selectedReservation) - depositApplied)) }}</b></p><p v-if="isCashBasisReservation(selectedReservation)"><span>Cash-basis signing deposit held</span><b>{{ peso((selectedReservation.cashBasisDepositBalance || 0)) }}</b></p><p v-if="selectedReservation.cashBasisDepositRefunds?.length"><span>Cash-basis deposit refunded</span><b>{{ peso(selectedReservation.cashBasisDepositRefunds.reduce((sum, entry) => sum + entry.amount, 0)) }}</b></p><p class="text-[#4e2a5d] text-xs! font-bold"><span>Balance / amount payable</span><b>{{ peso(balance(selectedReservation)) }}</b></p><p><span>Remarks</span><b>{{ selectedReservation.remarks || '—' }}</b></p></div>
      <p class="flex justify-between mt-[40px] text-[#5f5666] text-xs">Guest / authorized representative: ____________________________ <span>Desk clerk: {{ selectedReservation.notedBy || '________________' }}</span></p>
    </template>
    <section v-else class="w-[min(440px,_100%)] m-[55px_auto] border border-[#d9cde0] border-t-[7px] border-t-[#5c2d62] rounded-[12px] p-[24px] shadow-[0_8px_24px_#30243e12] [&_h1]:mt-[8px] [&_h1]:text-[#30243e] [&_h1]:[font:24px_Georgia,_serif] print:group-data-[mode=guest-id]/print:m-[50px_auto] print:group-data-[mode=guest-id]/print:shadow-none"><div class="flex items-center gap-[8px] text-[#5c2d62] font-[Georgia,_serif] text-xl font-bold [&_small]:text-[#847889] [&_small]:[font:600_8px_Arial,_sans-serif] [&_small]:tracking-[.14em]"><span>CTHM</span><small>HOTEL OPERATIONS</small></div><p class="mt-[28px] text-[#766b7e] text-xs font-semibold tracking-[.12em]">GUEST ID · PRESENT AT FRONT DESK</p><h1>{{ selectedReservation.guest }}</h1><p class="mt-[6px] text-[#fb79a6] text-xs font-bold tracking-[.1em]">{{ selectedReservation.guestIdNumber }}</p><div class="grid grid-cols-[1fr_1fr] gap-[12px] mt-[22px] border-t border-t-[#e9e2ed] pt-[16px] [&_p]:flex [&_p]:flex-col [&_p]:gap-[3px] [&_p]:text-xs [&_b]:text-[#766b7e] [&_b]:text-xs [&_b]:font-medium [&_b]:uppercase"><p><b>Room</b><span>{{ selectedReservation.room }}</span></p><p><b>Guests</b><span>{{ selectedReservation.guestCount || 1 }}</span></p><p><b>Arrival</b><span>{{ formatDate(selectedReservation.checkIn) }}</span></p><p><b>Departure</b><span>{{ formatDate(selectedReservation.checkOut) }}</span></p></div><p class="mt-[20px] border-t border-t-[#e9e2ed] pt-[12px] text-[#766b7e] text-xs">Please keep this card during your stay.</p></section>
  </article>
  <GuestDocumentPrint :document="printDocument" />
</template>
