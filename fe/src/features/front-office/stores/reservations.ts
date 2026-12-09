import type { ApiReservationChange, GuestType, TransportMode } from '@/api/types'
import { ref } from 'vue'
import { addHotelDays, hotelDateKey } from '@/utils/time'
import type { MealPlanCode } from '@/api/types'

export type ReservationStatus = 'Pending' | 'Waitlisted' | 'Refused' | 'Confirmed' | 'In house' | 'Checked out' | 'Clash' | 'Cancelled' | 'No show'
export type FolioCharge = {
  id?: string
  /** Database id of the folio line, used for void and move calls. */
  apiId?: number
  type?: 'room' | 'charge' | 'fee' | 'discount'
  description: string
  date: string
  amount: number
  category?: string
  outlet?: string
  postedBy?: string
  reference?: string
  status?: 'Posted' | 'Voided' | 'Moved' | 'Split'
  voidReason?: string
  voidedAt?: string
  movedToReservationId?: string
  movedFromReservationId?: string
  originalAmount?: number
  /** Explicit billing window. When absent, the reservation's routing rules decide. */
  window?: 'A' | 'B'
}
export type FolioPayment = {
  method: string
  amount: number
  receivedAt: string
  corporateBatchId?: string
  /** Billing window this payment settles. Absent = window A (guest). */
  window?: 'A' | 'B'
  /** Till session that took the money, when it was taken at a front desk till. */
  tillId?: string
  cashier?: string
  receiptNumber?: string
}
/** One billing window's totals exactly as the server calculated them. */
export type ServerFolio = { id: number; payer: string; subtotal: number; tax: number; total: number; paid: number; balance: number; credit: number }
export type CashBasisDepositEntry = { amount: number; method: string; receivedAt: string; reference?: string; tillId?: string; cashier?: string }
export type RoutingRules = Partial<Record<'Room' | 'Food & beverage' | 'Laundry' | 'Parking' | 'Other', 'A' | 'B'>>
export type ReservationPaymentStatus = 'Unpaid' | 'Partially paid' | 'Paid'
/** One line of the card's Changes / amendments section. */
/** A message left at the desk for an in-house guest. */
export type GuestMessage = { id: number; from: string; contact?: string; message: string; takenBy?: string; takenAt: string; deliveredAt?: string }
export type ReservationAmendment = { type: ApiReservationChange['type']; detail: string; notedBy?: string; notedAt: string }

