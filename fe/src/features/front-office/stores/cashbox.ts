import { ref } from 'vue'

/**
 * Cashboxes (cashier banks): lockable boxes with a fixed float, kept in the main safe and issued to a cashier for a shift.
 * Like Restaurant and Housekeeping data, this lives in the app only: nothing is saved to the database and it resets
 * when the page reloads. Tills, payments and the till's blind count are still real server records.
 */

/** Philippine peso notes and coins, largest first. */
export const DENOMINATIONS = [1000, 500, 200, 100, 50, 20, 10, 5, 1] as const
export type Denomination = (typeof DENOMINATIONS)[number]
export type DenominationCounts = Record<Denomination, number>

export function emptyCounts(): DenominationCounts {
  return Object.fromEntries(DENOMINATIONS.map((value) => [value, 0])) as DenominationCounts
}
export function countTotal(counts: DenominationCounts) {
  return DENOMINATIONS.reduce((sum, value) => sum + value * (Number(counts[value]) || 0), 0)
}

export type CashboxStatus = 'In safe' | 'Issued'
export type Cashbox = {
  id: string
  name: string
  /** The fixed amount the box must hold at every issue and return. */
  float: number
  status: CashboxStatus
  holder?: string
  issuedAt?: string
}

export type CashboxEventKind = 'Issued' | 'Handed over' | 'Returned'
export type CashboxEvent = {
  id: string
  boxId: string
  kind: CashboxEventKind
  at: string
  /** Who gave the box: the safe (general cashier) or the outgoing cashier. */
  from: string
  /** Who took the box: a cashier, or "Main safe" on return. */
  to: string
  /** Second person who saw the count and signs for it. */
  witness: string
  counted: number
  counts: DenominationCounts
  /** Counted minus the box's float. */
  variance: number
  note?: string
}

export type CashDrop = {
  id: string
  /** Number on the sealed drop envelope. */
  envelope: string
  boxId: string
  cashier: string
  amount: number
  counts: DenominationCounts
  witness: string
  at: string
  note?: string
}

function minutesAgo(minutes: number) {
  return new Date(Date.now() - minutes * 60000).toISOString()
}
function countsOf(entries: Partial<DenominationCounts>): DenominationCounts {
  return { ...emptyCounts(), ...entries }
}

export const cashboxes = ref<Cashbox[]>([
  { id: 'CB-01', name: 'Cashbox 1', float: 5000, status: 'In safe' },
  { id: 'CB-02', name: 'Cashbox 2', float: 5000, status: 'In safe' },
  { id: 'CB-03', name: 'Cashbox 3', float: 3000, status: 'Issued', holder: 'Grace Owusu', issuedAt: minutesAgo(180) },
])

export const cashboxEvents = ref<CashboxEvent[]>([
  { id: 'CBE-0001', boxId: 'CB-03', kind: 'Issued', at: minutesAgo(180), from: 'Main safe', to: 'Grace Owusu', witness: 'Duty manager', counted: 3000, counts: countsOf({ 500: 2, 100: 15, 50: 6, 20: 5, 10: 10 }), variance: 0 },
])

export const cashDrops = ref<CashDrop[]>([
  { id: 'DRP-0001', envelope: 'ENV-2041', boxId: 'CB-03', cashier: 'Grace Owusu', amount: 8000, counts: countsOf({ 1000: 6, 500: 4 }), witness: 'Duty manager', at: minutesAgo(60), note: 'Midday drop' },
])

let eventCounter = 1
let dropCounter = 1

function logEvent(box: Cashbox, entry: Omit<CashboxEvent, 'id' | 'boxId' | 'at' | 'counted' | 'variance'>) {
  eventCounter += 1
  const counted = countTotal(entry.counts)
  const event: CashboxEvent = {
    ...entry,
    id: `CBE-${String(eventCounter).padStart(4, '0')}`,
    boxId: box.id,
    at: new Date().toISOString(),
    counted,
    variance: Math.round((counted - box.float) * 100) / 100,
  }
  cashboxEvents.value.unshift(event)
  return event
}

/** The box a cashier is holding now, if any. A cashier holds at most one. */
export function cashboxHeldBy(name: string) {
  return cashboxes.value.find((box) => box.status === 'Issued' && box.holder === name)
}

export function issueCashbox(box: Cashbox, to: string, witness: string, counts: DenominationCounts, note?: string) {
  const event = logEvent(box, { kind: 'Issued', from: 'Main safe', to, witness, counts, note })
  box.status = 'Issued'
  box.holder = to
  box.issuedAt = event.at
  return event
}

export function handOverCashbox(box: Cashbox, to: string, witness: string, counts: DenominationCounts, note?: string) {
  const event = logEvent(box, { kind: 'Handed over', from: box.holder || 'Unknown', to, witness, counts, note })
  box.holder = to
  box.issuedAt = event.at
  return event
}

export function returnCashbox(box: Cashbox, witness: string, counts: DenominationCounts, note?: string) {
  const event = logEvent(box, { kind: 'Returned', from: box.holder || 'Unknown', to: 'Main safe', witness, counts, note })
  box.status = 'In safe'
  box.holder = undefined
  box.issuedAt = undefined
  return event
}

export function recordCashDrop(box: Cashbox, envelope: string, witness: string, counts: DenominationCounts, note?: string) {
  dropCounter += 1
  const drop: CashDrop = {
    id: `DRP-${String(dropCounter).padStart(4, '0')}`,
    envelope,
    boxId: box.id,
    cashier: box.holder || 'Unknown',
    amount: countTotal(counts),
    counts,
    witness,
    at: new Date().toISOString(),
    note,
  }
  cashDrops.value.unshift(drop)
  return drop
}
