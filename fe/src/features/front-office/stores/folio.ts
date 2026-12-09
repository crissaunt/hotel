import { dateKey, VAT_RATE, type FolioCharge, type Reservation, type RoutingRules } from '@/features/front-office/stores/reservations'

/**
 * Shared folio rules: billing windows (routing), nightly rates, and the cancellation / no-show policy.
 * Every screen that shows a bill uses these helpers so the totals agree everywhere.
 */

export type FolioWindow = 'A' | 'B'
export type ChargeCategory = keyof RoutingRules
export const chargeCategories: ChargeCategory[] = ['Room', 'Food & beverage', 'Laundry', 'Parking', 'Other']

const round = (value: number) => Math.round(value * 100) / 100

export function isActiveCharge(charge: FolioCharge) {
  return !['Voided', 'Moved', 'Split'].includes(charge.status || 'Posted')
}

/** Work out a charge's category from its explicit category or its description. */
export function chargeCategory(charge: FolioCharge, kind: 'room' | 'service'): ChargeCategory {
  if (kind === 'room') return 'Room'
  const text = `${charge.category || ''} ${charge.description}`.toLowerCase()
  if (/restaurant|bar|room service|minibar|food|beverage|breakfast|dinner|lunch|pos/.test(text)) return 'Food & beverage'
  if (/laundry|dry clean/.test(text)) return 'Laundry'
  if (/parking|valet/.test(text)) return 'Parking'
  if (/no-show|cancellation/.test(text)) return 'Room'
  return 'Other'
}

/** Window B only exists when someone other than the guest pays part of the bill. */
export function hasWindowB(reservation: Reservation) {
  return reservation.billingType !== 'Guest'
}
export function windowPayer(reservation: Reservation, window: FolioWindow) {
  if (window === 'A') return reservation.guest
  return reservation.billingType === 'Guest' ? reservation.guest : reservation.billingPerson
}

/** Company stays send everything to the company unless routing rules say otherwise. */
export function routedWindow(reservation: Reservation, category: ChargeCategory): FolioWindow {
  if (!hasWindowB(reservation)) return 'A'
  return reservation.routing?.[category] ?? (reservation.billingType === 'Company' ? 'B' : 'A')
}
export function chargeWindow(reservation: Reservation, charge: FolioCharge, kind: 'room' | 'service'): FolioWindow {
  if (!hasWindowB(reservation)) return 'A'
  return charge.window ?? routedWindow(reservation, chargeCategory(charge, kind))
}

/** Every night of the stay, as YYYY-MM-DD dates. */
export function stayNights(reservation: Reservation) {
  const nights: string[] = []
  const cursor = new Date(`${reservation.checkIn}T12:00:00`)
  const end = new Date(`${reservation.checkOut}T12:00:00`)
  while (cursor < end) {
    nights.push(dateKey(cursor))
    cursor.setDate(cursor.getDate() + 1)
  }
  return nights.length ? nights : [reservation.checkIn]
}
export function rateForNight(reservation: Reservation, date: string) {
  return reservation.nightlyRates?.find((night) => night.date === date)?.amount ?? reservation.rate
}

/**
 * Room revenue, night by night: a night the night audit has posted uses its folio line,
 * and any night not yet posted uses the rate schedule. A stay with no posted nights is still billed at the rate.
 */
export function roomRevenue(reservation: Reservation) {
  const postedLines = (reservation.roomCharges || []).filter(isActiveCharge)
  return round(stayNights(reservation).reduce((sum, date) => {
    const posted = postedLines.find((charge) => (charge.date || '').slice(0, 10) === date)
    return sum + (posted ? posted.amount : rateForNight(reservation, date))
  }, 0))
}

/** Sum of one field across the server's folio windows, when the stay has them. */
function serverSum(reservation: Reservation, field: 'subtotal' | 'tax' | 'total' | 'paid' | 'balance') {
  const windows = Object.values(reservation.serverFolios || {})
  return windows.length ? round(windows.reduce((sum, folio) => sum + (folio?.[field] || 0), 0)) : null
}

export function folioSubtotal(reservation: Reservation) {
  const server = serverSum(reservation, 'subtotal')
  if (server !== null) return server
  const service = (reservation.charges || []).filter(isActiveCharge).reduce((sum, charge) => sum + charge.amount, 0)
  return round(Math.max(0, roomRevenue(reservation) + reservation.otherCharges + service - (reservation.discount?.amount || 0)))
}
export function folioVat(reservation: Reservation) {
  const server = serverSum(reservation, 'tax')
  if (server !== null) return server
  return reservation.taxExempt ? 0 : round(folioSubtotal(reservation) * VAT_RATE)
}
export function folioTotal(reservation: Reservation) {
  const server = serverSum(reservation, 'total')
  if (server !== null) return server
  return round(folioSubtotal(reservation) + folioVat(reservation))
}
export function folioPaid(reservation: Reservation) {
  return round(reservation.amountPaid ?? (reservation.payments || []).reduce((sum, payment) => sum + payment.amount, 0))
}
export function folioBalance(reservation: Reservation) {
  const server = serverSum(reservation, 'balance')
  if (server !== null) return server
  return Math.max(0, round(folioTotal(reservation) - folioPaid(reservation)))
}

