import { ref } from 'vue'
import { hotelDateKey } from '@/utils/time'

export type PettyExpenseStatus = 'Recorded' | 'Voided'
export type PettyExpense = {
  id: string
  apiId?: number
  date: string
  category: string
  description: string
  payee: string
  method: 'Cash' | 'Mobile money' | 'Card' | 'Bank transfer'
  amount: number
  reference?: string
  notes?: string
  status: PettyExpenseStatus
  cashier: string
  recordedAt: string
  voidReason?: string
  voidedAt?: string
  /** Till the cash came out of. */
  tillId?: string
}

export type CashierShift = 'Morning' | 'Afternoon' | 'Night'
export type TillSession = {
  id: string
  apiId?: number
  businessDate: string
  name: string
  shift?: CashierShift
  openingAmount: number
  openingNotes?: string
  openedBy: string
  openedAt: string
  status: 'Open' | 'Closed'
  closingAmount?: number
  /** Cash the system expected at close, frozen when the till is closed. */
  expectedAmount?: number
  /** Counted minus expected: positive = over, negative = short. */
  variance?: number
  varianceNote?: string
  closedAt?: string
  closedBy?: string
}

/** The signed-in staff member. Every payment and expense is recorded against this person by the server. */
export const currentCashier = ref<string>('')

/** Loaded from the API by loadFrontOffice(). */
export const pettyExpenses = ref<PettyExpense[]>([])
export const tillSessions = ref<TillSession[]>([])

export function todayKey() {
  return hotelDateKey()
}

/** The till the given cashier has open right now, if any. A cashier works one till at a time. */
export function openTillFor(cashier: string) {
  return tillSessions.value.find((till) => till.status === 'Open' && till.openedBy === cashier)
}
