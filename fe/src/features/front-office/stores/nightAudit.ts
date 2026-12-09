import { ref } from 'vue'
import type { ApiChecklist, ApiNightAuditSummary } from '@/api/types'
import { dateKey } from '@/features/front-office/stores/reservations'
import { hotelDateKey } from '@/utils/time'

export type NightAuditNoShowRecord = {
  reservationId: number
  confirmationNumber: string
  guestName: string
}

export type NightAuditRun = {
  id: string
  apiId?: number
  businessDate: string
  nextBusinessDate: string
  roomCharges: number
  otherCharges: number
  tax: number
  payments: number
  currency?: string
  noShows: string[]
  noShowDetails?: NightAuditNoShowRecord[]
  /** No-show and late-cancellation fees posted during this business date. */
  policyFees?: number
  /** Checklist results captured when the day was closed. */
  checklist?: { step: string; result: string }[]
  completedAt: string
  completedBy: string
}

/** The hotel's accounting day, from the API. It moves forward only when night audit closes the day. */
export const businessDate = ref(hotelDateKey())
export const nightAuditRuns = ref<NightAuditRun[]>([])

export function nextDate(value: string) {
  const date = new Date(`${value}T12:00:00`)
  date.setDate(date.getDate() + 1)
  return dateKey(date)
}

function roundMoney(value: number) {
  return Math.round(value * 100) / 100
}

export function summarizeAuditRun(run: NightAuditRun) {
  const otherAndFees = roundMoney(run.otherCharges + (run.policyFees || 0))
  const totalCharges = roundMoney(run.roomCharges + otherAndFees + run.tax)
  const netDay = roundMoney(totalCharges - run.payments)
  return {
    roomCharges: run.roomCharges,
    otherCharges: run.otherCharges,
    policyFees: run.policyFees || 0,
    otherAndFees,
    tax: run.tax,
    totalCharges,
    payments: run.payments,
    netDay,
  }
}

function csvCell(value: unknown) {
  return `"${String(value ?? '').replaceAll('"', '""')}"`
}

function csvRow(cells: unknown[]) {
  return cells.map(csvCell).join(',')
}

/** Formats a completed night audit run into a flat CSV audit report. */
export function buildAuditRunCsv(run: NightAuditRun): string {
  const totals = summarizeAuditRun(run)
  const lines = [
    csvRow(['Section', 'Item', 'Detail', 'Amount']),
    csvRow(['Header', 'Business date', run.businessDate, '']),
    csvRow(['Header', 'Next business date', run.nextBusinessDate, '']),
    csvRow(['Header', 'Completed by', run.completedBy || '—', '']),
    csvRow(['Header', 'Completed at', run.completedAt, '']),
    csvRow(['Revenue', 'Room charges', 'Nightly room postings', totals.roomCharges.toFixed(2)]),
    csvRow(['Revenue', 'Other charges', 'Service & miscellaneous', totals.otherCharges.toFixed(2)]),
    csvRow(['Revenue', 'Policy fees', 'No-show & cancellation fees', totals.policyFees.toFixed(2)]),
    csvRow(['Revenue', 'Tax', 'VAT', totals.tax.toFixed(2)]),
    csvRow(['Revenue', 'Total charges', 'Room + other + fees + tax', totals.totalCharges.toFixed(2)]),
    csvRow(['Payments', 'Payments received', 'Posted on business day', totals.payments.toFixed(2)]),
    csvRow(['Reconciliation', 'Net for the day', 'Total charges less payments', totals.netDay.toFixed(2)]),
  ]
  for (const step of run.checklist || []) {
    lines.push(csvRow(['Checklist', step.step, step.result, '']))
  }
  const noShows = run.noShowDetails?.length
    ? run.noShowDetails
    : run.noShows.map((code) => ({ reservationId: 0, confirmationNumber: code, guestName: '' }))
  for (const item of noShows) {
    lines.push(csvRow(['No-show', item.confirmationNumber, item.guestName || 'Recorded no-show', '']))
  }
  return lines.join('\r\n')
}

/** Formats the pre-close end-of-day reconciliation snapshot into a CSV audit report. */
export function buildCurrentAuditCsv(summary: ApiNightAuditSummary, checklist: ApiChecklist | null): string {
  const r = summary.revenue
  const lines = [
    csvRow(['Section', 'Item', 'Detail', 'Amount']),
    csvRow(['Header', 'Business date', summary.business_date, '']),
    csvRow(['Header', 'Status', 'Pre-close reconciliation', '']),
    csvRow(['Revenue', 'Posted room charges', 'Already on folios', r.posted_room_charges]),
    csvRow(['Revenue', 'Pending room charges', `${r.pending_room_count} room night(s) to post`, r.pending_room_charges]),
    csvRow(['Revenue', 'Total room charges', 'Projected room revenue', r.total_room_charges]),
    csvRow(['Revenue', 'Other charges', 'Service & misc charges', r.other_charges]),
    csvRow(['Revenue', 'Policy fees', 'No-show & cancellation fees', r.policy_fees]),
    csvRow(['Revenue', 'Projected tax', `VAT (${Math.round(summary.vat_rate * 100)}%)`, r.projected_tax]),
    csvRow(['Revenue', 'Projected total charges', 'Charges + tax', r.projected_total_charges]),
    csvRow(['Cashier', 'Payments received', `${summary.cashier.transactions.length} payment(s)`, r.payments_received]),
    csvRow(['Cashier', 'Petty expenses', `${summary.cashier.petty_expenses.length} recorded`, summary.cashier.petty_expenses_total]),
    csvRow(['Reconciliation', 'Net for the day', 'Projected charges less payments', r.net_for_day]),
    csvRow(['Ledgers', 'Guest ledger', 'In-house window A balance', summary.folios.guest_ledger]),
    csvRow(['Ledgers', 'In-house company ledger', 'In-house window B balance', summary.folios.in_house_company_ledger]),
    csvRow(['Ledgers', 'City ledger', 'Open company invoices', summary.folios.city_ledger]),
  ]
  for (const method of summary.cashier.payments_by_method) {
    lines.push(csvRow(['Payment method', method.method, `${method.count} transaction(s)`, method.total]))
  }
  for (const till of summary.cashier.tills) {
    lines.push(csvRow(['Till', `${till.name}${till.shift ? ` (${till.shift})` : ''}`, `${till.status} · ${till.opened_by || '—'}`, till.closing_amount ?? till.takings]))
  }
  for (const step of checklist?.steps || []) {
    lines.push(csvRow(['Checklist', step.title, step.done ? 'Done' : `${step.items.length} item(s)`, '']))
  }
  for (const ns of summary.no_shows) {
    lines.push(csvRow(['No-show', ns.confirmation_number, ns.guest, ns.fee_posted]))
  }
  return lines.join('\r\n')
}
