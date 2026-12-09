import { ref } from 'vue'
import axios from 'axios'
import { api } from '@/api/frontOffice'
import { housekeepingDeskApi } from '@/api/housekeepingDesk'
import { can } from '@/features/auth/session'
import { apiErrorMessage } from '@/api/http'
import type { ApiAuditRun, ApiCompany, ApiFolio, ApiGuest, ApiPettyExpense, ApiProperty, ApiReservation, ApiRoom, ApiRoomType, ApiTill } from '@/api/types'
import {
  housekeepingCleaningRooms, housekeepingReadyRooms, housekeepingRooms as dirtyRoomNumbers, reservations, setVatRate,
  type FolioCharge, type FolioPayment, type Reservation, type ReservationPaymentStatus, type ServerFolio,
} from '@/features/front-office/stores/reservations'
import { pettyExpenses, tillSessions, type PettyExpense, type TillSession } from '@/features/front-office/stores/cashier'
import { businessDate, nightAuditRuns, type NightAuditRun } from '@/features/front-office/stores/nightAudit'
import { clientProfiles, type ClientProfile } from '@/features/front-office/stores/clients'
import { housekeepingRooms, mapMaintenanceRequest, maintenanceRequests, type HousekeepingRoom, type RoomStatusCode } from '@/features/housekeeping/stores/housekeeping'

/** Everything the front office screens read comes from the database through this loader. */
export const property = ref<ApiProperty | null>(null)
export const roomTypes = ref<ApiRoomType[]>([])
export const companies = ref<ApiCompany[]>([])
export const guests = ref<ApiGuest[]>([])
export const loadState = ref<'idle' | 'loading' | 'ready' | 'error'>('idle')
export const loadError = ref('')

const money = (value: string | number | null | undefined) => Math.round(Number(value || 0) * 100) / 100

// ---------------------------------------------------------------------------
// Adapters: API shapes -> the shapes the screens were built around
// ---------------------------------------------------------------------------

function mapFolios(folios: ApiFolio[]) {
  const roomCharges: FolioCharge[] = []
  const charges: FolioCharge[] = []
  const payments: FolioPayment[] = []
  const serverFolios: Partial<Record<'A' | 'B', ServerFolio>> = {}
  let discount: Reservation['discount']

  for (const folio of folios) {
    serverFolios[folio.window] = {
      id: folio.id,
      payer: folio.payer || '',
      subtotal: money(folio.summary.subtotal),
      tax: money(folio.summary.tax),
      total: money(folio.summary.total),
      paid: money(folio.summary.paid),
      balance: money(folio.summary.balance),
      credit: money(folio.summary.credit),
    }
    for (const entry of folio.entries || []) {
      const line: FolioCharge = {
        id: String(entry.id),
        apiId: entry.id,
        type: entry.type,
        description: entry.description,
        date: entry.entry_date,
        amount: money(entry.amount),
        category: entry.category || undefined,
        reference: entry.reference || undefined,
        status: entry.status,
        voidReason: entry.void_reason || undefined,
        originalAmount: entry.original_amount ? money(entry.original_amount) : undefined,
        window: folio.window,
      }
      if (entry.type === 'room') roomCharges.push(line)
      else if (entry.type === 'discount') {
        // The screens show a discount as a positive amount taken off the bill.
        if (entry.status === 'Posted') discount = { amount: Math.abs(line.amount), reason: entry.description.replace(/^Discount · /, '') }
      } else charges.push(line)
    }
    for (const payment of folio.payments || []) {
      if (payment.status !== 'Posted') continue
      payments.push({
        method: payment.method,
        amount: money(payment.amount),
        receivedAt: payment.received_at,
        corporateBatchId: payment.corporate_batch_reference || undefined,
        window: folio.window,
        tillId: payment.till_session_id ? String(payment.till_session_id) : undefined,
        cashier: payment.received_by || undefined,
        receiptNumber: payment.receipt_number || undefined,
      })
    }
  }
  return { roomCharges, charges, payments, serverFolios, discount }
}

/** Paid / partly paid / unpaid comes from what the folios still owe, so every page agrees with the folio. */
function folioPaymentStatus(folios: Partial<Record<'A' | 'B', ServerFolio>>): ReservationPaymentStatus {
  const windows = [folios.A, folios.B].filter((folio): folio is ServerFolio => Boolean(folio))
  const paid = windows.reduce((sum, folio) => sum + folio.paid, 0)
  const balance = windows.reduce((sum, folio) => sum + folio.balance, 0)
  const total = windows.reduce((sum, folio) => sum + folio.total, 0)
  if (balance > 0.005) return paid > 0.005 ? 'Partially paid' : 'Unpaid'
  return total > 0.005 || paid > 0.005 ? 'Paid' : 'Unpaid'
}