export type Reservation = {
  /** Confirmation number, shown to staff (e.g. RES-0915). */
  id: string
  /** Database id, used in API calls. */
  apiId?: number
  roomId?: number
  roomTypeId?: number
  /** Server-side folio windows; present once the guest has checked in. */
  serverFolios?: Partial<Record<'A' | 'B', ServerFolio>>
  groupId?: string
  billingPerson: string
  billingType: 'Guest' | 'Company' | 'Third party'
  status: ReservationStatus
  purpose: 'Leisure' | 'Business' | 'Group'
  room: string
  roomType?: string
  checkIn: string
  arrivalTime: string
  checkOut: string
  guest: string
  /** Client key of the lead guest record (GU-<id>), when the booking is linked to one. */
  guestId?: string
  guestTitle?: string
  firstName?: string
  guestMiddleName?: string
  lastName?: string
  guestEmail?: string
  guestPhone?: string
  guestLandline?: string
  nationality?: string
  companyName?: string
  companyId?: number
  companyAddress?: string
  homeAddress?: string
  isForeignGuest?: boolean
  countryOfOrigin?: string
  passportNumber?: string
  passportIssuedAt?: string
  nextDestination?: string
  billSettlementMethod?: string
  notedBy?: string
  screeningSupervisor?: string
  remarks?: string
  rate: number
  otherCharges: number
  amountPaid?: number
  payments?: FolioPayment[]
  checkedInAt?: string
  identityType?: 'Passport' | 'National ID' | 'Driver’s license' | 'Other'
  identityVerified?: boolean
  guestIdNumber?: string
  guestIdIssuedAt?: string
  isVip?: boolean
  vipHousekeepingNotes?: string
  vipComplimentaryItems?: string[]
  vipOrderNotes?: string
  cashBasis?: boolean
  cashBasisDepositBalance?: number
  cashBasisDepositReceipts?: CashBasisDepositEntry[]
  cashBasisDepositRefunds?: CashBasisDepositEntry[]
  cashBasisDepositAlert?: string
  signingPrivilege?: boolean
  signingAuthorizationBy?: string
  signingAuthorizationReference?: string
  paymentGuarantee?: 'Deposit received' | 'Card pre-authorized' | 'Company account' | 'Not required'
  paymentGuaranteeReference?: string
  keyIssued?: boolean
  charges?: FolioCharge[]
  roomCharges?: FolioCharge[]
  discount?: { amount: number; reason: string }
  wakeUpCalls?: { id?: number; date: string; time: string; note: string; status: 'Scheduled' | 'Completed' | 'Cancelled' }[]
  /** Agreed late check-out time on the departure day, HH:MM. */
  lateCheckoutTime?: string
  guestMessages?: GuestMessage[]
  balanceOnAccount?: boolean
  checkedOutAt?: string
  finalBill?: { subtotal: number; vatRate: number; vat: number; total: number }
  additionalGuests?: string[]
  guestCount?: number
  adults?: number
  children?: number
  infants?: number
  numberOfRooms?: number
  roomNumbers?: string[]
  assignmentMethod?: 'Automatic' | 'Manual'
  recommendedAssignment?: string
  preferredFloor?: string
  preferredBuilding?: string
  nearbyRooms?: boolean
  roomCapacity?: number
  housekeepingStatus?: string
  expectedArrivalTime?: string
  actualCheckOutAt?: string
  ratePlan?: string
  occupancyRate?: number
  discountType?: 'Fixed' | 'Percentage'
  discountValue?: number
  taxAmount?: number
  totalAmount?: number
  paymentOption?: string
  paymentStatus?: ReservationPaymentStatus
  depositRequired?: number
  depositPaid?: number
  depositPaymentMethod?: string
  transactionReference?: string
  bookingDate?: string
  confirmationNumber?: string
  /** Rate plan sold, its board basis (RO, BB, HB, FB, AI) and the meals the room price includes. */
  ratePlanName?: string
  paymentTerms?: string
  estimatedTotal?: number
  mealPlan?: MealPlanCode
  mealPlanLabel?: string
  includedMeals?: string[]
  bookingSource?: string
  internalNotes?: string
  /** Guest requests (cot, late arrival, twin beds), shown to the Desk and printed on guest documents. */
  specialRequests?: string
  groupBookingReference?: string
  commissionAmount?: number
  extras?: { name: string; quantity: number; amount: number; pricing: string }[]
  extrasTotal?: number
  purposeDetails?: string
  source?: string
  taxExempt?: boolean
  taxExemptionRef?: string
  roomTransferHistory?: { fromRoom: string; toRoom: string; date: string; reason: string }[]
  /** Which billing window each charge category goes to (A = guest, B = company / third party). */
  routing?: RoutingRules
  /** Price for individual nights; nights not listed use `rate`. */
  nightlyRates?: { date: string; amount: number }[]
  /** Balance transferred to the company's city ledger (accounts receivable) at checkout. */
  cityLedgerTransfer?: { amount: number; transferredAt: string; dueDate: string; statementSentAt?: string }
  /** Fee posted under the cancellation / no-show policy. */
  policyFee?: { kind: 'No-show' | 'Late cancellation'; amount: number; postedAt: string }
  cancelledAt?: string
  /** Why the booking was cancelled, as the desk recorded it. */
  cancellationReason?: string
  /** Fields of the individual reservation card (Fig. 2.1). */
  guestAddress?: string
  guestType?: GuestType
  bookerName?: string
  bookerPhone?: string
  flightNumber?: string
  flightOrigin?: string
  transportMode?: TransportMode
  /** The room type the guest asked for, when they were upgraded. */
  upgradeFrom?: string
  upgradeCharged?: boolean
  /** Shared group name for bookings made together (e.g. ACME-DEC). */
  groupReference?: string
  transportDetails?: string
  guaranteedBy?: 'Company' | 'Individual'
  guaranteeAccountNumber?: string
  /** The discount agreed when booking (already included in the rate), as opposed to a folio discount. */
  bookingDiscount?: { type?: 'Fixed' | 'Percentage'; value?: number; amount: number; reason?: string }
  enteredBy?: string
  approvedBy?: string
  /** When the booking was accepted (confirmed); printed as the acceptance date on the card. */
  approvedAt?: string
  amendments?: ReservationAmendment[]
  /** Pre-arrival preparation done the day before. */
  preArrival?: { roomBlocked?: boolean; registrationPrepared?: boolean; notes?: string }
}