export type WindowSummary = { window: FolioWindow; payer: string; subtotal: number; vat: number; total: number; paid: number; balance: number }

/** Split the bill into window A (guest) and window B (company / third party). The two windows always add up to the folio total. */
export function windowSummaries(reservation: Reservation): Record<FolioWindow, WindowSummary> {
  if (reservation.serverFolios) {
    const fromServer = (window: FolioWindow): WindowSummary => {
      const folio = reservation.serverFolios?.[window]
      return folio
        ? { window, payer: folio.payer || windowPayer(reservation, window), subtotal: folio.subtotal, vat: folio.tax, total: folio.total, paid: folio.paid, balance: folio.balance }
        : { window, payer: windowPayer(reservation, window), subtotal: 0, vat: 0, total: 0, paid: 0, balance: 0 }
    }
    return { A: fromServer('A'), B: fromServer('B') }
  }
  const sums: Record<FolioWindow, number> = { A: 0, B: 0 }
  if (reservation.roomCharges) {
    reservation.roomCharges.filter(isActiveCharge).forEach((charge) => { sums[chargeWindow(reservation, charge, 'room')] += charge.amount })
  } else {
    sums[routedWindow(reservation, 'Room')] += roomRevenue(reservation)
  }
  ;(reservation.charges || []).filter(isActiveCharge).forEach((charge) => { sums[chargeWindow(reservation, charge, 'service')] += charge.amount })
  sums[routedWindow(reservation, 'Other')] += reservation.otherCharges
  sums[routedWindow(reservation, 'Room')] -= reservation.discount?.amount || 0
  const subtotalB = round(Math.max(0, sums.B))
  const subtotalA = round(folioSubtotal(reservation) - subtotalB)
  const totalVat = folioVat(reservation)
  const vatB = reservation.taxExempt ? 0 : Math.min(totalVat, round(subtotalB * VAT_RATE))
  const vatA = round(totalVat - vatB)
  const paidB = round((reservation.payments || []).filter((payment) => payment.window === 'B').reduce((sum, payment) => sum + payment.amount, 0))
  const paidA = round(folioPaid(reservation) - paidB)
  const make = (window: FolioWindow, subtotal: number, vat: number, paid: number): WindowSummary => ({
    window, payer: windowPayer(reservation, window), subtotal, vat, total: round(subtotal + vat), paid, balance: Math.max(0, round(subtotal + vat - paid)),
  })
  return { A: make('A', subtotalA, vatA, paidA), B: make('B', subtotalB, vatB, paidB) }
}

/** Which window a new payment should settle by default: the guest's first, then the company's. */
export function defaultPaymentWindow(reservation: Reservation): FolioWindow {
  if (!hasWindowB(reservation)) return 'A'
  const windows = windowSummaries(reservation)
  return windows.A.balance > 0.005 || windows.B.balance <= 0.005 ? 'A' : 'B'
}

// ---------------------------------------------------------------------------
// Cancellation and no-show policy
// ---------------------------------------------------------------------------

/** Cancellations inside this many hours of the arrival day are charged one night. */
export const CANCELLATION_DEADLINE_HOURS = 24

export function isGuaranteed(reservation: Reservation) {
  return ['Card pre-authorized', 'Deposit received', 'Company account'].includes(reservation.paymentGuarantee || '')
}

/** One night at the first night's rate, but only when the booking was guaranteed. */
export function policyFeeAmount(reservation: Reservation) {
  return isGuaranteed(reservation) ? rateForNight(reservation, reservation.checkIn) : 0
}

export function isLateCancellation(reservation: Reservation, at = new Date()) {
  const arrival = new Date(`${reservation.checkIn}T14:00:00`)
  return (arrival.getTime() - at.getTime()) / 3600000 < CANCELLATION_DEADLINE_HOURS
}

/** Days since the balance went to the city ledger, bucketed the way accounts receivable reports age debt. */
export function agingBucket(transferredAt: string, today = new Date()) {
  const days = Math.floor((today.getTime() - new Date(transferredAt).getTime()) / 86400000)
  if (days <= 30) return '0–30 days'
  if (days <= 60) return '31–60 days'
  if (days <= 90) return '61–90 days'
  return 'Over 90 days'
}
export const agingBuckets = ['0–30 days', '31–60 days', '61–90 days', 'Over 90 days'] as const