export function mapReservation(item: ApiReservation): Reservation {
  const guestName = item.guest?.full_name || item.billing_name || 'Guest'
  const rate = money(item.nightly_rate)
  const folios = item.folios?.length ? mapFolios(item.folios) : null
  const guarantee = item.payment_guarantee || undefined
  const checkInRecord = item.check_in_record || null

  return {
    id: item.confirmation_number,
    apiId: item.id,
    roomId: item.room?.room_id ?? undefined,
    roomTypeId: item.room?.room_type_id,
    billingPerson: item.billing_name || item.company?.name || guestName,
    billingType: item.billing_type,
    status: item.status,
    purpose: (item.purpose as Reservation['purpose']) || 'Leisure',
    room: item.room?.number || 'Unassigned',
    roomType: item.room?.room_type || undefined,
    recommendedAssignment: item.assignment?.recommended?.value,
    checkIn: item.check_in,
    checkOut: item.check_out,
    arrivalTime: (item.arrival_time || '14:00').slice(0, 5),
    guest: guestName,
    guestId: item.guest?.id ? `GU-${item.guest.id}` : undefined,
    guestTitle: item.guest?.title || undefined,
    firstName: item.guest?.first_name,
    guestMiddleName: item.guest?.middle_name || undefined,
    lastName: item.guest?.last_name,
    guestEmail: item.guest?.email || undefined,
    guestPhone: item.guest?.phone || undefined,
    nationality: item.guest?.nationality || undefined,
    companyName: item.company?.name,
    companyId: item.company?.id,
    companyAddress: item.company?.billing_address || undefined,
    rate,
    nightlyRates: (item.room?.nightly_rates || []).map((night) => ({ date: night.date, amount: money(night.amount) })).filter((night) => night.amount !== rate),
    otherCharges: 0,
    adults: item.adults ?? undefined,
    children: item.children ?? undefined,
    guestCount: (item.adults || 0) + (item.children || 0),
    routing: item.has_company_window ? item.routing : undefined,
    roomTransferHistory: (item.room_transfers || []).map((transfer) => ({ fromRoom: transfer.from_room || '', toRoom: transfer.to_room || '', date: transfer.date || '', reason: transfer.reason || '' })),
    paymentGuarantee: guarantee,
    paymentGuaranteeReference: item.guarantee_reference || undefined,
    balanceOnAccount: item.balance_on_account_approved,
    cashBasis: !(guarantee === 'Card pre-authorized' || guarantee === 'Company account'),
    taxExempt: item.is_tax_exempt,
    taxExemptionRef: item.tax_exemption_reference || undefined,
    internalNotes: item.internal_notes || undefined,
    specialRequests: item.special_requests || undefined,
    preArrival: { roomBlocked: item.pre_arrival?.room_blocked ?? false, registrationPrepared: item.pre_arrival?.registration_prepared ?? false },
    bookingSource: item.booking_source || undefined,
    bookingDate: item.booking_date || undefined,
    confirmationNumber: item.confirmation_number,
    ratePlanName: item.rate_plan_name || undefined,
    paymentTerms: item.payment_terms || 'Pay at Hotel',
    estimatedTotal: Number(item.estimated_total) || 0,
    mealPlan: item.meal_plan || 'RO',
    mealPlanLabel: item.meal_plan_label || 'Room only',
    includedMeals: item.included_meals || [],
    checkedInAt: checkInRecord?.checked_in_at,
    identityType: (checkInRecord?.identity_type as Reservation['identityType']) || undefined,
    identityVerified: checkInRecord?.identity_verified,
    guestIdNumber: checkInRecord?.identity_reference || undefined,
    keyIssued: checkInRecord?.key_issued,
    checkedOutAt: item.checked_out_at || undefined,
    cancelledAt: item.cancelled_at || undefined,
    cancellationReason: item.cancellation_reason || undefined,
    guestAddress: item.guest?.address || undefined,
    guestType: item.guest_type || undefined,
    bookerName: item.booker?.name || undefined,
    bookerPhone: item.booker?.phone || undefined,
    flightNumber: item.flight?.number || undefined,
    flightOrigin: item.flight?.origin || undefined,
    transportMode: item.transport?.mode || undefined,
    upgradeFrom: item.upgrade?.from || undefined,
    upgradeCharged: item.upgrade?.charged,
    groupReference: item.group_reference || undefined,
    depositRequired: Number(item.deposit_required) || 0,
    transportDetails: item.transport?.details || undefined,
    guaranteedBy: item.guaranteed_by || undefined,
    guaranteeAccountNumber: item.guarantee_account_number || undefined,
    bookingDiscount: item.discount ? { type: item.discount.type || undefined, value: item.discount.value === null ? undefined : Number(item.discount.value), amount: Number(item.discount.amount) || 0, reason: item.discount.reason || undefined } : undefined,
    enteredBy: item.entered_by || undefined,
    approvedBy: item.approved_by || undefined,
    approvedAt: item.approved_at || undefined,
    amendments: item.changes?.map((change) => ({ type: change.type, detail: change.detail, notedBy: change.noted_by || undefined, notedAt: change.noted_at })),
    lateCheckoutTime: item.late_checkout_time || undefined,
    guestMessages: (item.guest_messages || []).map((message) => ({ id: message.id, from: message.from_name, contact: message.from_contact || undefined, message: message.message, takenBy: message.taken_by || undefined, takenAt: message.taken_at, deliveredAt: message.delivered_at || undefined })),
    wakeUpCalls: (item.wake_up_calls || []).map((call) => ({ id: call.id, date: call.date, time: call.time, note: call.note || '', status: call.status })),
    ...(folios ? {
      serverFolios: folios.serverFolios,
      roomCharges: folios.roomCharges,
      charges: folios.charges,
      payments: folios.payments,
      amountPaid: Math.round(folios.payments.reduce((sum, payment) => sum + payment.amount, 0) * 100) / 100,
      discount: folios.discount,
      cashBasisDepositBalance: folios.serverFolios.A?.credit || 0,
      paymentStatus: folioPaymentStatus(folios.serverFolios),
    } : { amountPaid: 0, payments: [], charges: [], paymentStatus: 'Unpaid' as const }),
  }
}