// Room numbers by housekeeping condition, refreshed from the API (rooms with status Dirty, Cleaning, Inspection).
export const housekeepingRooms = ref<string[]>([])
export const housekeepingCleaningRooms = ref<string[]>([])
export const housekeepingReadyRooms = ref<string[]>([])

export function dateKey(date: Date) {
  return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`
}

export function dayOffset(offset: number) {
  return addHotelDays(hotelDateKey(), offset)
}

/** Every reservation, loaded from the API by loadFrontOffice(). Never edit these objects directly: call the API, then reload. */
export const reservations = ref<Reservation[]>([])

export type VipPreparation = {
  id: string
  reservationId: string
  guest: string
  company?: string
  room: string
  arrivalDate: string
  arrivalTime: string
  housekeepingNotes: string
  complimentaryItems: string[]
  orderNotes?: string
  housekeepingStatus: 'Pending' | 'Ready'
  orderStatus: 'Requested' | 'Prepared'
}

export const vipPreparations = ref<VipPreparation[]>([])

export function isCashBasisReservation(reservation: Reservation) {
  return reservation.cashBasis ?? reservation.billingType === 'Guest'
}

export function hasSponsorSigningAuthorization(reservation: Reservation) {
  const cardGuaranteed = reservation.paymentGuarantee === 'Card pre-authorized'
    && Boolean(reservation.paymentGuaranteeReference?.trim())
    && !isCashBasisReservation(reservation)
  const sponsorAuthorized = reservation.signingPrivilege
    && Boolean(reservation.signingAuthorizationBy?.trim())
    && Boolean(reservation.signingAuthorizationReference?.trim())
    && !isCashBasisReservation(reservation)
  const companyAuthorized = reservation.billingType === 'Company'
    && reservation.paymentGuarantee === 'Company account'
    && reservation.balanceOnAccount === true
  return Boolean(cardGuaranteed || sponsorAuthorized || companyAuthorized)
}

/** Quick check before posting a charge. The server makes the final decision and explains any refusal. */
export function canSignOutletCharge(reservation: Reservation, amount: number) {
  return hasSponsorSigningAuthorization(reservation)
    || (isCashBasisReservation(reservation) && (reservation.cashBasisDepositBalance || 0) + 0.001 >= amount)
}

/** VAT rate shown in the screens. It is replaced by the property's rate from the API on load; the server's totals are authoritative. */
export let VAT_RATE = 0.12
export function setVatRate(rate: number) {
  VAT_RATE = rate
}

export function outletChargeTotal(reservation: Reservation, amount: number) {
  const taxRate = reservation.taxExempt ? 0 : VAT_RATE
  return Math.round(amount * (1 + taxRate) * 100) / 100
}

export function syncVipPreparation(reservation: Reservation) {
  const existingIndex = vipPreparations.value.findIndex((item) => item.reservationId === reservation.id)
  if (!reservation.isVip) {
    if (existingIndex >= 0) vipPreparations.value.splice(existingIndex, 1)
    return
  }
  if (!reservation.vipComplimentaryItems?.length) reservation.vipComplimentaryItems = ['VIP welcome amenity']
  const existing = existingIndex >= 0 ? vipPreparations.value[existingIndex] : undefined
  const request: VipPreparation = {
    id: existing?.id || `VIP-${reservation.id.replace('RES-', '')}`,
    reservationId: reservation.id,
    guest: reservation.guest,
    company: reservation.companyName || (reservation.billingType === 'Company' ? reservation.billingPerson : undefined),
    room: reservation.room,
    arrivalDate: reservation.checkIn,
    arrivalTime: reservation.arrivalTime,
    housekeepingNotes: reservation.vipHousekeepingNotes?.trim() || 'Prepare room with the hotel VIP amenity setup.',
    complimentaryItems: [...reservation.vipComplimentaryItems],
    orderNotes: reservation.vipOrderNotes?.trim() || undefined,
    housekeepingStatus: existing?.housekeepingStatus || 'Pending',
    orderStatus: existing?.orderStatus || 'Requested',
  }
  if (existingIndex >= 0) vipPreparations.value[existingIndex] = request
  else vipPreparations.value.unshift(request)
}