function mapRoom(room: ApiRoom): HousekeepingRoom {
  return {
    id: room.id,
    number: room.number,
    view: room.view ?? null,
    notes: room.notes ?? null,
    floor: room.floor,
    building: room.building,
    type: room.room_type?.name || '—',
    occupancy: room.housekeeping_occupancy,
    taskState: room.housekeeping_status,
    outOfService: room.is_out_of_service,
    updatedAt: '',
    alert: room.housekeeping_status === 'Dirty',
    statusCode: room.status_code?.code as RoomStatusCode | undefined,
    serviceRequest: room.service_request?.code,
    blocks: (room.blocks || []).map((block) => ({ id: block.id, kind: block.kind as NonNullable<HousekeepingRoom['blocks']>[number]['kind'], startsOn: block.starts_on, endsOn: block.ends_on, reason: block.reason })),
  }
}

function mapTill(till: ApiTill): TillSession {
  return {
    id: String(till.id),
    apiId: till.id,
    businessDate: till.business_date,
    name: till.name,
    shift: till.shift || undefined,
    openingAmount: money(till.opening_amount),
    openingNotes: undefined,
    openedBy: till.opened_by || '',
    openedAt: till.opened_at,
    status: till.status,
    closingAmount: till.closing_amount === null ? undefined : money(till.closing_amount),
    expectedAmount: till.expected_amount ? money(till.expected_amount) : undefined,
    variance: till.variance ? money(till.variance) : undefined,
    varianceNote: till.variance_note || undefined,
    closedAt: till.closed_at || undefined,
    closedBy: till.closed_by || undefined,
  }
}

function mapExpense(expense: ApiPettyExpense): PettyExpense {
  return {
    id: expense.reference || `PEX-${expense.id}`,
    apiId: expense.id,
    date: expense.expense_date,
    category: expense.category,
    description: expense.description,
    payee: expense.payee,
    method: expense.method as PettyExpense['method'],
    amount: money(expense.amount),
    reference: expense.reference || undefined,
    status: expense.status,
    cashier: expense.cashier || '',
    recordedAt: expense.recorded_at,
    voidReason: expense.void_reason || undefined,
    tillId: expense.till_session_id ? String(expense.till_session_id) : undefined,
  }
}

function mapRun(run: ApiAuditRun): NightAuditRun {
  return {
    id: String(run.id),
    apiId: run.id,
    businessDate: run.business_date,
    nextBusinessDate: run.next_business_date,
    roomCharges: money(run.room_charges),
    otherCharges: money(run.other_charges),
    tax: money(run.tax_amount),
    payments: money(run.payments),
    currency: run.currency || undefined,
    noShows: (run.no_shows || []).map((noShow) => noShow.confirmation_number),
    noShowDetails: (run.no_shows || []).map((noShow) => ({
      reservationId: noShow.reservation_id,
      confirmationNumber: noShow.confirmation_number,
      guestName: noShow.guest_name,
    })),
    policyFees: money(run.policy_fees),
    checklist: run.checklist || undefined,
    completedAt: run.completed_at,
    completedBy: run.completed_by || '',
  }
}

function mapClients(guestList: ApiGuest[], companyList: ApiCompany[]): ClientProfile[] {
  return [
    ...companyList.map((company) => ({
      id: `CO-${company.id}`, kind: 'Company' as const, name: company.name, email: company.email || '', phone: company.phone || '',
      nationality: '', companyRegistration: company.registration_number || undefined, notes: company.billing_address || '', createdAt: '',
    })),
    ...guestList.map((guest) => ({
      id: `GU-${guest.id}`, kind: 'Guest' as const, name: guest.full_name, email: guest.email || '', phone: guest.phone || '',
      nationality: guest.nationality || '', notes: '', createdAt: '',
    })),
  ]
}

/** A request some roles are not allowed to make (e.g. front desk reading night audit runs) just leaves that list empty. */
async function optional<T>(request: Promise<T>, fallback: T): Promise<T> {
  try {
    return await request
  } catch (error) {
    if (axios.isAxiosError(error) && error.response?.status === 403) return fallback
    throw error
  }
}

let inFlight: Promise<void> | null = null

/** Loads every front office list from the API. Safe to call after each change: concurrent calls share one load. */
export function loadFrontOffice(): Promise<void> {
  if (inFlight) return inFlight
  if (loadState.value !== 'ready') loadState.value = 'loading'
  inFlight = (async () => {
    try {
      // Each list is only requested when the user's role may see it; the rest stay empty.
      const when = <T,>(allowed: boolean, request: () => Promise<T>, fallback: T) => (allowed ? optional(request(), fallback) : Promise.resolve(fallback))
      const [propertyData, types, rooms, reservationList, tills, expenses, runs, guestList, companyList, maintenanceList] = await Promise.all([
        api.property(),
        when(can('view-rooms'), api.roomTypes, []),
        when(can('view-rooms'), api.rooms, []),
        when(can('view-reservations'), api.reservations, []),
        when(can('take-payments'), api.tills, []),
        when(can('take-payments'), api.pettyExpenses, []),
        when(can('run-night-audit'), api.auditRuns, []),
        when(can('view-guests'), api.guests, []),
        when(can('view-guests'), api.companies, []),
        when(can('report-maintenance'), housekeepingDeskApi.maintenance.list, []),
      ])
      property.value = propertyData
      setVatRate(Number(propertyData.vat_rate))
      businessDate.value = propertyData.business_date
      roomTypes.value = types
      housekeepingRooms.value = rooms.map(mapRoom)
      dirtyRoomNumbers.value = rooms.filter((room) => room.housekeeping_status === 'Dirty').map((room) => room.number)
      housekeepingCleaningRooms.value = rooms.filter((room) => room.housekeeping_status === 'Cleaning').map((room) => room.number)
      housekeepingReadyRooms.value = rooms.filter((room) => room.housekeeping_status === 'Inspection').map((room) => room.number)
      reservations.value = reservationList.map(mapReservation)
      tillSessions.value = tills.map(mapTill)
      pettyExpenses.value = expenses.map(mapExpense)
      nightAuditRuns.value = runs.map(mapRun)
      guests.value = guestList
      companies.value = companyList
      maintenanceRequests.value = maintenanceList.map(mapMaintenanceRequest)
      clientProfiles.value = mapClients(guestList, companyList)
      loadState.value = 'ready'
      loadError.value = ''
    } catch (error) {
      loadState.value = 'error'
      loadError.value = apiErrorMessage(error, 'Could not load hotel data.')
      throw error
    } finally {
      inFlight = null
    }
  })()
  return inFlight
}

/** Room and room type lookups the screens need for API calls. */
export function roomIdFor(number: string) {
  return housekeepingRooms.value.find((room) => room.number === number)?.id
}
export function roomTypeIdFor(name: string | undefined) {
  return roomTypes.value.find((type) => type.name === name)?.id
}
export function rateForRoomType(name: string | undefined) {
  const rate = roomTypes.value.find((type) => type.name === name)?.rate
  return rate ? Number(rate) : 0
}

/**
 * Runs one API change, then reloads everything so every screen shows what the database now holds.
 * Returns an error message for the screen to show, or '' on success.
 */
export async function saveAndReload(change: () => Promise<unknown>, fallback?: string): Promise<string> {
  try {
    await change()
  } catch (error) {
    return apiErrorMessage(error, fallback)
  }
  try {
    await loadFrontOffice()
  } catch {
    // The change succeeded; the banner shows the reload problem.
  }
  return ''
}
