<script setup lang="ts">
import { GUEST_TYPES, TRANSPORT_MODES, type ApiAvailability, type ApiGuestProfile, type GuestType, type TransportMode } from '@/api/types'
import { previousRateSuggestion } from '@/features/front-office/previousRate'
import { roomAlternatives, type RoomAlternative } from '@/features/front-office/roomAlternatives'
import { groupArrivals, type ArrivalGroup } from '@/features/front-office/arrivalList'
import GuaranteeField from '@/features/front-office/components/GuaranteeField.vue'
import { peso } from '@/utils/money'
import { formatHotelDate, formatHotelTime } from '@/utils/time'
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { ArrowLeft, ArrowRight, Ban, BedDouble, CalendarSearch, Check, ChevronDown, CircleAlert, CircleDollarSign, Ellipsis, History, LoaderCircle, Plus, Search, ShieldAlert, SlidersHorizontal, UsersRound, X } from '@lucide/vue'
import { useRouter } from 'vue-router'
import { can, currentUser, isAdmin } from '@/features/auth/session'
import { depositMethods } from '@/features/auth/adminPortal'
import { dateKey, reservations, VAT_RATE, type Reservation, type ReservationStatus } from '@/features/front-office/stores/reservations'
import { api } from '@/api/frontOffice'
import GuestDocumentPrint from '@/features/front-office/documents/GuestDocumentPrint.vue'
import { buildConfirmationLetter, buildCreditNote, buildVoucher } from '@/features/front-office/documents/guestDocuments'
import { usePrintDocument } from '@/features/front-office/documents/usePrintDocument'
import { apiErrorMessage } from '@/api/http'
import { companies, loadFrontOffice, property, roomTypeIdFor, roomTypes as apiRoomTypes, saveAndReload } from '@/features/front-office/stores/frontOfficeData'
import { businessDate } from '@/features/front-office/stores/nightAudit'
import { guestScreeningList, type GuestScreeningRecord } from '@/features/front-office/stores/guestScreening'
import { housekeepingRooms, maintenanceRequests } from '@/features/housekeeping/stores/housekeeping'
import { mealPlanClass, mealsText } from '@/features/front-office/stores/mealPlans'

const today = businessDate.value
// Four steps instead of seven: related questions sit together, so a booking takes fewer clicks.
const steps = [
  { label: 'Guest', hint: 'Who is staying', icon: UsersRound },
  { label: 'Stay & room', hint: 'Dates and room type', icon: BedDouble },
  { label: 'Rate & extras', hint: 'Price and services', icon: CircleDollarSign },
  { label: 'Review & pay', hint: 'Check and confirm', icon: Check },
]
/** The checks each step runs, as the former seven-step form's sections: Guest; Stay, Room; Rate, Extras; Review, Payment. */
const STEP_SECTIONS = [[0], [1, 2], [4, 3], [5, 6]]
// Room types, their best available rate and capacity come from the database.
const roomCatalog = computed<Record<string, { rate: number; capacity: number }>>(() => Object.fromEntries(apiRoomTypes.value.map((type) => [type.name, { rate: Number(type.rate) || 0, capacity: type.max_occupancy || 2 }])))
const billSettlementMethods = ['Cash', 'Credit card', 'Traveler’s cheque', 'Company account', 'Voucher', 'Others']
type ServiceCharge = { id: number; name: string; code: string; basis: 'One time' | 'Per room / night' | 'Per person / night' | 'Included'; amount: number }
// Extras and charges come from the admin portal's service charges list, so the desk always sees what the hotel sells.
const serviceCharges = ref<ServiceCharge[]>([])
async function loadServiceCharges() {
  const charges = await api.serviceCharges()
  serviceCharges.value = charges.map((charge) => ({ ...charge, amount: Number(charge.amount) || 0 }))
}
loadServiceCharges().catch(() => {
  wizardError.value = 'Could not load extras and charges. Refresh the page to try again.'
})

/** How the booking reached the hotel: the card's "via fax, phone and so on". */
const BOOKING_SOURCES = ['Front desk', 'Phone', 'Fax', 'Email', 'Walk-in', 'Website', 'Travel Agency', 'Online Travel Agency', 'Corporate'] as const
type BookingSource = (typeof BOOKING_SOURCES)[number]
const PAYMENT_GUARANTEES = ['Not required', 'Deposit received', 'Card pre-authorized', 'Company account'] as const
type PaymentGuaranteeOption = (typeof PAYMENT_GUARANTEES)[number]
const wizardInput = 'block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[12px] text-sm text-[#22182a] placeholder:text-[#a097a8] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none'

function blankForm() {
  return {
    title: '', firstName: '', middleName: '', lastName: '', email: '', phone: '', landline: '', nationality: '', companyName: '', companyAddress: '', homeAddress: '',
    isForeignGuest: false, countryOfOrigin: '', passportNumber: '', passportIssuedAt: '', nextDestination: '', notedBy: currentUser.value?.name || '', screeningSupervisor: '',
    adults: 1, children: 0, infants: 0, specialRequests: '', screeningReviewed: false,
    additionalGuests: [] as string[],
    checkIn: '', checkOut: '', expectedArrivalTime: '15:00', roomType: '', numberOfRooms: 1,
    selectedRoomIds: [] as (number | null)[],
    preferredFloor: '',
    mealPlanCode: '', discountType: 'Fixed' as 'Fixed' | 'Percentage', discountValue: 0, discountReason: '',
    paymentMethod: '', billSettlementMethod: 'Cash',
    depositPaid: 0, transactionReference: '', bookingSource: 'Front desk' as BookingSource,
    rateOverride: null as number | null, waitlisted: false, upgradeFromType: '', upgradeCharged: false, groupBookingReference: '',
    guestType: '' as GuestType | '', bookerName: '', bookerPhone: '', transportMode: '' as TransportMode | '', transportDetails: '', flightNumber: '', flightOrigin: '',
    paymentGuarantee: 'Not required' as PaymentGuaranteeOption, guaranteedBy: '' as '' | 'Company' | 'Individual', guaranteeAccountNumber: '', guaranteeReference: '',
    internalNotes: '', commissionAmount: 0,
    selectedExtras: {} as Record<number, boolean>, extraQuantities: {} as Record<number, number>,
  }
}

const step = ref(0)
const form = ref(blankForm())
const showCompanyInformation = ref(false)
watch(() => form.value.billSettlementMethod, (method) => {
  if (method === 'Company account') showCompanyInformation.value = true
})
const showWizard = ref(false)
// Escape closes the top dialog: the screening list first, then the reservation form.
function onDialogKeydown(event: KeyboardEvent) {
  if (event.key !== 'Escape') return
  if (openMenu.value) openMenu.value = null
  else if (statusAction.value) statusAction.value = null
  else if (modifyTarget.value) modifyTarget.value = null
  else if (showAvailability.value) showAvailability.value = false
  else if (showScreeningManager.value) showScreeningManager.value = false
  else if (showWizard.value) showWizard.value = false
}
const wizardError = ref('')
const search = ref('')
const statusFilter = ref('All statuses')
const notice = ref('')
const { printDocument, printError, printGuestDocument } = usePrintDocument()
function printFor(reservation: Reservation, kind: 'confirmation' | 'voucher') {
  const info = property.value
  if (!info) { printError.value = 'Hotel settings are still loading. Try again in a moment.'; return }
  void printGuestDocument(() => (kind === 'confirmation' ? buildConfirmationLetter(reservation, info) : buildVoucher(reservation, info)))
}
const showScreeningManager = ref(false)
const screeningDraft = ref({ fullName: '', reason: 'Unpaid bill / skipped payment', reference: '' })
const screeningFormError = ref('')
const guestScreeningCheckKey = ref('')

const roomTypes = computed(() => [...new Set([...apiRoomTypes.value.map((type) => type.name), ...housekeepingRooms.value.map((room) => room.type)])].filter(Boolean).sort())
const roomCount = computed(() => Math.max(1, Math.floor(Number(form.value.numberOfRooms) || 1)))
const guestsTotal = computed(() => Math.max(0, Number(form.value.adults) || 0) + Math.max(0, Number(form.value.children) || 0) + Math.max(0, Number(form.value.infants) || 0))
const additionalGuestNames = computed(() => form.value.additionalGuests.map((name) => name.trim()).filter(Boolean))
const namedGuestsForScreening = computed(() => [`${form.value.firstName} ${form.value.lastName}`.trim(), ...additionalGuestNames.value].filter(Boolean))
function normalizeGuestName(name: string) {
  return name.normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/\s+/g, ' ').trim().toLocaleLowerCase()
}
const guestScreeningVersion = computed(() => guestScreeningList.value.map((record) => `${record.id}:${record.fullName}:${record.reason}:${record.reference || ''}:${record.active}`).sort().join('|'))
const currentGuestScreeningCheckKey = computed(() => `${namedGuestsForScreening.value.map(normalizeGuestName).sort().join('|')}::${guestScreeningVersion.value}`)
const guestScreeningMatches = computed(() => {
  const guestNames = new Set(namedGuestsForScreening.value.map(normalizeGuestName))
  return guestScreeningList.value.filter((record) => record.active && guestNames.has(normalizeGuestName(record.fullName)))
})
const guestScreeningChecked = computed(() => Boolean(guestScreeningCheckKey.value) && guestScreeningCheckKey.value === currentGuestScreeningCheckKey.value)
const roomCapacity = computed(() => (roomCatalog.value[form.value.roomType]?.capacity || 0) * roomCount.value)
const nights = computed(() => {
  if (!form.value.checkIn || !form.value.checkOut || form.value.checkOut <= form.value.checkIn) return 0
  return Math.round((new Date(`${form.value.checkOut}T12:00:00`).getTime() - new Date(`${form.value.checkIn}T12:00:00`).getTime()) / 86400000)
})
const unavailableRoomNumbers = computed(() => {
  const typeRooms = housekeepingRooms.value.filter((room) => room.type === form.value.roomType
    && !room.outOfService
    && !maintenanceRequests.value.some((request) => request.room === room.number && request.status !== 'Completed'))
  return typeRooms.filter((room) => reservations.value.some((reservation) => !['Cancelled', 'No show', 'Checked out'].includes(reservation.status)
    && (reservation.roomNumbers?.includes(room.number) || reservation.room === room.number)
    && form.value.checkIn < reservation.checkOut && form.value.checkOut > reservation.checkIn)).map((room) => room.number)
})
const availableRooms = computed(() => housekeepingRooms.value.filter((room) => room.type === form.value.roomType
  && !room.outOfService
  && !maintenanceRequests.value.some((request) => request.room === room.number && request.status !== 'Completed')
  && !unavailableRoomNumbers.value.includes(room.number)).sort((a, b) => {
    const preferredFloor = Number(form.value.preferredFloor)
    const floorPreference = preferredFloor ? Math.abs(a.floor - preferredFloor) - Math.abs(b.floor - preferredFloor) : a.floor - b.floor
    return floorPreference || a.number.localeCompare(b.number)
  }))
function roomOptionsForAssignment(index: number) {
  const selectedElsewhere = new Set(form.value.selectedRoomIds.filter((id, selectedIndex) => selectedIndex !== index && id !== null))
  return availableRooms.value.filter((room) => room.id && (!selectedElsewhere.has(room.id) || room.id === form.value.selectedRoomIds[index]))
}
const walkInRoomsSelected = computed(() => {
  const selected = form.value.selectedRoomIds.slice(0, roomCount.value)
  return selected.length === roomCount.value
    && selected.every((id) => id !== null && availableRooms.value.some((room) => room.id === id))
    && new Set(selected).size === roomCount.value
})
watch([roomCount, () => form.value.roomType, () => form.value.checkIn, () => form.value.checkOut], () => {
  const current = form.value.selectedRoomIds
  const availableIds = new Set(availableRooms.value.map((room) => room.id).filter((id): id is number => typeof id === 'number'))
  form.value.selectedRoomIds = Array.from({ length: roomCount.value }, (_, index) => {
    const id = current[index]
    return id !== null && id !== undefined && availableIds.has(id) ? id : null
  })
})
const typeCapacity = computed(() => housekeepingRooms.value.filter((room) => room.type === form.value.roomType
  && !room.outOfService
  && !maintenanceRequests.value.some((request) => request.room === room.number && request.status !== 'Completed')).length)
function reservationRoomType(reservation: Reservation) {
  return reservation.roomType || housekeepingRooms.value.find((room) => room.number === reservation.room)?.type || 'Standard'
}
const availableRoomCount = computed(() => {
  if (!nights.value) return 0
  let peakBookings = 0
  const cursor = new Date(`${form.value.checkIn}T12:00:00`)
  const departure = new Date(`${form.value.checkOut}T12:00:00`)
  while (cursor < departure) {
    const date = dateKey(cursor)
    const booked = reservations.value.filter((reservation) => !['Cancelled', 'No show', 'Checked out'].includes(reservation.status)
      && reservationRoomType(reservation) === form.value.roomType
      && reservation.checkIn <= date && reservation.checkOut > date).length
    peakBookings = Math.max(peakBookings, booked)
    cursor.setDate(cursor.getDate() + 1)
  }
  return Math.max(0, Math.min(availableRooms.value.length, typeCapacity.value - peakBookings))
})
// Rooms of each type still free for the chosen dates. Types with none cannot be picked.
const typeAvailability = computed<Record<string, number>>(() => {
  const result: Record<string, number> = {}
  const hasDates = Boolean(form.value.checkIn && form.value.checkOut && form.value.checkOut > form.value.checkIn)
  for (const type of roomTypes.value) {
    const usable = housekeepingRooms.value.filter((room) => room.type === type && !room.outOfService
      && !maintenanceRequests.value.some((request) => request.room === room.number && request.status !== 'Completed'))
    if (!hasDates) { result[type] = usable.length; continue }
    const free = usable.filter((room) => !reservations.value.some((reservation) => !['Cancelled', 'No show', 'Checked out'].includes(reservation.status)
      && (reservation.roomNumbers?.includes(room.number) || reservation.room === room.number)
      && form.value.checkIn < reservation.checkOut && form.value.checkOut > reservation.checkIn)).length
    let peak = 0
    const cursor = new Date(`${form.value.checkIn}T12:00:00`)
    const departure = new Date(`${form.value.checkOut}T12:00:00`)
    while (cursor < departure) {
      const date = dateKey(cursor)
      peak = Math.max(peak, reservations.value.filter((reservation) => !['Cancelled', 'No show', 'Checked out'].includes(reservation.status)
        && reservationRoomType(reservation) === type && reservation.checkIn <= date && reservation.checkOut > date).length)
      cursor.setDate(cursor.getDate() + 1)
    }
    result[type] = Math.max(0, Math.min(free, usable.length - peak))
  }
  return result
})
function roomTypeOptionLabel(type: string) {
  const count = typeAvailability.value[type] ?? 0
  return count > 0 ? `${type} · ${count} available` : `${type} · none available`
}
// When the chosen type is full, the desk sees the alternatives and a waitlist option; nothing switches silently.
const requestedShort = computed(() => Boolean(form.value.roomType) && (typeAvailability.value[form.value.roomType] ?? 0) < roomCount.value)
const roomRates = computed<Record<string, number>>(() => Object.fromEntries(apiRoomTypes.value.map((type) => {
  const plans = type.rate_plans ?? []
  const plan = plans.find((item) => item.code === form.value.mealPlanCode) ?? plans[0]
  return [type.name, Number(plan?.rate) || 0]
})))
const alternatives = computed(() => requestedShort.value ? roomAlternatives(form.value.roomType, roomCount.value, typeAvailability.value, roomRates.value) : [])
const pendingUpgrade = ref<RoomAlternative | null>(null)
function chooseAlternative(alt: RoomAlternative) {
  if (alt.isUpgrade) pendingUpgrade.value = alt
  else form.value.roomType = alt.type
}
/** Free keeps the requested type's rate; charged uses the new type's rate. */
async function applyUpgrade(alt: RoomAlternative, charged: boolean) {
  const requested = form.value.roomType
  const requestedRate = roomRates.value[requested] ?? 0
  pendingUpgrade.value = null
  form.value.roomType = alt.type
  // The room type watcher clears the upgrade fields; set them after it has run.
  await nextTick()
  form.value.upgradeFromType = requested
  form.value.upgradeCharged = charged
  form.value.rateOverride = charged ? null : requestedRate
}
function putOnWaitlist() {
  form.value.waitlisted = true
  step.value = steps.length - 1
}
// Rate types on sale for the chosen room type, including their meal plan, price, and payment terms.
const mealPlanOptions = computed(() => apiRoomTypes.value.find((type) => type.name === form.value.roomType)?.rate_plans || [])
const selectedMealPlan = computed(() => mealPlanOptions.value.find((plan) => plan.code === form.value.mealPlanCode))
watch(() => form.value.roomType, (roomType, previousRoomType) => {
  if (previousRoomType !== undefined && roomType !== previousRoomType) {
    form.value.mealPlanCode = ''
    form.value.rateOverride = null
    form.value.upgradeFromType = ''
    form.value.upgradeCharged = false
    form.value.waitlisted = false
  }
})
const paymentTerms = computed(() => selectedMealPlan.value?.payment_terms || 'Pay at Hotel')
const baseRate = computed(() => Number(selectedMealPlan.value?.rate) || 0)
const occupancyRate = computed(() => Math.round(baseRate.value * (1 + Math.max(0, Number(form.value.adults) - 2) * 0.1) * 100) / 100)
const ratePerNight = computed(() => form.value.rateOverride ?? occupancyRate.value)
// Quantity is the number of units ticked (beds, guests, or a one-time count). Per-night charges also multiply by the nights.
function chargeAmount(charge: ServiceCharge) {
  const quantity = Number(form.value.extraQuantities[charge.id]) || 0
  if (charge.basis === 'Included') return 0
  if (charge.basis === 'One time') return charge.amount * quantity
  return charge.amount * quantity * nights.value
}
const selectedExtras = computed(() => serviceCharges.value.filter((charge) => form.value.selectedExtras[charge.id] && Number(form.value.extraQuantities[charge.id]) > 0))
const extrasTotal = computed(() => selectedExtras.value.reduce((sum, charge) => sum + chargeAmount(charge), 0))
const roomSubtotal = computed(() => paymentTerms.value === 'No Payment Required' ? 0 : ratePerNight.value * nights.value * roomCount.value)
const preDiscountSubtotal = computed(() => roomSubtotal.value + extrasTotal.value)
const discountAmount = computed(() => {
  const requested = form.value.discountType === 'Percentage'
    ? preDiscountSubtotal.value * Math.max(0, Number(form.value.discountValue) || 0) / 100
    : Math.max(0, Number(form.value.discountValue) || 0)
  return Math.min(preDiscountSubtotal.value, Math.round(requested * 100) / 100)
})
const taxAmount = computed(() => Math.round((preDiscountSubtotal.value - discountAmount.value) * VAT_RATE * 100) / 100)
const totalAmount = computed(() => Math.round((preDiscountSubtotal.value - discountAmount.value + taxAmount.value) * 100) / 100)
const hasPricedSelection = computed(() => Boolean(form.value.checkIn && form.value.checkOut && form.value.checkOut > form.value.checkIn && form.value.roomType && selectedMealPlan.value))
const requiredDeposit = computed(() => {
  if (paymentTerms.value === 'Full Prepayment') return totalAmount.value
  if (paymentTerms.value === '50% Deposit') return Math.round(totalAmount.value * 0.5 * 100) / 100
  if (paymentTerms.value === '25% Deposit') return Math.round(totalAmount.value * 0.25 * 100) / 100
  if (paymentTerms.value === 'First Night Deposit') {
    const firstNight = ratePerNight.value * roomCount.value
    const roomShare = roomSubtotal.value > 0 ? firstNight / roomSubtotal.value : 0
    return Math.round(Math.min(totalAmount.value, ((firstNight - discountAmount.value * roomShare) * (1 + VAT_RATE)) + extrasTotal.value * roomShare) * 100) / 100
  }
  return 0
})
// Pay now records a payment at booking; Pay at hotel leaves the room balance for check-in. A deposit-requiring rate forces Pay now.
const payNow = ref(false)
const paymentNow = computed(() => payNow.value || requiredDeposit.value > 0)
const paidAmount = computed(() => paymentNow.value && !form.value.waitlisted ? Math.max(0, Math.round((Number(form.value.depositPaid) || 0) * 100) / 100) : 0)
const remainingAmount = computed(() => Math.max(0, Math.round((totalAmount.value - paidAmount.value) * 100) / 100))
const paymentStatus = computed(() => paymentTerms.value === 'No Payment Required' && totalAmount.value <= 0 ? 'Paid' : paidAmount.value <= 0 ? 'Unpaid' : paidAmount.value + 0.005 >= totalAmount.value ? 'Paid' : 'Partially paid')

// ---- Bookings list ----
// Quick views answer the desk's first question ("who is arriving?", "who still owes?"); filters narrow further.
type QuickView = 'All' | 'Arriving today' | 'Departing today' | 'In house' | 'Upcoming' | 'Waitlist' | 'Balance due' | 'Cancelled' | 'No shows' | 'Past and cancelled'
const QUICK_VIEWS: QuickView[] = ['All', 'Arriving today', 'Departing today', 'In house', 'Upcoming', 'Waitlist', 'Balance due', 'Cancelled', 'No shows', 'Past and cancelled']
// Reservations are bookings whose guest has not arrived yet; in-house, checked-out, cancelled and no-show bookings are not.
const RESERVATION_STATUSES: ReservationStatus[] = ['Pending', 'Waitlisted', 'Confirmed', 'Clash']
const isReservation = (reservation: Reservation) => RESERVATION_STATUSES.includes(reservation.status)
// The Bookings page keeps cancelled, refused and no-show bookings for its history views, where they can be reinstated.
const HISTORY_STATUSES: ReservationStatus[] = ['Cancelled', 'Refused', 'No show']
const HISTORY_VIEWS: QuickView[] = ['Cancelled', 'No shows', 'Past and cancelled']
const shownQuickViews = computed<QuickView[]>(() => props.reservationsOnly
  ? ['All', 'Arriving today', 'Upcoming', 'Waitlist', 'Balance due', 'Cancelled', 'No shows']
  : ['All', 'Arriving today', 'Departing today', 'In house', 'Upcoming', 'Waitlist', 'Balance due', 'Past and cancelled'])
const quickView = ref<QuickView>('All')
// Short chip labels, in the desk's words (Leaving, not Departing today).
const QUICK_VIEW_LABELS: Record<QuickView, string> = { All: 'All', 'Arriving today': 'Arriving', 'Departing today': 'Leaving', 'In house': 'In house', Upcoming: 'Upcoming', Waitlist: 'Waitlist', 'Balance due': 'Balance due', Cancelled: 'Cancellation history', 'No shows': 'No-shows', 'Past and cancelled': 'Past and cancelled' }
const dateFrom = ref('')
const dateTo = ref('')
const paymentFilter = ref<'All payments' | 'Paid' | 'Partially paid' | 'Unpaid'>('All payments')
const roomTypeFilter = ref('All room types')
const showFilters = ref(false)
const OPEN_STATUSES: ReservationStatus[] = ['Confirmed', 'Pending', 'Clash']
const round2 = (value: number) => Math.round(value * 100) / 100
/** What the guest still owes: the open folio balance once they are in house, otherwise the booking total less payments. */
function balanceDue(reservation: Reservation) {
  if (reservation.status === 'Cancelled' || reservation.status === 'No show') return 0
  const folios = reservation.serverFolios
  if ((reservation.status === 'In house' || reservation.status === 'Checked out') && folios) return round2((folios.A?.balance || 0) + (folios.B?.balance || 0))
  return Math.max(0, round2(reservationTotal(reservation) - (reservation.amountPaid || 0)))
}
function inQuickView(reservation: Reservation, view: QuickView) {
  switch (view) {
    case 'Arriving today': return OPEN_STATUSES.includes(reservation.status) && reservation.checkIn <= today && reservation.checkOut > today
    case 'Departing today': return reservation.status === 'In house' && reservation.checkOut <= today
    case 'In house': return reservation.status === 'In house'
    case 'Upcoming': return OPEN_STATUSES.includes(reservation.status) && reservation.checkIn > today
    case 'Waitlist': return reservation.status === 'Waitlisted'
    case 'Balance due': return balanceDue(reservation) > 0.005 && reservation.status !== 'Checked out'
    case 'Cancelled': return reservation.status === 'Cancelled' || reservation.status === 'Refused'
    case 'No shows': return reservation.status === 'No show'
    case 'Past and cancelled': return ['Checked out', ...HISTORY_STATUSES].includes(reservation.status)
    default: return !props.reservationsOnly || isReservation(reservation)
  }
}
/** Every filter except the quick view, so each quick view can show how many bookings it holds. */
const filteredReservations = computed(() => {
  const query = search.value.trim().toLowerCase()
  return reservations.value.filter((reservation) => {
    if (props.reservationsOnly && !isReservation(reservation) && !HISTORY_STATUSES.includes(reservation.status)) return false
    const searchable = `${reservation.id} ${reservation.confirmationNumber || ''} ${reservation.guest} ${reservation.guestPhone || ''} ${reservation.guestEmail || ''} ${reservation.roomType || ''} ${reservation.room} ${reservation.groupReference || ''}`.toLowerCase()
    if (query && !searchable.includes(query)) return false
    if (statusFilter.value !== 'All statuses' && reservation.status !== statusFilter.value) return false
    if (paymentFilter.value !== 'All payments' && paymentLabel(reservation) !== paymentFilter.value) return false
    if (roomTypeFilter.value !== 'All room types' && reservationRoomType(reservation) !== roomTypeFilter.value) return false
    // A stay matches a date range when any of its nights falls inside it.
    if (dateFrom.value && reservation.checkOut <= dateFrom.value) return false
    if (dateTo.value && reservation.checkIn > dateTo.value) return false
    return true
  })
})
// Arriving view: pick any day's arrivals. Today also keeps late arrivals who are still due (checked in on a later day than booked).
const arrivalDate = ref(today)
const arrivalGroups = computed<ArrivalGroup[]>(() => {
  const groups = groupArrivals(filteredReservations.value, arrivalDate.value)
  if (arrivalDate.value !== today) return groups
  const late = filteredReservations.value.filter((reservation) => inQuickView(reservation, 'Arriving today') && reservation.checkIn < today)
  if (!late.length) return groups
  const individuals = groups.find((group) => group.reference === null)
  if (individuals) individuals.stays = [...individuals.stays, ...late].sort(byArrival)
  else groups.push({ reference: null, stays: late.sort(byArrival) })
  return groups
})
// One table body per block. Other views are one block with no header.
const tableGroups = computed(() => {
  if (quickView.value !== 'Arriving today') return [{ key: 'all', header: null as string | null, stays: shownReservations.value }]
  const hasGroups = arrivalGroups.value.some((group) => group.reference)
  return arrivalGroups.value.map((group) => ({
    key: group.reference ?? 'individual',
    header: group.reference ? `Group ${group.reference} · ${group.stays.length} room${group.stays.length === 1 ? '' : 's'} arriving` : hasGroups ? 'Individual guests' : null,
    stays: group.stays,
  }))
})
const tableRowCount = computed(() => tableGroups.value.reduce((total, group) => total + group.stays.length, 0))
const quickViewCounts = computed(() => Object.fromEntries(QUICK_VIEWS.map((view) => [view, filteredReservations.value.filter((reservation) => inQuickView(reservation, view)).length])) as Record<QuickView, number>)
const activeFilterCount = computed(() => [statusFilter.value !== 'All statuses', paymentFilter.value !== 'All payments', roomTypeFilter.value !== 'All room types', Boolean(dateFrom.value || dateTo.value)].filter(Boolean).length)
function clearFilters() {
  search.value = ''
  statusFilter.value = 'All statuses'
  paymentFilter.value = 'All payments'
  roomTypeFilter.value = 'All room types'
  dateFrom.value = ''
  dateTo.value = ''
  quickView.value = 'All'
}
// "All" is grouped the way the desk thinks about bookings; a quick view is one flat list.
type Stage = 'Arriving today' | 'In house' | 'Upcoming' | 'Past and cancelled'
const STAGES: Stage[] = ['Arriving today', 'In house', 'Upcoming', 'Past and cancelled']
function stageFor(reservation: Reservation): Stage {
  if (reservation.status === 'In house') return 'In house'
  if (OPEN_STATUSES.includes(reservation.status)) return reservation.checkIn <= today ? 'Arriving today' : 'Upcoming'
  return 'Past and cancelled'
}
const byArrival = (a: Reservation, b: Reservation) => a.checkIn.localeCompare(b.checkIn) || (a.arrivalTime || '').localeCompare(b.arrivalTime || '') || a.guest.localeCompare(b.guest)
const shownReservations = computed(() => {
  if (quickView.value !== 'All') {
    // History views list the most recent first: by when the booking was cancelled, otherwise by its arrival.
    const latestFirst = (a: Reservation, b: Reservation) => (b.cancelledAt || b.checkIn).localeCompare(a.cancelledAt || a.checkIn)
    return filteredReservations.value.filter((reservation) => inQuickView(reservation, quickView.value))
      .sort((a, b) => HISTORY_VIEWS.includes(quickView.value) ? latestFirst(a, b) : byArrival(a, b))
  }
  // All bookings in one table, in the desk's order: arriving today, in house, upcoming, then past and cancelled.
  return [...filteredReservations.value].filter((reservation) => inQuickView(reservation, 'All')).sort((a, b) => {
    const stage = STAGES.indexOf(stageFor(a)) - STAGES.indexOf(stageFor(b))
    if (stage) return stage
    return stageFor(a) === 'Past and cancelled' ? b.checkIn.localeCompare(a.checkIn) : byArrival(a, b)
  })
})
const roomTypeFilterOptions = computed(() => ['All room types', ...roomTypes.value])

// Row actions: the main next step for the booking, and a menu with the rest.
const router = useRouter()
const canUseDesk = computed(() => can('operate-front-desk'))
const openMenu = ref<string | null>(null)
// The table scrolls sideways, which would clip a dropdown, so the menu is placed against the window instead.
const menuPosition = ref({ top: 0, right: 0, openUp: false })
function toggleMenu(id: string, event: MouseEvent) {
  openMenu.value = openMenu.value === id ? null : id
  const rect = (event.currentTarget as HTMLElement).getBoundingClientRect()
  const openUp = rect.bottom + 320 > window.innerHeight
  menuPosition.value = { top: openUp ? rect.top - 4 : rect.bottom + 4, right: window.innerWidth - rect.right, openUp }
}
function closeMenu() {
  openMenu.value = null
}
window.addEventListener('scroll', closeMenu, true)
window.addEventListener('resize', closeMenu)
onBeforeUnmount(() => {
  window.removeEventListener('scroll', closeMenu, true)
  window.removeEventListener('resize', closeMenu)
})
function closeMenuOnOutsideClick(event: MouseEvent) {
  if (!(event.target as HTMLElement | null)?.closest('[data-row-menu]')) openMenu.value = null
}
window.addEventListener('click', closeMenuOnOutsideClick)
onBeforeUnmount(() => window.removeEventListener('click', closeMenuOnOutsideClick))
const canTakePayment = (reservation: Reservation) => can('take-deposits') && Boolean(reservation.apiId) && [...OPEN_STATUSES, 'In house'].includes(reservation.status) && balanceDue(reservation) > 0.005
const canManage = (reservation: Reservation) => can('manage-reservations') && Boolean(reservation.apiId)
const canCancel = (reservation: Reservation) => canManage(reservation) && [...OPEN_STATUSES, 'Waitlisted'].includes(reservation.status)
const canModify = canCancel
/** A pending booking whose rate needs a deposit is confirmed by taking that deposit, not by hand. */
const canConfirm = (reservation: Reservation) => canManage(reservation) && reservation.status === 'Pending' && !((reservation.depositRequired || 0) > 0)
const canWaitlist = (reservation: Reservation) => canManage(reservation) && reservation.status === 'Pending'
const canPromote = (reservation: Reservation) => canManage(reservation) && reservation.status === 'Waitlisted'
const canNoShow = (reservation: Reservation) => canManage(reservation) && OPEN_STATUSES.includes(reservation.status) && reservation.checkIn <= today
const canReinstate = (reservation: Reservation) => canManage(reservation) && ['Cancelled', 'No show'].includes(reservation.status) && reservation.checkOut > today
const canPrint = (reservation: Reservation) => !HISTORY_STATUSES.includes(reservation.status) && reservation.status !== 'Waitlisted'
type RowActionKind = 'checkin' | 'stay' | 'payment' | 'confirmation' | 'voucher' | 'modify' | 'cancel' | StatusActionKind
type RowAction = { label: string; kind: RowActionKind; danger?: boolean }
function primaryAction(reservation: Reservation): RowAction | null {
  if (canReinstate(reservation)) return { label: 'Reinstate', kind: 'reinstate' }
  if (canPromote(reservation)) return { label: 'Confirm from waitlist', kind: 'promote' }
  if (canConfirm(reservation)) return { label: 'Confirm', kind: 'confirm' }
  if (canUseDesk.value && inQuickView(reservation, 'Arriving today')) return { label: 'Check in', kind: 'checkin' }
  if (canUseDesk.value && reservation.status === 'In house') return { label: 'Open stay', kind: 'stay' }
  if (canTakePayment(reservation)) return { label: reservation.status === 'Pending' ? 'Take deposit' : 'Take payment', kind: 'payment' }
  if (canPrint(reservation)) return { label: 'Confirmation', kind: 'confirmation' }
  return null
}
/** Everything else the booking allows, for the row menu and the details panel. */
function moreActions(reservation: Reservation): RowAction[] {
  const primary = primaryAction(reservation)?.kind
  const actions: (RowAction | false)[] = [
    canModify(reservation) && { label: 'Modify booking', kind: 'modify' },
    canTakePayment(reservation) && { label: reservation.status === 'Pending' ? 'Take deposit' : 'Take payment', kind: 'payment' },
    canConfirm(reservation) && { label: 'Confirm', kind: 'confirm' },
    canPrint(reservation) && { label: 'Print confirmation', kind: 'confirmation' },
    canPrint(reservation) && { label: 'Print voucher', kind: 'voucher' },
    canWaitlist(reservation) && { label: 'Move to waitlist', kind: 'waitlist' },
    canNoShow(reservation) && { label: 'Mark no-show', kind: 'noShow', danger: true },
    canCancel(reservation) && { label: reservation.status === 'Waitlisted' ? 'Remove from waitlist' : 'Cancel booking', kind: 'cancel', danger: true },
  ]
  return actions.filter((action): action is RowAction => Boolean(action) && (action as RowAction).kind !== primary)
}
function runAction(reservation: Reservation, kind: RowActionKind) {
  openMenu.value = null
  if (kind === 'checkin' || kind === 'stay') void router.push({ path: '/front-desk', query: { tab: 'desk', open: reservation.id } })
  else if (kind === 'payment') startPayment(reservation)
  else if (kind === 'confirmation' || kind === 'voucher') printFor(reservation, kind)
  else if (kind === 'modify') startModify(reservation)
  else if (kind === 'cancel') startCancel(reservation)
  else startStatusAction(reservation, kind)
}

// Confirm, waitlist, no-show and reinstate: one confirmation dialog, worded for each.
type StatusActionKind = 'confirm' | 'waitlist' | 'promote' | 'noShow' | 'reinstate'
const STATUS_ACTION_COPY: Record<StatusActionKind, { title: string; body: string; button: string }> = {
  confirm: { title: 'Confirm {guest}’s booking?', body: 'The booking moves from pending to confirmed and keeps holding its room.', button: 'Confirm booking' },
  waitlist: { title: 'Move {guest} to the waitlist?', body: 'The booking stops holding a room and any assigned room is released. Confirm it from the Waitlist view when a room frees up.', button: 'Move to waitlist' },
  promote: { title: 'Confirm {guest} from the waitlist?', body: 'The booking is confirmed if a room of its type is free for its dates. If a deposit is still owed it comes back as pending.', button: 'Confirm from waitlist' },
  noShow: { title: 'Mark {guest} as a no-show?', body: 'The room is released. If the booking is guaranteed, one night is posted as a no-show fee. You can reinstate the booking if the guest turns up.', button: 'Mark no-show' },
  reinstate: { title: 'Reinstate {guest}’s booking?', body: 'The booking comes back if a room of its type is still free for its dates. Fees already posted stay on the bill. If a deposit is still owed it comes back as pending.', button: 'Reinstate booking' },
}
const statusAction = ref<{ kind: StatusActionKind; target: Reservation } | null>(null)
const statusActionError = ref('')
const statusActionSaving = ref(false)
function startStatusAction(reservation: Reservation, kind: StatusActionKind) {
  openMenu.value = null
  statusAction.value = { kind, target: reservation }
  statusActionError.value = ''
}
async function confirmStatusAction() {
  const action = statusAction.value
  const apiId = action?.target.apiId
  if (!action || !apiId) return
  statusActionSaving.value = true
  let fee = 0
  let status = ''
  statusActionError.value = await saveAndReload(async () => {
    if (action.kind === 'confirm' || action.kind === 'waitlist') status = (await api.decideReservationForChart(apiId, action.kind === 'confirm' ? 'Accept' : 'Waitlist')).status
    else if (action.kind === 'noShow') fee = Number((await api.markNoShow(apiId)).policy_fee) || 0
    else status = (await api.reinstateReservation(apiId)).status
  }, 'The booking could not be updated.')
  statusActionSaving.value = false
  if (statusActionError.value) return
  const { id } = action.target
  notice.value = {
    confirm: `${id} confirmed.`,
    waitlist: `${id} moved to the waitlist.`,
    promote: `${id} is off the waitlist and ${status.toLowerCase()}.`,
    noShow: fee > 0 ? `${id} marked no-show. A ${money(fee)} no-show fee was posted.` : `${id} marked no-show. No fee.`,
    reinstate: `${id} reinstated as ${status.toLowerCase()}.`,
  }[action.kind]
  statusAction.value = null
}

// Modify: dates, party, arrival time, contact, requests and guarantee. The server re-checks availability for new dates.
const modifyTarget = ref<Reservation | null>(null)
function modifyDraftFor(reservation: Reservation) {
  return {
    checkIn: reservation.checkIn, checkOut: reservation.checkOut, arrivalTime: (reservation.expectedArrivalTime || reservation.arrivalTime || '').slice(0, 5),
    adults: reservation.adults ?? 1, children: reservation.children ?? 0, phone: reservation.guestPhone || '', email: reservation.guestEmail || '',
    specialRequests: reservation.specialRequests || '',
    paymentGuarantee: (reservation.paymentGuarantee || 'Not required') as PaymentGuaranteeOption, guaranteeReference: reservation.paymentGuaranteeReference || '',
  }
}
const modifyDraft = ref(modifyDraftFor({} as Reservation))
const modifyError = ref('')
const modifySaving = ref(false)
function startModify(reservation: Reservation) {
  openMenu.value = null
  modifyTarget.value = reservation
  modifyDraft.value = modifyDraftFor(reservation)
  modifyError.value = ''
}
async function saveModify() {
  const target = modifyTarget.value
  if (!target?.apiId) return
  const draft = modifyDraft.value
  const before = modifyDraftFor(target)
  if (!draft.checkIn || !draft.checkOut || draft.checkOut <= draft.checkIn) return void (modifyError.value = 'Choose a check-out date after the check-in date.')
  if (!Number.isInteger(Number(draft.adults)) || Number(draft.adults) < 1) return void (modifyError.value = 'At least one adult is required.')
  if (!Number.isInteger(Number(draft.children)) || Number(draft.children) < 0) return void (modifyError.value = 'Children must be a whole number of zero or more.')
  if (!draft.phone.trim()) return void (modifyError.value = 'Enter the guest’s cellphone number.')
  if (draft.email.trim() && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(draft.email.trim())) return void (modifyError.value = 'Enter a valid email address.')
  const body: Record<string, unknown> = {}
  if (draft.checkIn !== before.checkIn || draft.checkOut !== before.checkOut) Object.assign(body, { check_in: draft.checkIn, check_out: draft.checkOut })
  if (draft.arrivalTime !== before.arrivalTime) body.arrival_time = draft.arrivalTime || null
  if (Number(draft.adults) !== before.adults) body.adults = Number(draft.adults)
  if (Number(draft.children) !== before.children) body.children = Number(draft.children)
  const guest: Record<string, string | null> = {}
  if (draft.phone.trim() !== before.phone) guest.phone = draft.phone.trim()
  if (draft.email.trim() !== before.email) guest.email = draft.email.trim() || null
  if (Object.keys(guest).length) body.guest = guest
  if (draft.specialRequests.trim() !== before.specialRequests) body.special_requests = draft.specialRequests.trim() || null
  if (draft.paymentGuarantee !== before.paymentGuarantee || draft.guaranteeReference.trim() !== before.guaranteeReference) {
    Object.assign(body, { payment_guarantee: draft.paymentGuarantee, guarantee_reference: draft.paymentGuarantee === 'Not required' ? null : draft.guaranteeReference.trim() || null })
  }
  if (!Object.keys(body).length) {
    modifyTarget.value = null
    return
  }
  modifySaving.value = true
  const apiId = target.apiId
  modifyError.value = await saveAndReload(() => api.updateReservation(apiId, body), 'The booking could not be changed.')
  modifySaving.value = false
  if (modifyError.value) return
  notice.value = `${target.id} updated. The change is in the booking history.`
  modifyTarget.value = null
}

// Room availability search: what is free for a stay, by room type, before any guest details.
const showAvailability = ref(false)
const availabilityDates = ref({ checkIn: today, checkOut: nextDay(today) })
const availabilityResults = ref<ApiAvailability[] | null>(null)
const availabilityError = ref('')
const availabilityLoading = ref(false)
function nextDay(date: string) {
  const next = new Date(`${date}T12:00:00`)
  next.setDate(next.getDate() + 1)
  return dateKey(next)
}
function openAvailability() {
  showAvailability.value = true
  availabilityError.value = ''
  if (!availabilityResults.value) void searchAvailability()
}
async function searchAvailability() {
  const { checkIn, checkOut } = availabilityDates.value
  if (!checkIn || !checkOut || checkOut <= checkIn) return void (availabilityError.value = 'Choose a check-out date after the check-in date.')
  availabilityLoading.value = true
  availabilityError.value = ''
  try {
    availabilityResults.value = await api.availability(checkIn, checkOut)
  } catch (error) {
    availabilityError.value = apiErrorMessage(error, 'Availability could not be loaded.')
  } finally {
    availabilityLoading.value = false
  }
}
const availabilityNights = computed(() => {
  const { checkIn, checkOut } = availabilityDates.value
  return checkIn && checkOut > checkIn ? Math.round((new Date(`${checkOut}T12:00:00`).getTime() - new Date(`${checkIn}T12:00:00`).getTime()) / 86400000) : 0
})
/** Starts a booking with the searched dates and room type filled in. Full types go on the waitlist. */
function bookFromAvailability(row: ApiAvailability) {
  const { checkIn, checkOut } = availabilityDates.value
  showAvailability.value = false
  openWizard()
  form.value.checkIn = checkIn
  form.value.checkOut = checkOut
  form.value.roomType = row.room_type
  if (row.unsold < 1) void nextTick(() => { form.value.waitlisted = true })
}

// Take payment: a deposit or part payment on the guest's bill.
const paymentTarget = ref<Reservation | null>(null)
const paymentDraft = ref({ amount: 0, method: '', reference: '' })
const paymentError = ref('')
const paymentSaving = ref(false)
const paymentMethods = computed(() => depositMethods(isAdmin.value))
function startPayment(reservation: Reservation) {
  paymentTarget.value = reservation
  paymentDraft.value = { amount: balanceDue(reservation), method: '', reference: '' }
  paymentError.value = ''
}
async function savePayment() {
  const target = paymentTarget.value
  const amount = round2(Number(paymentDraft.value.amount) || 0)
  if (!target?.apiId) return
  if (amount <= 0) return void (paymentError.value = 'Enter an amount greater than zero.')
  if (amount > balanceDue(target) + 0.005) return void (paymentError.value = `The guest owes ${money(balanceDue(target))}. Enter that amount or less.`)
  if (!paymentDraft.value.method) return void (paymentError.value = 'Choose how the guest paid.')
  paymentSaving.value = true
  const apiId = target.apiId
  paymentError.value = await saveAndReload(() => api.payReservation(apiId, { window: 'A', method: paymentDraft.value.method, amount, reference: paymentDraft.value.reference.trim() || undefined }), 'The payment could not be recorded.')
  paymentSaving.value = false
  if (paymentError.value) return
  notice.value = `${money(amount)} received from ${target.guest} (${target.id}).`
  paymentTarget.value = null
}

// Cancel: the server applies the cancellation policy and posts any late-cancellation fee.
const cancelTarget = ref<Reservation | null>(null)
// Why a booking is cancelled; the server keeps the reason as text, so the choice and the note are joined into it.
const CANCEL_REASONS = ['Guest request', 'No-show', 'Payment failure', 'Duplicate reservation', 'Invalid reservation', 'Hotel operational issue'] as const
const cancelReason = ref<(typeof CANCEL_REASONS)[number] | ''>('')
const cancelNote = ref('')
function cancelReasonText() {
  const note = cancelNote.value.trim()
  return note ? `${cancelReason.value}: ${note}` : cancelReason.value
}
const cancelError = ref('')
const cancelSaving = ref(false)
function startCancel(reservation: Reservation) {
  openMenu.value = null
  cancelTarget.value = reservation
  cancelReason.value = ''
  cancelNote.value = ''
  cancelError.value = ''
}
async function confirmCancel() {
  const target = cancelTarget.value
  if (!target?.apiId) return
  if (!cancelReason.value) return void (cancelError.value = 'Choose why the booking is cancelled.')
  cancelSaving.value = true
  const apiId = target.apiId
  let fee = 0
  cancelError.value = await saveAndReload(async () => { fee = Number((await api.cancelReservation(apiId, cancelReasonText())).policy_fee) || 0 }, 'The booking could not be cancelled.')
  cancelSaving.value = false
  if (cancelError.value) return
  notice.value = fee > 0 ? `${target.id} cancelled. A ${money(fee)} late-cancellation fee was posted.` : `${target.id} cancelled. No fee.`
  cancelTarget.value = null
}
function stayNights(reservation: Reservation) {
  return Math.max(1, Math.round((new Date(`${reservation.checkOut}T12:00:00`).getTime() - new Date(`${reservation.checkIn}T12:00:00`).getTime()) / 86400000))
}
function shortDate(value: string) {
  return formatHotelDate(value, { day: 'numeric', month: 'short' })
}
function roomLabel(reservation: Reservation) {
  const rooms = reservation.roomNumbers?.filter((room) => room !== 'Unassigned')
  if (rooms?.length) return rooms.join(', ')
  return reservation.room === 'Unassigned' ? '' : reservation.room
}
function paymentLabel(reservation: Reservation) {
  return reservation.paymentStatus || (reservation.amountPaid ? 'Paid' : 'Unpaid')
}
const bookingTone: Record<string, string> = {
  Confirmed: '[--tone:#1d6e78] [--tone-soft:#e3f1f3]', Pending: '[--tone:#a8650a] [--tone-soft:#fbf0de]', Clash: '[--tone:#b4233c] [--tone-soft:#fbe7ea]', 'In house': '[--tone:#36588a] [--tone-soft:#e8eef7]',
  'Checked out': '[--tone:#6b6373] [--tone-soft:#f1eff3]', Cancelled: '[--tone:#6b6373] [--tone-soft:#f1eff3]', 'No show': '[--tone:#9a5a00] [--tone-soft:#fcebd2]',
}
const paymentTone: Record<string, string> = { Paid: '[--tone:#1f7a55] [--tone-soft:#e6f3ec]', 'Partially paid': '[--tone:#a8650a] [--tone-soft:#fbf0de]', Unpaid: '[--tone:#6b6373] [--tone-soft:#f1eff3]' }
const statusOptions = computed(() => ['All statuses', ...new Set(reservations.value.filter((reservation) => !props.reservationsOnly || isReservation(reservation)).map((reservation) => reservation.status))])

function money(value: number) {
  return new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP', maximumFractionDigits: 2 }).format(value)
}
function formatDate(value: string) {
  return value ? formatHotelDate(value, { day: 'numeric', month: 'short', year: 'numeric' }) : '—'
}
function reservationTotal(reservation: Reservation) {
  if (reservation.totalAmount !== undefined) return reservation.totalAmount
  const stayNights = Math.max(1, Math.round((new Date(`${reservation.checkOut}T12:00:00`).getTime() - new Date(`${reservation.checkIn}T12:00:00`).getTime()) / 86400000))
  return reservation.rate * stayNights + reservation.otherCharges
}
// A group booking is one request for several rooms that share a group reference, so arrivals list them together.
const groupWizard = ref(false)
function openGroupWizard() {
  openWizard()
  groupWizard.value = true
  form.value.numberOfRooms = 2
  form.value.adults = 2
  form.value.groupBookingReference = `GRP-${today.replace(/-/g, '').slice(2)}-${Math.random().toString(36).slice(2, 6).toUpperCase()}`
}
function openWizard() {
  groupWizard.value = false
  payNow.value = false
  form.value = blankForm()
  showCompanyInformation.value = false
  guestScreeningCheckKey.value = ''
  screeningFormError.value = ''
  form.value.checkOut = (() => { const date = new Date(`${today}T12:00:00`); date.setDate(date.getDate() + 1); return dateKey(date) })()
  step.value = 0
  wizardError.value = ''
  notice.value = ''
  showWizard.value = true
}
function addAdditionalGuest() {
  form.value.additionalGuests.push('')
}
function removeAdditionalGuest(index: number) {
  form.value.additionalGuests.splice(index, 1)
}
function checkGuestScreening() {
  if (!namedGuestsForScreening.value.length || !normalizeGuestName(namedGuestsForScreening.value[0] || '')) {
    screeningFormError.value = 'Enter the primary guest name before checking the list.'
    return
  }
  guestScreeningCheckKey.value = currentGuestScreeningCheckKey.value
  form.value.screeningReviewed = false
  screeningFormError.value = ''
}
function addScreeningRecord() {
  const fullName = screeningDraft.value.fullName.trim().replace(/\s+/g, ' ')
  if (!fullName) {
    screeningFormError.value = 'Enter the guest’s full name to add a screening record.'
    return
  }
  guestScreeningList.value.unshift({
    id: `GSR-${Date.now()}`,
    fullName,
    reason: screeningDraft.value.reason,
    reference: screeningDraft.value.reference.trim() || undefined,
    active: true,
    addedAt: today,
  })
  screeningDraft.value = { fullName: '', reason: 'Unpaid bill / skipped payment', reference: '' }
  screeningFormError.value = ''
  guestScreeningCheckKey.value = ''
}
function removeScreeningRecord(id: GuestScreeningRecord['id']) {
  guestScreeningList.value = guestScreeningList.value.filter((record) => record.id !== id)
  guestScreeningCheckKey.value = ''
}
function validateSection(index: number) {
  const current = form.value
  if (index === 0) {
    if (!current.firstName.trim() || !current.lastName.trim() || !current.phone.trim() || !current.nationality.trim()) return 'Enter the guest’s first name, last name, nationality, and cellphone number.'
    if (current.email.trim() && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(current.email.trim())) return 'Enter a valid email address.'
    if (!Number.isInteger(Number(current.adults)) || Number(current.adults) < 1 || guestsTotal.value < 1) return 'At least one whole adult is required.'
    if (!Number.isInteger(Number(current.children)) || Number(current.children) < 0 || !Number.isInteger(Number(current.infants)) || Number(current.infants) < 0) return 'Children and infants must be whole numbers of zero or more.'
    if (additionalGuestNames.value.length + 1 > guestsTotal.value) return 'The named guest list is larger than the adults, children, and infants count.'
    if (current.isForeignGuest && (!current.nationality.trim() || !current.countryOfOrigin.trim() || !current.passportNumber.trim() || !current.passportIssuedAt.trim() || !current.nextDestination.trim())) return 'Complete the foreign guest nationality, origin, passport, issue location, and next destination.'
    if (!guestScreeningChecked.value) return 'Check every named guest against the guest screening list before continuing.'
    if (guestScreeningMatches.value.length && (!current.screeningReviewed || !current.screeningSupervisor.trim())) return 'Review the possible name match and record the supervisor who confirmed the guest’s identity.'
    if (current.bookingSource === 'Website' && (!current.email.trim() || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(current.email.trim()))) return 'Website reservations require a valid email address.'
  }
  if (index === 1) {
    if (!current.checkIn || !current.checkOut || current.checkOut <= current.checkIn) return 'Choose a check-out date after the check-in date.'
    if (!current.roomType) return 'Choose a room type.'
    if (current.bookingSource === 'Online Travel Agency' && (!current.email.trim() || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(current.email.trim()))) return 'Online reservations require a valid email address.'
  }
  if (index === 2) {
    if (!Number.isInteger(Number(current.numberOfRooms)) || Number(current.numberOfRooms) < 1) return 'Enter a whole number of rooms greater than zero.'
    if (guestsTotal.value < roomCount.value) return 'Assign at least one guest to each room.'
    // A waitlisted request holds no room, so it does not need a free one.
    if (!current.waitlisted && availableRoomCount.value < roomCount.value) return `Only ${availableRoomCount.value} ${current.roomType} room(s) are available for these dates.`
    if (guestsTotal.value > roomCapacity.value) return `This selection accommodates up to ${roomCapacity.value} guests. Adjust guest or room count.`
    if (current.bookingSource === 'Walk-in') {
      if (current.checkIn !== today) return 'Walk-in reservations must start today so a room can be assigned before payment.'
      if (!walkInRoomsSelected.value) return 'Choose an available physical room for each walk-in room before continuing.'
    }
  }
  if (index === 4) {
    if (!current.mealPlanCode) return mealPlanOptions.value.length ? 'Choose a rate type.' : 'This room type has no active room rate yet, so there is no price to book. Add one in Admin → Room rates.'
    if (!selectedMealPlan.value) return 'Choose an available rate type.'
    if (current.discountValue > 0 && !current.discountReason.trim()) return 'Enter a reason for the discount.'
  }
  if (index === 6) {
    if (!current.billSettlementMethod) return 'Choose a bill settlement method.'
    if (current.billSettlementMethod === 'Company account' && !current.companyName.trim()) return 'Enter the company name for company account settlement.'
    if (paymentTerms.value === 'Company Billing' && current.billSettlementMethod !== 'Company account') return 'Select Company account for this rate type.'
    if (paidAmount.value > totalAmount.value) return 'Amount paid now cannot be more than the reservation total.'
    if (totalAmount.value > 0) {
      if (requiredDeposit.value > 0 && paidAmount.value < requiredDeposit.value) return `This rate requires ${money(requiredDeposit.value)} before confirmation.`
      if (paidAmount.value > 0 && !current.paymentMethod) return 'Choose the method used for this payment.'
    }
  }
  if (index === 3) {
    if (!current.notedBy.trim()) return 'Enter the desk clerk who noted this reservation.'
  }
  return ''
}
function validateStep(index: number) {
  for (const section of STEP_SECTIONS[index] || []) {
    const error = validateSection(section)
    if (error) return error
  }
  return ''
}
/** Jump from the step bar: back freely, forward only through steps that pass their checks. */
function goToStep(target: number) {
  if (target <= step.value) {
    wizardError.value = ''
    step.value = target
    return
  }
  for (let index = step.value; index < target; index += 1) {
    const error = validateStep(index)
    if (error) {
      wizardError.value = error
      step.value = index
      return
    }
  }
  wizardError.value = ''
  step.value = target
}
const partySummary = computed(() => [
  `${Number(form.value.adults) || 0} adult${Number(form.value.adults) === 1 ? '' : 's'}`,
  Number(form.value.children) ? `${form.value.children} child${Number(form.value.children) === 1 ? '' : 'ren'}` : '',
  Number(form.value.infants) ? `${form.value.infants} infant${Number(form.value.infants) === 1 ? '' : 's'}` : '',
].filter(Boolean).join(', '))
const returningProfiles = ref<ApiGuestProfile[]>([])
const returningKey = ref('')
/** Looks the guest up once per name and phone when leaving the Guest step. A failed lookup shows nothing. */
async function loadReturningGuest() {
  const first = form.value.firstName.trim()
  const last = form.value.lastName.trim()
  const contact = form.value.phone.trim()
  if (!first || !last || !contact) return
  const key = `${first} ${last}|${contact}`
  if (key === returningKey.value) return
  returningKey.value = key
  try {
    returningProfiles.value = await api.lookupGuests({ name: `${first} ${last}`, contact })
  } catch {
    returningProfiles.value = []
  }
}
const rateSuggestion = computed(() => previousRateSuggestion(returningProfiles.value, form.value.roomType))
function nextStep() {
  wizardError.value = validateStep(step.value)
  if (wizardError.value) return
  if (step.value === 0) void loadReturningGuest()
  step.value = Math.min(steps.length - 1, step.value + 1)
}
function previousStep() {
  wizardError.value = ''
  step.value = Math.max(0, step.value - 1)
}
// Ticking an extra starts it at one unit, so it is priced straight away.
function toggleExtra(charge: ServiceCharge, checked: boolean) {
  form.value.selectedExtras[charge.id] = checked
  if (checked && !(Number(form.value.extraQuantities[charge.id]) > 0)) form.value.extraQuantities[charge.id] = 1
}
function roomAvailabilityLabel() {
  if (!nights.value) return 'Choose valid stay dates'
  return `${availableRoomCount.value} of ${typeCapacity.value} room(s) available`
}
const saving = ref(false)
async function createReservation() {
  for (let index = 0; index < steps.length; index += 1) {
    const error = validateStep(index)
    if (error) {
      wizardError.value = error
      step.value = index
      return
    }
  }
  if (!form.value.waitlisted && availableRoomCount.value < roomCount.value) {
    wizardError.value = `Only ${availableRoomCount.value} ${form.value.roomType} room(s) are available for these dates.`
    step.value = 1
    return
  }
  const guest = `${form.value.firstName.trim()} ${form.value.lastName.trim()}`
  const namedGuests = [guest, ...additionalGuestNames.value]
  const splitCount = (total: number, index: number) => Math.floor(total / roomCount.value) + (index < total % roomCount.value ? 1 : 0)
  const split = (amount: number, index: number) => splitCount(Math.round(amount * 100), index) / 100
  const roomTypeId = roomTypeIdFor(form.value.roomType)
  // A booking discount lowers the agreed nightly rate; extras are noted for the Desk to post once the guest is in house.
  const nightlyRate = Math.max(0, Math.round(((roomSubtotal.value - discountAmount.value) / Math.max(1, nights.value * roomCount.value)) * 100) / 100)
  const extrasNote = selectedExtras.value.map((charge) => `${charge.name} ×${Number(form.value.extraQuantities[charge.id]) || 0} ${peso(chargeAmount(charge))}`)
  const notes = [
    form.value.internalNotes.trim(),
    `${paymentTerms.value} · Required before confirmation ${peso(requiredDeposit.value)}`,
    extrasNote.length ? `Post on arrival: ${extrasNote.join(', ')}` : '',
    discountAmount.value > 0 ? `Discount ${peso(discountAmount.value)} (${form.value.discountReason.trim()}) included in rate` : '',
    form.value.groupBookingReference.trim() ? `Group ${form.value.groupBookingReference.trim()}` : '',
  ].filter(Boolean).join(' · ')
  saving.value = true
  try {
    if (!roomTypeId) throw new Error(`Unknown room type ${form.value.roomType}.`)
    let companyId: number | undefined
    const companyName = form.value.companyName.trim()
    if (form.value.billSettlementMethod === 'Company account' && companyName) {
      companyId = companies.value.find((company) => company.name.toLowerCase() === companyName.toLowerCase())?.id
        ?? (await api.createCompany({ name: companyName, billing_address: form.value.companyAddress.trim() || null })).id
    }
    for (let index = 0; index < roomCount.value; index += 1) {
      const roomGuestNames = namedGuests.filter((_, guestIndex) => guestIndex % roomCount.value === index)
      const [firstName = form.value.firstName.trim(), ...lastName] = (roomGuestNames[0] || guest).split(/\s+/)
      const created = await api.createReservation({
        guest: { title: form.value.title || null, first_name: firstName, middle_name: form.value.middleName.trim() || null, last_name: lastName.join(' ') || form.value.lastName.trim(), email: form.value.email.trim() || null, phone: form.value.phone.trim() || null, landline: form.value.landline.trim() || null, nationality: form.value.nationality.trim() || null, address: form.value.homeAddress.trim() || null, is_foreign: form.value.isForeignGuest, country_of_origin: form.value.isForeignGuest ? form.value.countryOfOrigin.trim() || null : null, passport_number: form.value.isForeignGuest ? form.value.passportNumber.trim() || null : null, passport_issued_at: form.value.isForeignGuest ? form.value.passportIssuedAt || null : null, next_destination: form.value.isForeignGuest ? form.value.nextDestination.trim() || null : null },
        guest_type: form.value.guestType || null,
        booker_name: form.value.bookerName.trim() || null,
        booker_phone: form.value.bookerPhone.trim() || null,
        transport_mode: form.value.transportMode || null,
        transport_details: form.value.transportMode && form.value.transportMode !== 'Flight' ? form.value.transportDetails.trim() || null : null,
        flight_number: form.value.transportMode === 'Flight' ? form.value.flightNumber.trim() || null : null,
        flight_origin: form.value.transportMode === 'Flight' ? form.value.flightOrigin.trim() || null : null,
        payment_guarantee: form.value.paymentGuarantee,
        guaranteed_by: form.value.paymentGuarantee !== 'Not required' ? form.value.guaranteedBy || null : null,
        guarantee_account_number: form.value.paymentGuarantee !== 'Not required' ? form.value.guaranteeAccountNumber.trim() || null : null,
        guarantee_reference: form.value.paymentGuarantee !== 'Not required' ? form.value.guaranteeReference.trim() || null : null,
        ...(discountAmount.value > 0 ? {
          discount_type: form.value.discountType,
          discount_value: Number(form.value.discountValue) || 0,
          discount_amount: Math.round(split(discountAmount.value, index) * 100) / 100,
          discount_reason: form.value.discountReason.trim() || null,
        } : {}),
        room_type_id: roomTypeId,
        room_id: form.value.bookingSource === 'Walk-in'
          ? housekeepingRooms.value.find((room) => room.id === form.value.selectedRoomIds[index])?.id ?? null
          : null,
        assignment_method: form.value.bookingSource === 'Walk-in' ? 'Manual' : 'Later',
        check_in: form.value.checkIn,
        check_out: form.value.checkOut,
        arrival_time: form.value.expectedArrivalTime || null,
        adults: Math.max(1, splitCount(Number(form.value.adults), index)),
        children: splitCount(Number(form.value.children), index),
        nightly_rate: nightlyRate,
        rate_plan_code: selectedMealPlan.value?.code || null,
        status: form.value.waitlisted ? 'Waitlisted' : requiredDeposit.value > 0 ? 'Pending' : 'Confirmed',
        ...(form.value.upgradeFromType ? { upgraded_from_room_type_id: apiRoomTypes.value.find((type) => type.name === form.value.upgradeFromType)?.id ?? null, upgrade_charged: form.value.upgradeCharged } : {}),
        group_reference: form.value.groupBookingReference.trim() || null,
        billing_type: companyId ? 'Company' : 'Guest',
        company_id: companyId ?? null,
        purpose: roomCount.value > 1 || form.value.groupBookingReference.trim() ? 'Group' : 'Leisure',
        booking_source: form.value.bookingSource,
        internal_notes: notes || null,
        special_requests: form.value.specialRequests.trim() || null,
      })
      const paymentPart = split(paidAmount.value, index)
      if (paymentPart > 0) await api.payReservation(created.id, { window: 'A', method: form.value.paymentMethod, amount: paymentPart, reference: form.value.transactionReference.trim() || 'Advance deposit' })
    }
  } catch (error) {
    saving.value = false
    wizardError.value = error instanceof Error && !('isAxiosError' in error) ? error.message : apiErrorMessage(error, 'The reservation could not be saved.')
    await loadFrontOffice().catch(() => undefined)
    return
  }
  await loadFrontOffice().catch(() => undefined)
  saving.value = false
  notice.value = form.value.waitlisted
    ? `${guest} is on the waitlist for ${roomCount.value} ${form.value.roomType} room${roomCount.value === 1 ? '' : 's'}.`
    : `${roomCount.value} reservation${roomCount.value === 1 ? '' : 's'} confirmed for ${guest}.`
  showWizard.value = false
}
window.addEventListener('keydown', onDialogKeydown)
onBeforeUnmount(() => window.removeEventListener('keydown', onDialogKeydown))
function openScreeningList() {
  showScreeningManager.value = true
  screeningFormError.value = ''
}
// Embedded in the front desk page, which shows its own header and opens these through the exposed functions.
// reservationsOnly: the Bookings page lists reservations still to arrive, not stays or past bookings.
const props = withDefaults(defineProps<{ embedded?: boolean; title?: string; reservationsOnly?: boolean }>(), { title: 'Reservations' })
defineExpose({ openWizard, openScreeningList })
// Departure time: when the guest actually left once checked out; otherwise the hotel's standard check-out time.
// Bookings don't store their own departure time. Cancelled and no-show bookings have none.
function departureTime(reservation: Reservation) {
  if (reservation.status === 'Cancelled' || reservation.status === 'No show') return '—'
  if (reservation.checkedOutAt) return formatHotelTime(reservation.checkedOutAt, { hour: '2-digit', minute: '2-digit', hourCycle: 'h23' })
  return (property.value?.check_out_time || '12:00').slice(0, 5)
}

// Booking details sidebar: clicking a guest's name opens that booking on the right; the table stays usable beside it.
const detailsId = ref<string | null>(null)
const detailsReservation = computed(() => reservations.value.find((reservation) => reservation.id === detailsId.value) || null)
const detailsHeading = ref<HTMLElement | null>(null)
let detailsOpener: HTMLElement | null = null
function openDetails(reservation: Reservation, event: Event) {
  detailsOpener = event.currentTarget as HTMLElement
  detailsId.value = detailsId.value === reservation.id ? null : reservation.id
  if (detailsId.value) void nextTick(() => detailsHeading.value?.focus())
}
function closeDetails() {
  detailsId.value = null
  detailsOpener?.focus()
}
function onDetailsKey(event: KeyboardEvent) {
  if (event.key === 'Escape' && detailsId.value) closeDetails()
}
window.addEventListener('keydown', onDetailsKey)
onBeforeUnmount(() => window.removeEventListener('keydown', onDetailsKey))
function longStayDate(value: string) {
  return formatHotelDate(value, { weekday: 'short', day: 'numeric', month: 'long', year: 'numeric' })
}
</script>

<template>
  <section class="[--plum:#35004b] [--plum-soft:#f1e9f5] [--ink:#22182a] [--muted:#675e70] [--line:#e6e0eb] [--canvas:#f7f5f9] text-[var(--ink)] [&_button:focus-visible]:outline-2 [&_button:focus-visible]:outline-[var(--plum)] [&_button:focus-visible]:outline-offset-[2px] [&_input:focus-visible]:outline-2 [&_input:focus-visible]:outline-[var(--plum)] [&_input:focus-visible]:outline-offset-[2px]">
    <!-- On the front desk page, the page header carries these buttons instead. -->
    <header v-if="!embedded" class="flex flex-wrap items-end justify-between gap-[16px]">
      <div>
        <h1 class="text-3xl leading-[1.15] font-bold tracking-[-0.02em] text-(--plum)">{{ title }}</h1>
      </div>
      <div class="flex flex-wrap items-center gap-[8px]">
        <button class="inline-flex items-center gap-[6px] rounded-sm px-[10px] py-[8px] text-sm font-medium whitespace-nowrap text-(--plum) hover:bg-(--plum-soft)" @click="showScreeningManager = true; screeningFormError = ''"><ShieldAlert :size="15" /> Guest screening list</button>
        <button class="inline-flex items-center gap-[6px] rounded-sm border border-(--line) bg-white px-[12px] py-[8px] text-sm font-medium whitespace-nowrap text-(--ink) hover:border-[#cbbfd6]" aria-haspopup="dialog" @click="openAvailability"><CalendarSearch :size="15" /> Check availability</button>
        <button class="inline-flex items-center gap-[6px] rounded-sm border border-(--plum) bg-white px-[12px] py-[8px] text-sm font-semibold whitespace-nowrap text-(--plum) hover:bg-(--plum-soft)" @click="openGroupWizard"><UsersRound :size="15" /> New group booking</button>
        <button class="inline-flex items-center gap-[6px] rounded-sm bg-(--plum) px-[14px] py-[8px] text-sm font-semibold text-white hover:bg-[#4a0a66]" @click="openWizard"><Plus :size="16" /> New reservation</button>
      </div>
    </header>

    <p v-if="printError" role="alert" class="mt-[16px] rounded-sm bg-[#fbe7ea] px-[14px] py-[10px] text-sm text-[#8f1d31]">{{ printError }}</p>
    <p v-if="notice" role="status" class="mt-[16px] flex items-center gap-[8px] rounded-sm bg-[#e6f3ec] p-[10px_14px] text-sm text-[#17603f]"><Check :size="16" /> {{ notice }}<button class="ml-auto p-1" aria-label="Dismiss message" @click="notice = ''"><X :size="14" /></button></p>

    <!-- Search and filters -->
    <div class="mt-[20px] flex flex-wrap items-center gap-[8px]">
      <label class="flex min-w-[240px] flex-1 items-center gap-[8px] rounded-sm border border-(--line) bg-white px-[12px] py-[8px] text-(--muted) focus-within:border-(--plum) focus-within:shadow-[0_0_0_3px_var(--plum-soft)] sm:max-w-[380px]"><Search :size="16" aria-hidden="true" /><span class="sr-only">Search reservations</span><input v-model="search" class="min-w-0 flex-1 bg-transparent text-sm text-(--ink) outline-none" placeholder="Guest, phone, booking number or room" /><button v-if="search" aria-label="Clear search" @click="search = ''"><X :size="14" /></button></label>
      <button class="inline-flex items-center gap-[6px] rounded-sm border bg-white px-[12px] py-[8px] text-sm" :class="showFilters || activeFilterCount ? 'border-(--plum) text-(--plum)' : 'border-(--line) text-(--ink) hover:border-[#cbbfd6]'" :aria-expanded="showFilters" aria-controls="reservation-filters" @click="showFilters = !showFilters"><SlidersHorizontal :size="15" /> Filters<span v-if="activeFilterCount" class="rounded-[999px] bg-(--plum) px-[6px] text-xs font-semibold text-white tabular-nums">{{ activeFilterCount }}</span></button>
      <label class="relative flex items-center">
        <span class="sr-only">Show bookings</span>
        <select v-model="quickView" class="h-[40px] appearance-none rounded-sm border bg-white py-0 pr-[34px] pl-[12px] text-sm focus:border-(--plum) focus:shadow-[0_0_0_3px_var(--plum-soft)] focus:outline-none" :class="quickView === 'All' ? 'border-(--line) text-(--ink)' : 'border-(--plum) font-semibold text-(--plum)'">
          <option v-for="view in shownQuickViews" :key="view" :value="view">{{ QUICK_VIEW_LABELS[view] }} ({{ quickViewCounts[view] }})</option>
        </select>
        <ChevronDown :size="16" class="pointer-events-none absolute right-[10px] text-(--muted)" aria-hidden="true" />
      </label>
      <label v-if="quickView === 'Arriving today'" class="flex items-center gap-[8px] text-sm text-(--muted)">
        <span>Arrival date</span>
        <input v-model="arrivalDate" type="date" :min="today" class="h-[40px] rounded-sm border border-(--line) bg-white px-[10px] text-sm text-(--ink)" />
      </label>
      <button v-if="activeFilterCount || search || quickView !== 'All'" class="rounded-sm px-[10px] py-[8px] text-sm text-(--muted) hover:bg-(--canvas) hover:text-(--ink)" @click="clearFilters">Clear all</button>
      <p class="ml-auto text-sm text-(--muted) tabular-nums">{{ tableRowCount }} shown<template v-if="quickViewCounts['Balance due'] && quickView !== 'Balance due'"> · <button class="font-semibold text-[#8f1d31] hover:underline" @click="quickView = 'Balance due'">{{ quickViewCounts['Balance due'] }} with balance due</button></template></p>
    </div>
    <div v-if="showFilters" id="reservation-filters" class="mt-[10px] grid gap-[12px] rounded-sm border border-(--line) bg-white p-[14px] sm:grid-cols-2 lg:grid-cols-5">
      <label class="block text-sm font-semibold text-(--muted)">Stay from<input v-model="dateFrom" type="date" class="mt-[6px] block h-[38px] w-full rounded-sm border border-(--line) bg-white px-[10px] text-sm font-normal text-(--ink) focus:border-(--plum) focus:outline-none" /></label>
      <label class="block text-sm font-semibold text-(--muted)">Stay to<input v-model="dateTo" type="date" :min="dateFrom || undefined" class="mt-[6px] block h-[38px] w-full rounded-sm border border-(--line) bg-white px-[10px] text-sm font-normal text-(--ink) focus:border-(--plum) focus:outline-none" /></label>
      <label class="block text-sm font-semibold text-(--muted)">Booking status<select v-model="statusFilter" class="mt-[6px] block h-[38px] w-full rounded-sm border border-(--line) bg-white px-[10px] text-sm font-normal text-(--ink) focus:border-(--plum) focus:outline-none"><option v-for="status in statusOptions" :key="status">{{ status }}</option></select></label>
      <label class="block text-sm font-semibold text-(--muted)">Payment<select v-model="paymentFilter" class="mt-[6px] block h-[38px] w-full rounded-sm border border-(--line) bg-white px-[10px] text-sm font-normal text-(--ink) focus:border-(--plum) focus:outline-none"><option>All payments</option><option>Paid</option><option>Partially paid</option><option>Unpaid</option></select></label>
      <label class="block text-sm font-semibold text-(--muted)">Room type<select v-model="roomTypeFilter" class="mt-[6px] block h-[38px] w-full rounded-sm border border-(--line) bg-white px-[10px] text-sm font-normal text-(--ink) focus:border-(--plum) focus:outline-none"><option v-for="type in roomTypeFilterOptions" :key="type">{{ type }}</option></select></label>
    </div>


    <aside v-if="detailsReservation" id="booking-details" class="fixed inset-y-0 right-0 z-[65] flex w-full max-w-[420px] flex-col border-l border-(--line) bg-white text-sm shadow-[-16px_0_40px_rgb(34_24_42/14%)]" aria-labelledby="booking-details-title">
      <header class="flex items-start gap-3 border-b border-(--line) px-5 pt-5 pb-4">
        <div class="min-w-0 flex-1">
          <p class="text-sm text-(--muted) tabular-nums">Booking {{ detailsReservation.confirmationNumber || detailsReservation.id }}</p>
          <h2 id="booking-details-title" ref="detailsHeading" tabindex="-1" class="mt-1 text-xl font-bold text-(--plum) outline-none">{{ detailsReservation.guest }}</h2>
          <p v-if="detailsReservation.additionalGuests?.length" class="mt-0.5 text-(--muted)">With {{ detailsReservation.additionalGuests.join(', ') }}</p>
          <span class="mt-2.5 inline-flex items-center gap-[6px] rounded-sm bg-(--tone-soft) px-[9px] py-[3px] text-sm font-semibold text-(--tone) [&_i]:size-[7px] [&_i]:rounded-full [&_i]:bg-(--tone)" :class="bookingTone[detailsReservation.status] || '[--tone:#6b6373] [--tone-soft:#f1eff3]'"><i aria-hidden="true" />{{ detailsReservation.status }}</span>
        </div>
        <button class="flex size-9 shrink-0 items-center justify-center rounded-sm text-(--muted) hover:bg-(--canvas) hover:text-(--ink)" aria-label="Close booking details" @click="closeDetails"><X :size="18" /></button>
      </header>

      <div class="min-h-0 flex-1 overflow-y-auto px-5 [&_dd]:min-w-0 [&_dd]:break-words [&_dl]:grid [&_dl]:grid-cols-[112px_minmax(0,1fr)] [&_dl]:gap-x-3 [&_dl]:gap-y-2 [&_dt]:text-(--muted) [&_h3]:mb-3 [&_h3]:text-sm [&_h3]:font-semibold [&_section]:border-b [&_section]:border-(--line) [&_section]:py-4 [&_section:last-child]:border-b-0">
        <section>
          <h3>Stay</h3>
          <dl>
            <dt>Arrives</dt><dd>{{ longStayDate(detailsReservation.checkIn) }}<span class="text-(--muted) tabular-nums">, {{ detailsReservation.expectedArrivalTime || detailsReservation.arrivalTime }}</span></dd>
            <dt>Departs</dt><dd>{{ longStayDate(detailsReservation.checkOut) }}<span v-if="departureTime(detailsReservation) !== '—'" class="text-(--muted) tabular-nums">, {{ departureTime(detailsReservation) }}</span></dd>
            <dt>Nights</dt><dd class="tabular-nums">{{ stayNights(detailsReservation) }}</dd>
            <dt>Room</dt><dd><b v-if="roomLabel(detailsReservation)" class="tabular-nums">{{ roomLabel(detailsReservation) }}</b><span v-else class="font-semibold text-[#a8650a]">Not assigned</span>, {{ reservationRoomType(detailsReservation) }}</dd>
            <template v-if="detailsReservation.adults"><dt>Guests</dt><dd>{{ detailsReservation.adults }} {{ detailsReservation.adults === 1 ? 'adult' : 'adults' }}<template v-if="detailsReservation.children">, {{ detailsReservation.children }} {{ detailsReservation.children === 1 ? 'child' : 'children' }}</template></dd></template>
            <template v-if="detailsReservation.mealPlan && detailsReservation.mealPlan !== 'RO'"><dt>Meal plan</dt><dd><b class="mr-[6px] rounded-xs px-1.5 text-xs font-semibold" :class="mealPlanClass(detailsReservation.mealPlan)">{{ detailsReservation.mealPlan }}</b>{{ mealsText(detailsReservation.includedMeals) }}</dd></template>
            <template v-if="detailsReservation.specialRequests"><dt>Requests</dt><dd class="text-[#8a5306]">{{ detailsReservation.specialRequests }}</dd></template>
          </dl>
        </section>

        <section>
          <h3>Guest</h3>
          <dl>
            <template v-if="detailsReservation.guestPhone"><dt>Phone</dt><dd class="tabular-nums"><a class="text-(--plum) hover:underline" :href="`tel:${detailsReservation.guestPhone}`">{{ detailsReservation.guestPhone }}</a></dd></template>
            <template v-if="detailsReservation.guestEmail"><dt>Email</dt><dd><a class="text-(--plum) hover:underline" :href="`mailto:${detailsReservation.guestEmail}`">{{ detailsReservation.guestEmail }}</a></dd></template>
            <template v-if="detailsReservation.nationality"><dt>Nationality</dt><dd>{{ detailsReservation.nationality }}</dd></template>
            <template v-if="detailsReservation.guestAddress"><dt>Address</dt><dd>{{ detailsReservation.guestAddress }}</dd></template>
            <template v-if="detailsReservation.guestType"><dt>Guest type</dt><dd>{{ detailsReservation.guestType }}</dd></template>
            <template v-if="!detailsReservation.guestPhone && !detailsReservation.guestEmail"><dt>Contact</dt><dd class="text-(--muted)">No phone or email on file</dd></template>
          </dl>
        </section>

        <section>
          <h3>Booking</h3>
          <dl>
            <template v-if="detailsReservation.bookingSource"><dt>Received via</dt><dd>{{ detailsReservation.bookingSource }}</dd></template>
            <template v-if="detailsReservation.bookerName"><dt>Booked by</dt><dd>{{ detailsReservation.bookerName }}<span v-if="detailsReservation.bookerPhone" class="text-(--muted) tabular-nums">, {{ detailsReservation.bookerPhone }}</span></dd></template>
            <template v-if="detailsReservation.transportMode"><dt>Transport</dt><dd>{{ detailsReservation.transportMode }}<template v-if="detailsReservation.transportMode === 'Flight' && detailsReservation.flightNumber"> {{ detailsReservation.flightNumber }}<template v-if="detailsReservation.flightOrigin"> from {{ detailsReservation.flightOrigin }}</template></template><template v-else-if="detailsReservation.transportDetails">: {{ detailsReservation.transportDetails }}</template></dd></template>
            <template v-else-if="detailsReservation.flightNumber"><dt>Flight</dt><dd>{{ detailsReservation.flightNumber }}<template v-if="detailsReservation.flightOrigin"> from {{ detailsReservation.flightOrigin }}</template></dd></template>
            <template v-if="detailsReservation.approvedBy"><dt>Accepted</dt><dd>{{ detailsReservation.approvedBy }}<span v-if="detailsReservation.approvedAt" class="text-(--muted) tabular-nums"> on {{ formatHotelDate(detailsReservation.approvedAt, { day: 'numeric', month: 'short', year: 'numeric' }) }}</span></dd></template>
            <template v-if="detailsReservation.billingType && detailsReservation.billingType !== 'Guest'"><dt>Billed to</dt><dd>{{ detailsReservation.billingPerson || detailsReservation.companyName }}</dd></template>
            <template v-if="detailsReservation.groupReference"><dt>Group</dt><dd><button type="button" class="text-(--plum) hover:underline" @click="search = detailsReservation.groupReference!; quickView = 'All'">{{ detailsReservation.groupReference }}</button><span class="text-(--muted)"> · {{ reservations.filter((item) => item.groupReference === detailsReservation!.groupReference).length }} rooms</span></dd></template>
            <dt>Guaranteed</dt><dd>{{ !detailsReservation.paymentGuarantee || detailsReservation.paymentGuarantee === 'Not required' ? 'No' : detailsReservation.paymentGuarantee }}<span v-if="detailsReservation.paymentGuaranteeReference && detailsReservation.paymentGuarantee !== 'Not required'" class="text-(--muted)"> · {{ detailsReservation.paymentGuaranteeReference }}</span></dd>
            <template v-if="detailsReservation.enteredBy"><dt>Entered by</dt><dd>{{ detailsReservation.enteredBy }}</dd></template>
            <template v-if="detailsReservation.status === 'Cancelled'">
              <dt>Cancelled</dt><dd><span v-if="detailsReservation.cancelledAt" class="tabular-nums">{{ formatHotelDate(detailsReservation.cancelledAt, { day: 'numeric', month: 'short', year: 'numeric' }) }}</span><span v-else class="text-(--muted)">Date not recorded</span></dd>
              <dt>Reason</dt><dd>{{ detailsReservation.cancellationReason || 'No reason given' }}</dd>
            </template>
          </dl>
        </section>

        <section>
          <h3>Payment</h3>
          <dl>
            <dt>Total</dt><dd class="font-semibold tabular-nums">{{ peso(reservationTotal(detailsReservation)) }}</dd>
            <template v-if="(detailsReservation.depositRequired || 0) > 0"><dt>Deposit</dt><dd class="tabular-nums">{{ peso(detailsReservation.depositRequired || 0) }} required<span v-if="(detailsReservation.amountPaid || 0) + 0.005 >= (detailsReservation.depositRequired || 0)" class="font-semibold text-[#1f7a55]"> · received</span><span v-else class="font-semibold text-[#a8650a]"> · {{ peso(Math.max(0, (detailsReservation.depositRequired || 0) - (detailsReservation.amountPaid || 0))) }} to collect</span></dd></template>
            <template v-if="detailsReservation.amountPaid"><dt>Paid so far</dt><dd class="tabular-nums">{{ peso(detailsReservation.amountPaid) }}</dd></template>
            <dt>Balance</dt>
            <dd v-if="balanceDue(detailsReservation) > 0.005" class="font-semibold text-[#8f1d31] tabular-nums">{{ peso(balanceDue(detailsReservation)) }} due</dd>
            <dd v-else-if="detailsReservation.status === 'Cancelled' || detailsReservation.status === 'No show'" class="text-(--muted)">Nothing due ({{ detailsReservation.status.toLowerCase() }})</dd>
            <dd v-else class="font-semibold text-[#1f7a55]">Paid</dd>
          </dl>
        </section>

        <!-- Every change since the booking was made: date moves, rate and room changes, cancellations, no-shows, reinstatements. -->
        <section>
          <h3 class="flex items-center gap-[6px]"><History :size="15" aria-hidden="true" /> History</h3>
          <ol v-if="detailsReservation.amendments?.length" class="space-y-3 border-l-2 border-(--line) pl-4">
            <li v-for="(change, index) in [...detailsReservation.amendments].reverse()" :key="index" class="relative">
              <span class="absolute top-[6px] -left-[21px] size-[8px] rounded-full" :class="change.type === 'Cancellation' ? 'bg-[#b4233c]' : 'bg-[#cbbfd6]'" aria-hidden="true" />
              <p class="font-semibold">{{ change.type }}</p>
              <p class="text-(--ink)">{{ change.detail }}</p>
              <p class="mt-0.5 text-xs text-(--muted) tabular-nums">{{ formatHotelDate(change.notedAt, { day: 'numeric', month: 'short', year: 'numeric' }) }} {{ formatHotelTime(change.notedAt, { hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }) }}<template v-if="change.notedBy"> · {{ change.notedBy }}</template></p>
            </li>
          </ol>
          <p v-else class="text-(--muted)">No changes since the booking was made<template v-if="detailsReservation.bookingDate"> on {{ formatDate(detailsReservation.bookingDate) }}</template>.</p>
        </section>
      </div>

      <footer v-if="primaryAction(detailsReservation) || moreActions(detailsReservation).length" class="flex flex-wrap gap-[8px] border-t border-(--line) px-5 py-4">
        <button v-if="primaryAction(detailsReservation)" type="button" class="inline-flex h-[40px] flex-1 items-center justify-center rounded-sm bg-(--plum) px-[14px] text-sm font-semibold whitespace-nowrap text-white hover:bg-[#4a0a66]" @click="runAction(detailsReservation, primaryAction(detailsReservation)!.kind)">{{ primaryAction(detailsReservation)!.label }}</button>
        <button v-for="action in moreActions(detailsReservation)" :key="action.kind" type="button" class="inline-flex h-[36px] items-center justify-center gap-[6px] rounded-sm border bg-white px-[12px] text-sm font-semibold whitespace-nowrap" :class="action.danger ? 'border-[#e7c3ca] text-[#8f1d31] hover:border-[#8f1d31] hover:bg-[#fbe7ea]' : 'border-(--line) text-(--ink) hover:border-[#cbbfd6]'" @click="runAction(detailsReservation, action.kind)"><Ban v-if="action.kind === 'cancel'" :size="14" aria-hidden="true" />{{ action.label }}</button>
      </footer>
    </aside>

    <!-- Bookings: one row each, the next step on the right. -->
    <section v-if="tableRowCount" class="mt-[16px]" :aria-label="quickView === 'All' ? 'All bookings' : quickView">
      <div class="overflow-x-auto rounded-sm border border-(--line) bg-white">
        <table class="w-full min-w-[1080px] border-collapse text-left text-sm">
          <thead class="bg-(--canvas) text-xs font-semibold tracking-[0.02em] text-(--muted) uppercase">
            <tr><th scope="col" class="px-[14px] py-[9px]">Guest</th><th scope="col" class="px-[14px] py-[9px]">Stay</th><th scope="col" class="px-[14px] py-[9px] text-right">Nights</th><th scope="col" class="px-[14px] py-[9px] text-right">Arrives</th><th scope="col" class="px-[14px] py-[9px] text-right">Departs</th><th scope="col" class="px-[14px] py-[9px]">Room</th><th scope="col" class="px-[14px] py-[9px]">Room type</th><th scope="col" class="px-[14px] py-[9px]">Status</th><th scope="col" class="px-[14px] py-[9px] text-right">Payment</th><th scope="col" class="px-[14px] py-[9px] text-right">Actions</th></tr>
          </thead>
          <tbody v-for="group in tableGroups" :key="group.key">
            <tr v-if="group.header" class="border-t border-(--line) bg-(--canvas)"><th colspan="10" scope="colgroup" class="px-[14px] py-[8px] text-left text-sm font-semibold text-(--ink)">{{ group.header }}</th></tr>
            <tr v-for="reservation in group.stays" :key="reservation.id" class="border-t border-(--line) align-top" :class="detailsId === reservation.id ? 'bg-(--plum-soft) shadow-[inset_3px_0_0_var(--plum)]' : 'hover:bg-[#fbfafc]'">
              <td class="max-w-[300px] px-[14px] py-[12px]">
                <!-- Clicking the name opens the booking's details in the sidebar on the right. -->
                <button type="button" class="block max-w-full truncate text-left text-base font-semibold text-(--ink) underline-offset-4 decoration-[#cbbfd6] hover:text-(--plum) hover:underline" :aria-expanded="detailsId === reservation.id" aria-controls="booking-details" @click="openDetails(reservation, $event)">{{ reservation.guest }}</button>
              </td>
              <td class="px-[14px] py-[12px] whitespace-nowrap">
                <p class="font-semibold tabular-nums">{{ shortDate(reservation.checkIn) }} <span class="font-normal text-(--muted)">→</span> {{ shortDate(reservation.checkOut) }}<span v-if="reservation.checkIn === today && reservation.status !== 'In house'" class="ml-[6px] rounded-xs bg-[#e3f1f3] px-[5px] text-xs font-semibold text-[#1d6e78] uppercase">Today</span></p>
              </td>
              <td class="px-[14px] py-[12px] text-right tabular-nums">{{ stayNights(reservation) }}</td>
              <td class="px-[14px] py-[12px] text-right whitespace-nowrap tabular-nums">{{ reservation.expectedArrivalTime || reservation.arrivalTime }}</td>
              <td class="px-[14px] py-[12px] text-right whitespace-nowrap tabular-nums" :class="departureTime(reservation) === '—' ? 'text-(--muted)' : ''">{{ departureTime(reservation) }}</td>
              <!-- Room numbers sit on the right like other numbers; the "Not assigned" text stays on the left. -->
              <td class="px-[14px] py-[12px] whitespace-nowrap" :class="roomLabel(reservation) ? 'text-right' : ''">
                <p v-if="roomLabel(reservation)" class="text-lg leading-tight font-bold tabular-nums">{{ roomLabel(reservation) }}</p>
                <p v-else class="text-sm font-semibold text-[#a8650a]">Not assigned</p>
              </td>
              <td class="px-[14px] py-[12px] whitespace-nowrap">{{ reservationRoomType(reservation) }}</td>
              <td class="px-[14px] py-[12px]"><span class="inline-flex items-center gap-[6px] rounded-sm bg-(--tone-soft) px-[9px] py-[3px] text-sm font-semibold whitespace-nowrap text-(--tone) [&_i]:size-[7px] [&_i]:rounded-full [&_i]:bg-(--tone)" :class="bookingTone[reservation.status] || '[--tone:#6b6373] [--tone-soft:#f1eff3]'"><i aria-hidden="true" />{{ reservation.status }}</span><span v-if="reservation.status === 'Cancelled'" class="mt-[4px] block max-w-[220px] text-xs text-(--muted)"><template v-if="reservation.cancelledAt">{{ formatDate(reservation.cancelledAt) }} · </template>{{ reservation.cancellationReason || 'No reason given' }}</span><span v-if="reservation.status === 'In house' && reservation.checkOut <= today" class="mt-[4px] flex w-fit items-center gap-[4px] rounded-sm bg-[#fbe7ea] px-[7px] py-[1px] text-xs font-semibold whitespace-nowrap text-[#b4233c]"><CircleAlert :size="12" aria-hidden="true" />{{ reservation.checkOut < today ? 'Overdue check-out' : 'Check out today' }}</span></td>
              <!-- The booking total, and under it: Paid, the amount still owed, or a dash when the booking was cancelled or a no-show. -->
              <td class="px-[14px] py-[12px] text-right whitespace-nowrap">
                <p class="font-semibold tabular-nums">{{ peso(reservationTotal(reservation)) }}</p>
                <p v-if="balanceDue(reservation) > 0.005" class="mt-[2px] text-sm font-semibold text-[#8f1d31] tabular-nums">{{ peso(balanceDue(reservation)) }} due</p>
                <p v-else-if="reservation.status === 'Cancelled' || reservation.status === 'No show'" class="mt-[2px] text-sm text-(--muted)">—</p>
                <p v-else class="mt-[2px] text-sm font-semibold text-[#1f7a55]">Paid</p>
              </td>
              <!-- The booking's next step, and a menu with everything else it allows. -->
              <td class="px-[14px] py-[10px] text-right">
                <div class="inline-flex items-center gap-[4px]">
                  <button v-if="primaryAction(reservation)" type="button" class="inline-flex min-h-[34px] items-center rounded-sm border border-(--line) bg-white px-[12px] text-sm font-semibold whitespace-nowrap text-(--plum) hover:border-(--plum) hover:bg-(--plum-soft)" @click="runAction(reservation, primaryAction(reservation)!.kind)">{{ primaryAction(reservation)!.label }}</button>
                  <div v-if="moreActions(reservation).length" class="relative" data-row-menu>
                    <button type="button" class="flex size-[34px] items-center justify-center rounded-sm text-(--muted) hover:bg-(--canvas) hover:text-(--ink)" :aria-expanded="openMenu === reservation.id" aria-haspopup="menu" :aria-label="`More actions for ${reservation.guest}`" @click="toggleMenu(reservation.id, $event)"><Ellipsis :size="18" /></button>
                    <div v-if="openMenu === reservation.id" role="menu" class="fixed z-[60] min-w-[200px] rounded-sm border border-(--line) bg-white py-[4px] text-left shadow-[0_12px_30px_rgb(31_23_38/14%)]" :style="{ top: `${menuPosition.top}px`, right: `${menuPosition.right}px`, transform: menuPosition.openUp ? 'translateY(-100%)' : undefined }">
                      <button v-for="action in moreActions(reservation)" :key="action.kind" type="button" role="menuitem" class="block w-full px-[14px] py-[8px] text-left text-sm whitespace-nowrap hover:bg-(--canvas)" :class="action.danger ? 'text-[#8f1d31]' : 'text-(--ink)'" @click="runAction(reservation, action.kind)">{{ action.label }}</button>
                    </div>
                  </div>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
    <div v-if="!shownReservations.length" class="mt-[16px] rounded-sm border border-dashed border-(--line) bg-white p-[40px_16px] text-center text-sm text-(--muted)">
      <p>{{ !reservations.length ? 'No reservations yet.' : quickView !== 'All' && !activeFilterCount && !search ? `No bookings in ${quickView.toLowerCase()}.` : 'No bookings match your search and filters.' }}</p>
      <button v-if="reservations.length && (activeFilterCount || search || quickView !== 'All')" class="mt-[10px] rounded-sm bg-(--plum) px-[14px] py-[8px] text-white" @click="clearFilters">Show all bookings</button>
      <button v-else-if="!reservations.length" class="mt-[10px] rounded-sm bg-(--plum) px-[14px] py-[8px] text-white" @click="openWizard">New reservation</button>
    </div>

    <!-- Take payment -->
    <div v-if="paymentTarget" class="fixed inset-0 z-[80] flex items-center justify-center bg-[#22182a]/40 p-[16px]" @click.self="paymentTarget = null">
      <form class="w-[min(100%,460px)] rounded-[10px] bg-white p-[22px] shadow-[0_24px_60px_rgb(31_23_38/22%)]" role="dialog" aria-modal="true" aria-labelledby="take-payment-title" @submit.prevent="savePayment">
        <p class="text-sm text-(--muted)">{{ paymentTarget.id }} · {{ paymentTarget.guest }}</p>
        <h2 id="take-payment-title" class="mt-[2px] font-serif text-2xl">Take payment</h2>
        <p class="mt-[6px] text-sm text-(--muted)">Still owed: <strong class="text-(--ink) tabular-nums">{{ money(balanceDue(paymentTarget)) }}</strong> of {{ money(reservationTotal(paymentTarget)) }}</p>
        <div class="mt-[14px] grid gap-[12px] sm:grid-cols-2">
          <label class="block text-sm font-semibold text-(--muted)">Amount (₱)<input v-model.number="paymentDraft.amount" type="number" min="0.01" step="0.01" :max="balanceDue(paymentTarget)" class="mt-[6px] block h-[40px] w-full rounded-sm border border-(--line) px-[10px] text-sm font-normal text-(--ink) tabular-nums focus:border-(--plum) focus:outline-none" /></label>
          <label class="block text-sm font-semibold text-(--muted)">Method<select v-model="paymentDraft.method" class="mt-[6px] block h-[40px] w-full rounded-sm border border-(--line) bg-white px-[10px] text-sm font-normal text-(--ink) focus:border-(--plum) focus:outline-none"><option value="">Choose</option><option v-for="method in paymentMethods" :key="method">{{ method }}</option></select></label>
          <label class="block text-sm font-semibold text-(--muted) sm:col-span-2">Reference (optional)<input v-model="paymentDraft.reference" class="mt-[6px] block h-[40px] w-full rounded-sm border border-(--line) px-[10px] text-sm font-normal text-(--ink) focus:border-(--plum) focus:outline-none" placeholder="Card approval or transfer number" /></label>
        </div>
        <p v-if="paymentError" role="alert" class="mt-[10px] text-sm text-[#8f1d31]">{{ paymentError }}</p>
        <div class="mt-[18px] flex justify-end gap-[8px]"><button type="button" class="h-[40px] rounded-sm border border-(--line) px-[14px] text-sm hover:bg-(--canvas)" @click="paymentTarget = null">Cancel</button><button type="submit" class="inline-flex h-[40px] items-center gap-[6px] rounded-sm bg-(--plum) px-[16px] text-sm font-semibold text-white hover:bg-[#4a0a66] disabled:opacity-60" :disabled="paymentSaving"><LoaderCircle v-if="paymentSaving" :size="15" class="animate-spin" /><Check v-else :size="15" /> Record payment</button></div>
      </form>
    </div>

    <!-- Cancel booking -->
    <div v-if="cancelTarget" class="fixed inset-0 z-[80] flex items-center justify-center bg-[#22182a]/40 p-[16px]" @click.self="cancelTarget = null">
      <form class="w-[min(100%,460px)] rounded-[10px] bg-white p-[22px] shadow-[0_24px_60px_rgb(31_23_38/22%)]" role="dialog" aria-modal="true" aria-labelledby="cancel-booking-title" @submit.prevent="confirmCancel">
        <p class="text-sm text-(--muted)">{{ cancelTarget.id }} · {{ shortDate(cancelTarget.checkIn) }} → {{ shortDate(cancelTarget.checkOut) }}</p>
        <h2 id="cancel-booking-title" class="mt-[2px] font-serif text-2xl">Cancel {{ cancelTarget.guest }}’s booking?</h2>
        <p v-if="cancelTarget.status === 'Waitlisted'" class="mt-[6px] text-sm text-(--muted)">The request comes off the waitlist. It never held a room, so no fee is charged. It stays in the cancellation history.</p>
        <p v-else class="mt-[6px] text-sm text-(--muted)">The room is released. If the booking is guaranteed and inside the cancellation deadline, the policy fee is posted automatically. You can reinstate it from the cancellation history while its dates are still ahead.</p>
        <label class="mt-[14px] block text-sm font-semibold text-(--muted)">Reason<select v-model="cancelReason" class="mt-[6px] block h-[40px] w-full rounded-sm border border-(--line) bg-white px-[10px] text-sm font-normal text-(--ink) focus:border-(--plum) focus:outline-none"><option value="">Choose a reason</option><option value="Guest request">Guest request</option><option value="No-show">No-show</option><option value="Payment failure">Payment failure</option><option value="Duplicate reservation">Duplicate reservation</option><option value="Invalid reservation">Invalid reservation</option><option value="Hotel operational issue">Hotel operational issue</option></select></label><label class="mt-[10px] block text-sm font-semibold text-(--muted)">Note (optional)<input v-model="cancelNote" class="mt-[6px] block h-[40px] w-full rounded-sm border border-(--line) px-[10px] text-sm font-normal text-(--ink) focus:border-(--plum) focus:outline-none" placeholder="Anything the next shift should know" /></label>
        <p v-if="cancelError" role="alert" class="mt-[10px] text-sm text-[#8f1d31]">{{ cancelError }}</p>
        <div class="mt-[18px] flex justify-end gap-[8px]"><button type="button" class="h-[40px] rounded-sm border border-(--line) px-[14px] text-sm hover:bg-(--canvas)" @click="cancelTarget = null">Keep booking</button><button type="submit" class="inline-flex h-[40px] items-center gap-[6px] rounded-sm bg-[#8f1d31] px-[16px] text-sm font-semibold text-white hover:bg-[#a3243a] disabled:opacity-60" :disabled="cancelSaving"><LoaderCircle v-if="cancelSaving" :size="15" class="animate-spin" /><Ban v-else :size="15" /> Cancel booking</button></div>
      </form>
    </div>

    <!-- Confirm, waitlist, no-show, reinstate -->
    <div v-if="statusAction" class="fixed inset-0 z-[80] flex items-center justify-center bg-[#22182a]/40 p-[16px]" @click.self="statusAction = null">
      <form class="w-[min(100%,460px)] rounded-[10px] bg-white p-[22px] shadow-[0_24px_60px_rgb(31_23_38/22%)]" role="dialog" aria-modal="true" aria-labelledby="status-action-title" @submit.prevent="confirmStatusAction">
        <p class="text-sm text-(--muted)">{{ statusAction.target.id }} · {{ shortDate(statusAction.target.checkIn) }} → {{ shortDate(statusAction.target.checkOut) }} · {{ reservationRoomType(statusAction.target) }}</p>
        <h2 id="status-action-title" class="mt-[2px] font-serif text-2xl">{{ STATUS_ACTION_COPY[statusAction.kind].title.replace('{guest}', statusAction.target.guest) }}</h2>
        <p class="mt-[6px] text-sm text-(--muted)">{{ STATUS_ACTION_COPY[statusAction.kind].body }}</p>
        <p v-if="statusAction.kind === 'reinstate' && statusAction.target.cancellationReason" class="mt-[10px] rounded-sm bg-(--canvas) px-[12px] py-[8px] text-sm">Cancelled for: {{ statusAction.target.cancellationReason }}</p>
        <p v-if="statusActionError" role="alert" class="mt-[10px] text-sm text-[#8f1d31]">{{ statusActionError }}</p>
        <div class="mt-[18px] flex justify-end gap-[8px]"><button type="button" class="h-[40px] rounded-sm border border-(--line) px-[14px] text-sm hover:bg-(--canvas)" @click="statusAction = null">Go back</button><button type="submit" class="inline-flex h-[40px] items-center gap-[6px] rounded-sm px-[16px] text-sm font-semibold text-white disabled:opacity-60" :class="statusAction.kind === 'noShow' ? 'bg-[#8f1d31] hover:bg-[#a3243a]' : 'bg-(--plum) hover:bg-[#4a0a66]'" :disabled="statusActionSaving"><LoaderCircle v-if="statusActionSaving" :size="15" class="animate-spin" /><Check v-else :size="15" /> {{ STATUS_ACTION_COPY[statusAction.kind].button }}</button></div>
      </form>
    </div>

    <!-- Modify booking -->
    <div v-if="modifyTarget" class="fixed inset-0 z-[80] flex items-center justify-center overflow-y-auto bg-[#22182a]/40 p-[16px]" @click.self="modifyTarget = null">
      <form class="my-auto w-[min(100%,560px)] rounded-[10px] bg-white p-[22px] shadow-[0_24px_60px_rgb(31_23_38/22%)]" role="dialog" aria-modal="true" aria-labelledby="modify-booking-title" @submit.prevent="saveModify">
        <p class="text-sm text-(--muted)">{{ modifyTarget.id }} · {{ reservationRoomType(modifyTarget) }}<template v-if="roomLabel(modifyTarget)"> · Room {{ roomLabel(modifyTarget) }}</template></p>
        <h2 id="modify-booking-title" class="mt-[2px] font-serif text-2xl">Modify {{ modifyTarget.guest }}’s booking</h2>
        <p class="mt-[6px] text-sm text-(--muted)">New dates are checked against availability. The nightly rate stays as booked; every change is written to the booking history.</p>
        <fieldset class="mt-[14px] grid gap-[12px] sm:grid-cols-3">
          <legend class="sr-only">Stay</legend>
          <label class="block text-sm font-semibold text-(--muted)">Check-in<input v-model="modifyDraft.checkIn" type="date" :disabled="modifyTarget.status === 'Waitlisted'" class="mt-[6px] block h-[40px] w-full rounded-sm border border-(--line) px-[10px] text-sm font-normal text-(--ink) focus:border-(--plum) focus:outline-none disabled:bg-(--canvas)" /></label>
          <label class="block text-sm font-semibold text-(--muted)">Check-out<input v-model="modifyDraft.checkOut" type="date" :min="modifyDraft.checkIn" :disabled="modifyTarget.status === 'Waitlisted'" class="mt-[6px] block h-[40px] w-full rounded-sm border border-(--line) px-[10px] text-sm font-normal text-(--ink) focus:border-(--plum) focus:outline-none disabled:bg-(--canvas)" /></label>
          <label class="block text-sm font-semibold text-(--muted)">Arrival time<input v-model="modifyDraft.arrivalTime" type="time" class="mt-[6px] block h-[40px] w-full rounded-sm border border-(--line) px-[10px] text-sm font-normal text-(--ink) focus:border-(--plum) focus:outline-none" /></label>
          <p v-if="modifyTarget.status === 'Waitlisted'" class="text-xs text-(--muted) sm:col-span-3">A waitlisted request keeps its dates. Remove it and add a new request to change them.</p>
          <label class="block text-sm font-semibold text-(--muted)">Adults<input v-model.number="modifyDraft.adults" type="number" min="1" max="10" class="mt-[6px] block h-[40px] w-full rounded-sm border border-(--line) px-[10px] text-sm font-normal text-(--ink) tabular-nums focus:border-(--plum) focus:outline-none" /></label>
          <label class="block text-sm font-semibold text-(--muted)">Children<input v-model.number="modifyDraft.children" type="number" min="0" max="10" class="mt-[6px] block h-[40px] w-full rounded-sm border border-(--line) px-[10px] text-sm font-normal text-(--ink) tabular-nums focus:border-(--plum) focus:outline-none" /></label>
        </fieldset>
        <fieldset class="mt-[14px] grid gap-[12px] sm:grid-cols-2">
          <legend class="sr-only">Guest contact</legend>
          <label class="block text-sm font-semibold text-(--muted)">Cellphone<input v-model="modifyDraft.phone" type="tel" class="mt-[6px] block h-[40px] w-full rounded-sm border border-(--line) px-[10px] text-sm font-normal text-(--ink) focus:border-(--plum) focus:outline-none" /></label>
          <label class="block text-sm font-semibold text-(--muted)">Email<input v-model="modifyDraft.email" type="email" class="mt-[6px] block h-[40px] w-full rounded-sm border border-(--line) px-[10px] text-sm font-normal text-(--ink) focus:border-(--plum) focus:outline-none" /></label>
          <label class="block text-sm font-semibold text-(--muted) sm:col-span-2">Special requests<textarea v-model="modifyDraft.specialRequests" rows="2" maxlength="1000" class="mt-[6px] block w-full rounded-sm border border-(--line) px-[10px] py-[8px] text-sm font-normal text-(--ink) focus:border-(--plum) focus:outline-none" /></label>
        </fieldset>
        <fieldset class="mt-[14px] grid gap-[12px] sm:grid-cols-2">
          <legend class="sr-only">Payment guarantee</legend>
          <label class="block text-sm font-semibold text-(--muted)">Payment guarantee<select v-model="modifyDraft.paymentGuarantee" class="mt-[6px] block h-[40px] w-full rounded-sm border border-(--line) bg-white px-[10px] text-sm font-normal text-(--ink) focus:border-(--plum) focus:outline-none"><option v-for="option in PAYMENT_GUARANTEES" :key="option">{{ option }}</option></select></label>
          <label v-if="modifyDraft.paymentGuarantee !== 'Not required'" class="block text-sm font-semibold text-(--muted)">Guarantee reference<input v-model="modifyDraft.guaranteeReference" maxlength="100" class="mt-[6px] block h-[40px] w-full rounded-sm border border-(--line) px-[10px] text-sm font-normal text-(--ink) focus:border-(--plum) focus:outline-none" placeholder="Card approval or deposit receipt" /></label>
        </fieldset>
        <p v-if="modifyError" role="alert" class="mt-[10px] text-sm text-[#8f1d31]">{{ modifyError }}</p>
        <div class="mt-[18px] flex justify-end gap-[8px]"><button type="button" class="h-[40px] rounded-sm border border-(--line) px-[14px] text-sm hover:bg-(--canvas)" @click="modifyTarget = null">Discard</button><button type="submit" class="inline-flex h-[40px] items-center gap-[6px] rounded-sm bg-(--plum) px-[16px] text-sm font-semibold text-white hover:bg-[#4a0a66] disabled:opacity-60" :disabled="modifySaving"><LoaderCircle v-if="modifySaving" :size="15" class="animate-spin" /><Check v-else :size="15" /> Save changes</button></div>
      </form>
    </div>

    <!-- Room availability search -->
    <div v-if="showAvailability" class="fixed inset-0 z-[80] flex items-center justify-center overflow-y-auto bg-[#22182a]/40 p-[16px]" @click.self="showAvailability = false">
      <section class="my-auto w-[min(100%,640px)] rounded-[10px] bg-white p-[22px] shadow-[0_24px_60px_rgb(31_23_38/22%)]" role="dialog" aria-modal="true" aria-labelledby="availability-title">
        <div class="flex items-start justify-between gap-4">
          <div>
            <h2 id="availability-title" class="font-serif text-2xl">Room availability</h2>
            <p class="mt-[4px] text-sm text-(--muted)">Rooms of each type still free for every night of the stay.</p>
          </div>
          <button type="button" class="rounded-sm p-[6px] text-(--muted) hover:bg-(--plum-soft) hover:text-(--plum)" aria-label="Close availability" @click="showAvailability = false"><X :size="18" /></button>
        </div>
        <form class="mt-[14px] flex flex-wrap items-end gap-[10px]" @submit.prevent="searchAvailability">
          <label class="block text-sm font-semibold text-(--muted)">Check-in<input v-model="availabilityDates.checkIn" type="date" :min="today" class="mt-[6px] block h-[40px] rounded-sm border border-(--line) px-[10px] text-sm font-normal text-(--ink) focus:border-(--plum) focus:outline-none" @change="availabilityDates.checkOut <= availabilityDates.checkIn && (availabilityDates.checkOut = nextDay(availabilityDates.checkIn))" /></label>
          <label class="block text-sm font-semibold text-(--muted)">Check-out<input v-model="availabilityDates.checkOut" type="date" :min="nextDay(availabilityDates.checkIn || today)" class="mt-[6px] block h-[40px] rounded-sm border border-(--line) px-[10px] text-sm font-normal text-(--ink) focus:border-(--plum) focus:outline-none" /></label>
          <button type="submit" class="inline-flex h-[40px] items-center gap-[6px] rounded-sm bg-(--plum) px-[16px] text-sm font-semibold text-white hover:bg-[#4a0a66] disabled:opacity-60" :disabled="availabilityLoading"><LoaderCircle v-if="availabilityLoading" :size="15" class="animate-spin" /><Search v-else :size="15" /> Search</button>
          <span v-if="availabilityNights" class="pb-[10px] text-sm text-(--muted) tabular-nums">{{ availabilityNights }} night{{ availabilityNights === 1 ? '' : 's' }}</span>
        </form>
        <p v-if="availabilityError" role="alert" class="mt-[10px] text-sm text-[#8f1d31]">{{ availabilityError }}</p>
        <div v-if="availabilityResults" class="mt-[16px] overflow-x-auto rounded-sm border border-(--line)">
          <table class="w-full border-collapse text-left text-sm">
            <thead class="bg-(--canvas) text-xs font-semibold tracking-[0.02em] text-(--muted) uppercase">
              <tr><th scope="col" class="px-[12px] py-[8px]">Room type</th><th scope="col" class="px-[12px] py-[8px] text-right">Free</th><th scope="col" class="px-[12px] py-[8px] text-right">From</th><th scope="col" class="px-[12px] py-[8px]"><span class="sr-only">Book</span></th></tr>
            </thead>
            <tbody>
              <tr v-for="row in availabilityResults" :key="row.room_type_id" class="border-t border-(--line) align-top">
                <td class="px-[12px] py-[10px]"><p class="font-semibold">{{ row.room_type }}</p><p v-if="row.free_rooms.length" class="mt-[2px] text-xs text-(--muted) tabular-nums">Rooms {{ row.free_rooms.join(', ') }}</p><p v-if="roomCatalog[row.room_type]" class="mt-[2px] text-xs text-(--muted)">Up to {{ roomCatalog[row.room_type]!.capacity }} guests</p></td>
                <td class="px-[12px] py-[10px] text-right font-semibold tabular-nums" :class="row.unsold ? 'text-[#1f7a55]' : 'text-[#8f1d31]'">{{ row.unsold || 'Full' }}</td>
                <td class="px-[12px] py-[10px] text-right whitespace-nowrap tabular-nums">{{ roomCatalog[row.room_type]?.rate ? `${peso(roomCatalog[row.room_type]!.rate)} / night` : '—' }}</td>
                <td class="px-[12px] py-[8px] text-right"><button type="button" class="inline-flex min-h-[32px] items-center rounded-sm border px-[10px] text-sm font-semibold whitespace-nowrap" :class="row.unsold ? 'border-(--plum) text-(--plum) hover:bg-(--plum-soft)' : 'border-(--line) text-(--muted) hover:border-[#cbbfd6] hover:text-(--ink)'" @click="bookFromAvailability(row)">{{ row.unsold ? 'Book' : 'Waitlist' }}</button></td>
              </tr>
              <tr v-if="!availabilityResults.length"><td colspan="4" class="px-[12px] py-[20px] text-center text-(--muted)">No active room types. Add them in Admin → Room types.</td></tr>
            </tbody>
          </table>
        </div>
      </section>
    </div>

    <div v-if="showScreeningManager" class="fixed inset-0 z-[80] flex items-center justify-center overflow-y-auto bg-[#22182a]/40 p-3 sm:p-6" @click.self="showScreeningManager = false">
      <section class="my-auto flex max-h-[92vh] w-full max-w-[680px] flex-col overflow-hidden rounded-[10px] bg-white shadow-[0_24px_60px_rgb(31_23_38_/_22%)]" role="dialog" aria-modal="true" aria-label="Guest screening list">
        <header class="flex items-start justify-between gap-4 border-b border-[#e6e0eb] px-6 py-5 sm:px-8">
          <div>
            <p class="text-sm text-[#675e70]">Front office · Staff review</p>
            <h2 class="mt-1 font-serif text-2xl font-normal text-[#22182a]">Guest screening list</h2>
          </div>
          <button type="button" class="rounded-sm p-[6px] text-[#675e70] hover:bg-[#f1e9f5] hover:text-[#35004b]" aria-label="Close screening list" @click="showScreeningManager = false"><X :size="18" /></button>
        </header>
        <div class="space-y-7 overflow-y-auto px-6 py-6 sm:px-8">
          <p class="border-l-2 border-[#d9cbe3] pl-3 text-sm leading-[1.6] text-[#5e5669]">Add only verified, documented incidents and keep references concise. Name matches require identity verification and supervisor review; a shared name alone is not a basis to deny a stay. This prototype keeps list entries in memory while the app is open.</p>
          <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="addScreeningRecord">
            <label class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Guest full name *</span><input v-model="screeningDraft.fullName" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[12px] text-sm text-[#22182a] placeholder:text-[#a097a8] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" autocomplete="off" required /></label>
            <label class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Verified reason *</span><select v-model="screeningDraft.reason" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[12px] text-sm text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none"><option>Unpaid bill / skipped payment</option><option>Verified criminal / legal record</option><option>Documented safety incident</option><option>Other verified concern</option></select></label>
            <label class="block min-w-0 sm:col-span-2"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Incident / case reference</span><input v-model="screeningDraft.reference" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[12px] text-sm text-[#22182a] placeholder:text-[#a097a8] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" placeholder="Reference only; avoid unnecessary personal details" /></label>
            <p v-if="screeningFormError" class="text-sm text-[#a25454] sm:col-span-2">{{ screeningFormError }}</p>
            <div class="flex justify-end sm:col-span-2"><button type="submit" class="inline-flex h-[40px] items-center justify-center rounded-sm bg-[#35004b] px-[18px] text-sm font-semibold text-white hover:bg-[#4a0a66] in-data-shell:bg-[#35004b] in-data-shell:text-white in-data-shell:hover:bg-[#4a0a66]">Add to screening list</button></div>
          </form>
          <section>
            <div class="flex items-baseline justify-between border-b border-[#e6e0eb] pb-2"><h3 class="font-serif text-lg font-normal text-[#22182a]">Current entries</h3><span class="text-sm text-[#675e70]">{{ guestScreeningList.length }} record(s)</span></div>
            <div v-if="guestScreeningList.length" class="divide-y divide-[#f0ebf3]">
              <div v-for="record in guestScreeningList" :key="record.id" class="flex items-start justify-between gap-4 py-3"><div class="min-w-0"><p class="text-sm font-medium text-[#22182a]">{{ record.fullName }}</p><p class="mt-[2px] text-sm text-[#5e5669]">{{ record.reason }}<span v-if="record.reference"> · {{ record.reference }}</span></p><p class="mt-[2px] text-xs text-[#8a8294]">Added {{ formatDate(record.addedAt) }}</p></div><button type="button" class="shrink-0 text-sm font-medium text-[#a25454] hover:underline" @click="removeScreeningRecord(record.id)">Remove</button></div>
            </div>
            <p v-else class="py-8 text-center text-sm text-[#8a8294]">No entries yet. The guest name check will compare against records added here.</p>
          </section>
        </div>
      </section>
    </div>

    <div v-if="showWizard" class="fixed inset-0 z-[70] flex items-center justify-center  bg-[#22182a]/40 p-3 sm:p-6" @click.self="showWizard = false">
      <section class="my-auto flex h-[min(90vh,840px)] w-full max-w-[1180px] flex-col overflow-hidden rounded-[10px] bg-white shadow-[0_24px_60px_rgb(31_23_38_/_22%)]" role="dialog" aria-modal="true" aria-labelledby="new-reservation-title">
        <header class="flex items-center justify-between gap-4 border-b border-[#e6e0eb] px-6 py-4 sm:px-8">
          <div class="flex items-baseline gap-4">
            <h2 id="new-reservation-title" class="font-serif text-2xl font-normal text-[#22182a]">{{ groupWizard ? 'New group reservation' : 'New reservation' }}</h2>
            <span class="hidden text-sm text-[#675e70] sm:inline">Front office</span>
          </div>
          <button type="button" class="rounded-sm p-[6px] text-[#675e70] hover:bg-[#f1e9f5] hover:text-[#35004b]" aria-label="Close reservation form" @click="showWizard = false"><X :size="18" /></button>
        </header>

        <!-- Step bar: click a done step to go back, or a later one to jump ahead once the steps before it are complete. -->
        <nav class="flex shrink-0 gap-1 overflow-x-auto border-b border-[#e6e0eb] bg-[#faf8fb] px-4 py-2 sm:px-6" aria-label="Reservation steps">
          <button v-for="(item, index) in steps" :key="item.label" type="button" class="group/step flex min-w-max flex-1 items-center gap-[10px] rounded-sm px-[10px] py-[8px] text-left hover:bg-white" :data-state="step === index ? 'active' : step > index ? 'done' : undefined" :class="step === index ? 'bg-white shadow-[0_1px_2px_rgb(31_23_38/8%)]' : ''" :aria-current="step === index ? 'step' : undefined" @click="goToStep(index)">
            <span class="flex size-[28px] flex-none items-center justify-center rounded-full border font-serif text-sm tabular-nums border-[#e6e0eb] bg-white text-[#8a8294] group-data-[state=active]/step:border-[#35004b] group-data-[state=active]/step:text-[#35004b] group-data-[state=done]/step:border-[#35004b] group-data-[state=done]/step:bg-[#35004b] group-data-[state=done]/step:text-white"><Check v-if="step > index" :size="14" /><template v-else>{{ index + 1 }}</template></span>
            <span class="min-w-0"><span class="block text-sm font-semibold text-[#675e70] group-data-[state=active]/step:text-[#35004b] group-data-[state=done]/step:text-[#22182a]">{{ item.label }}</span><span class="block text-xs text-[#8a8294]">{{ item.hint }}</span></span>
          </button>
        </nav>

        <div class="grid min-h-0 flex-1 lg:grid-cols-[minmax(0,1fr)_300px]">
          <div class="flex min-h-0 flex-col">
            <div class="min-h-0 flex-1 overflow-y-auto px-6 pt-2 pb-6 sm:px-10 sm:pb-8">
              <template v-if="step === 0">
                <section class="grid gap-x-10 gap-y-5 py-6 md:grid-cols-[170px_minmax(0,1fr)]">
                  <div><h3 class="text-base font-semibold text-[#22182a]">Guest</h3><p class="mt-1 text-sm leading-[1.55] text-[#675e70]">Contact and identity details for the primary guest.</p></div>
                  <div class="grid gap-x-4 gap-y-4 sm:grid-cols-2">
                    <label class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Title</span><select v-model="form.title" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[12px] text-sm text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none"><option value="">None</option><option>Mr.</option><option>Ms.</option><option>Mrs.</option><option>Dr.</option><option>Engr.</option><option>Atty.</option></select></label>
                    <label class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">First name *</span><input v-model="form.firstName" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[12px] text-sm text-[#22182a] placeholder:text-[#a097a8] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" autocomplete="given-name" required /></label>
                    <label class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Middle name</span><input v-model="form.middleName" autocomplete="additional-name" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[12px] text-sm text-[#22182a] placeholder:text-[#a097a8] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" /></label>
                    <label class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Last name *</span><input v-model="form.lastName" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[12px] text-sm text-[#22182a] placeholder:text-[#a097a8] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" autocomplete="family-name" required /></label>
                    <label class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Nationality *</span><input v-model="form.nationality" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[12px] text-sm text-[#22182a] placeholder:text-[#a097a8] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" autocomplete="country-name" required /></label>
                    <label class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Phone number *</span><input v-model="form.phone" type="tel" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[12px] text-sm text-[#22182a] placeholder:text-[#a097a8] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" autocomplete="tel" required /></label>
                    <label class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Email address</span><input v-model="form.email" type="email" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[12px] text-sm text-[#22182a] placeholder:text-[#a097a8] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" autocomplete="email" /></label>
                    <label class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Landline</span><input v-model="form.landline" type="tel" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[12px] text-sm text-[#22182a] placeholder:text-[#a097a8] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" autocomplete="tel" /></label>
                    <label class="block min-w-0 sm:col-span-2"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Home address</span><input v-model="form.homeAddress" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[12px] text-sm text-[#22182a] placeholder:text-[#a097a8] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" autocomplete="street-address" /></label>
                  </div>
                </section>

                <section class="grid gap-x-10 gap-y-4 border-t border-[#e6e0eb] py-6 md:grid-cols-[170px_minmax(0,1fr)]">
                  <div><h3 class="text-base font-semibold text-[#22182a]">Company and residence</h3><p class="mt-1 text-sm leading-[1.55] text-[#675e70]">Only needed when the stay is billed to a company or the guest is from abroad.</p></div>
                  <div class="space-y-3">
                    <button type="button" class="flex w-full items-center justify-between gap-2 rounded-sm border border-[#e6e0eb] bg-white px-4 py-3 text-left text-sm font-medium text-[#22182a] hover:border-[#c9bdd3]" :aria-expanded="showCompanyInformation" aria-controls="reservation-company-information" @click="showCompanyInformation = !showCompanyInformation">
                      <span>Guest has a company</span><ChevronDown :size="16" class="text-[#675e70] transition-transform" :class="showCompanyInformation ? 'rotate-180' : ''" />
                    </button>
                    <div v-if="showCompanyInformation" id="reservation-company-information" class="grid gap-x-4 gap-y-4 rounded-sm border border-[#e6e0eb] bg-[#faf8fb] p-4 sm:grid-cols-2">
                      <label class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Company name</span><input v-model="form.companyName" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[12px] text-sm text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" autocomplete="organization" /></label>
                      <label class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Company address</span><input v-model="form.companyAddress" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[12px] text-sm text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" autocomplete="organization-street-address" /></label>
                    </div>
                    <label class="flex items-center gap-3 rounded-sm border border-[#e6e0eb] bg-white px-4 py-3 text-sm font-medium text-[#22182a]"><input v-model="form.isForeignGuest" type="checkbox" class="size-[16px] accent-[#35004b]" /> Foreign guest</label>
                    <div v-if="form.isForeignGuest" class="grid gap-x-4 gap-y-4 rounded-sm border border-[#e6e0eb] bg-[#faf8fb] p-4 sm:grid-cols-2">
                      <label class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Country of origin *</span><input v-model="form.countryOfOrigin" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[12px] text-sm text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" autocomplete="country-name" /></label>
                      <label class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Passport number *</span><input v-model="form.passportNumber" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[12px] text-sm text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" autocomplete="off" /></label>
                      <label class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Passport issued at *</span><input v-model="form.passportIssuedAt" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[12px] text-sm text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" /></label>
                      <label class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Next destination *</span><input v-model="form.nextDestination" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[12px] text-sm text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" /></label>
                    </div>
                  </div>
                </section>

                <section class="grid gap-x-10 gap-y-4 border-t border-[#e6e0eb] py-6 md:grid-cols-[170px_minmax(0,1fr)]">
                  <div><h3 class="text-base font-semibold text-[#22182a]">Party</h3><p class="mt-1 text-sm leading-[1.55] text-[#675e70]">Everyone who will stay in the room.</p></div>
                  <div class="grid gap-x-4 gap-y-4 sm:grid-cols-3">
                    <label class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Adults *</span><input v-model.number="form.adults" type="number" min="1" max="20" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[12px] text-sm text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" /></label>
                    <label class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Children</span><input v-model.number="form.children" type="number" min="0" max="20" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[12px] text-sm text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" /></label>
                    <label class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Infants</span><input v-model.number="form.infants" type="number" min="0" max="20" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[12px] text-sm text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" /></label>
                  </div>
                </section>

                <section class="grid gap-x-10 gap-y-4 border-t border-[#e6e0eb] py-6 md:grid-cols-[170px_minmax(0,1fr)]">
                  <div><h3 class="text-base font-semibold text-[#22182a]">Additional guests</h3><p class="mt-1 text-sm leading-[1.55] text-[#675e70]">Names of other people staying with the primary guest.</p></div>
                  <div class="space-y-3">
                    <div v-for="(_, index) in form.additionalGuests" :key="index" class="flex items-end gap-2"><label class="block min-w-0 flex-1"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Guest {{ index + 2 }} name</span><input v-model="form.additionalGuests[index]" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[12px] text-sm text-[#22182a] placeholder:text-[#a097a8] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" :aria-label="`Guest ${index + 2} name`" placeholder="Full name" /></label><button type="button" class="h-[40px] rounded-sm px-[10px] text-sm font-medium text-[#a25454] hover:bg-[#fff6f3]" :aria-label="`Remove guest ${index + 2}`" @click="removeAdditionalGuest(index)">Remove</button></div>
                    <button type="button" class="inline-flex h-[40px] items-center gap-[8px] rounded-sm border border-[#e6e0eb] bg-white px-[14px] text-sm font-medium text-[#4a4155] hover:bg-[#f7f5f9]" @click="addAdditionalGuest"><UsersRound :size="15" /> Add guest</button>
                  </div>
                </section>

                <section class="grid gap-x-10 gap-y-4 border-t border-[#e6e0eb] py-6 md:grid-cols-[170px_minmax(0,1fr)]" aria-label="Guest name screening">
                  <div><h3 class="text-base font-semibold text-[#22182a]">Screening check *</h3><p class="mt-1 text-sm leading-[1.55] text-[#675e70]">Check every named guest against the in-app list before continuing.</p></div>
                  <div>
                    <div class="flex flex-wrap items-center justify-between gap-3">
                      <p class="text-sm text-[#675e70]">
                        <span v-if="screeningFormError" class="text-[#a25454]">{{ screeningFormError }}</span>
                        <span v-else-if="guestScreeningChecked && !guestScreeningMatches.length" class="flex items-center gap-2 font-medium text-[#2f6b44]"><Check :size="15" /> No exact-name matches.</span>
                        <span v-else-if="guestScreeningChecked && guestScreeningMatches.length" class="font-medium text-[#6e4c17]">Possible match. Verify before deciding.</span>
                        <span v-else>Not checked yet.</span>
                      </p>
                      <button type="button" class="inline-flex h-[40px] items-center gap-[8px] rounded-sm border border-[#e6e0eb] bg-white px-[14px] text-sm font-medium text-[#4a4155] hover:bg-[#f7f5f9]" @click="checkGuestScreening"><Search :size="15" /> Check guest names</button>
                    </div>
                    <div v-if="guestScreeningChecked && guestScreeningMatches.length" class="mt-4 border-l-2 border-[#c98a2b] bg-[#fff9ed] p-4">
                      <ul class="space-y-1 text-sm text-[#6e4c17]"><li v-for="record in guestScreeningMatches" :key="record.id"><strong>{{ record.fullName }}</strong> · {{ record.reason }}<span v-if="record.reference"> · {{ record.reference }}</span></li></ul>
                      <p class="mt-3 text-sm leading-[1.6] text-[#6e4c17]">A shared name alone does not confirm identity or determine eligibility. Check the guest’s identity and follow hotel policy.</p>
                      <label class="mt-4 flex items-start gap-3 text-sm text-[#4f3a17]"><input v-model="form.screeningReviewed" type="checkbox" class="mt-[2px] size-[16px] accent-[#35004b]" /> I verified the guest’s identity and received supervisor approval to proceed.</label>
                      <label class="mt-4 block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Supervisor name *</span><input v-model="form.screeningSupervisor" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[12px] text-sm text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" autocomplete="name" /></label>
                    </div>
                  </div>
                </section>

                <section class="grid gap-x-10 gap-y-4 border-t border-[#e6e0eb] py-6 md:grid-cols-[170px_minmax(0,1fr)]">
                  <div><h3 class="text-base font-semibold text-[#22182a]">Reservation card</h3><p class="mt-1 text-sm leading-[1.55] text-[#675e70]">How the booking came in, who made it, the flight and the guarantee.</p></div>
                  <div class="grid gap-x-4 gap-y-4 sm:grid-cols-2">
                    <label class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Received via</span><select v-model="form.bookingSource" :class="wizardInput"><option v-for="source in BOOKING_SOURCES" :key="source">{{ source }}</option></select></label>
                    <label class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Guest type</span><select v-model="form.guestType" :class="wizardInput"><option value="">Not set</option><option v-for="type in GUEST_TYPES" :key="type">{{ type }}</option></select></label>
                    <label class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Booked by</span><input v-model="form.bookerName" :class="wizardInput" /></label>
                    <label class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Booker's contact number</span><input v-model="form.bookerPhone" type="tel" :class="wizardInput" /></label>
                    <label class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Transport</span><select v-model="form.transportMode" :class="wizardInput"><option value="">Not given</option><option v-for="mode in TRANSPORT_MODES" :key="mode">{{ mode }}</option></select></label>
                    <label v-if="form.transportMode && form.transportMode !== 'Flight'" class="block min-w-0 sm:col-span-2"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Details</span><input v-model="form.transportDetails" :class="wizardInput" placeholder="Bus line, plate number, or pickup point" /></label>
                    <label v-if="form.transportMode === 'Flight'" class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Flight number</span><input v-model="form.flightNumber" :class="wizardInput" placeholder="e.g. PR 103" /></label>
                    <label v-if="form.transportMode === 'Flight'" class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Flight origin</span><input v-model="form.flightOrigin" :class="wizardInput" placeholder="Arriving from" /></label>
                    <GuaranteeField id-prefix="wizard" :guarantee="form.paymentGuarantee" :guaranteed-by="form.guaranteedBy" :account-number="form.guaranteeAccountNumber" :reference="form.guaranteeReference" :input-class="wizardInput" @update:guarantee="form.paymentGuarantee = $event" @update:guaranteed-by="form.guaranteedBy = $event" @update:account-number="form.guaranteeAccountNumber = $event" @update:reference="form.guaranteeReference = $event" />
                  </div>
                </section>

                <section class="grid gap-x-10 gap-y-4 border-t border-[#e6e0eb] py-6 md:grid-cols-[170px_minmax(0,1fr)]">
                  <div><h3 class="text-base font-semibold text-[#22182a]">Requests</h3><p class="mt-1 text-sm leading-[1.55] text-[#675e70]">Shared with the hotel team.</p></div>
                  <label class="block min-w-0"><span class="sr-only">Special requests</span><textarea v-model="form.specialRequests" rows="3" class="block min-h-[90px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[12px] py-[10px] text-sm text-[#22182a] placeholder:text-[#a097a8] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" placeholder="Cot, twin beds, late arrival, dietary needs…" /></label>
                </section>
              </template>

              <template v-else-if="step === 1">
                <section class="grid gap-x-10 gap-y-4 py-6 md:grid-cols-[170px_minmax(0,1fr)]">
                  <div><h3 class="text-base font-semibold text-[#22182a]">Dates</h3><p class="mt-1 text-sm leading-[1.55] text-[#675e70]">Check-in and check-out set the number of nights.</p></div>
                  <div class="grid gap-x-4 gap-y-4 sm:grid-cols-2">
                    <label class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Check-in date *</span><input v-model="form.checkIn" type="date" :min="today" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[12px] text-sm text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" /></label>
                    <label class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Check-out date *</span><input v-model="form.checkOut" type="date" :min="form.checkIn" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[12px] text-sm text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" /></label>
                    <label class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Expected arrival time</span><input v-model="form.expectedArrivalTime" type="time" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[12px] text-sm text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" /></label>
                    <div class="flex flex-col justify-center border-l-2 border-[#e6e0eb] pl-4"><span class="text-sm text-[#675e70]">Nights</span><strong class="mt-1 font-serif text-3xl font-normal leading-none text-[#22182a] tabular-nums">{{ nights }}</strong></div>
                  </div>
                </section>
                <section class="grid gap-x-10 gap-y-3 border-t border-[#e6e0eb] py-6 md:grid-cols-[170px_minmax(0,1fr)]">
                  <div><h3 class="text-base font-semibold text-[#22182a]">Recorded by the system</h3></div>
                  <div class="space-y-2 text-sm leading-[1.55] text-[#5e6b5f]">
                    <p class="flex items-start gap-2"><Check :size="15" class="mt-[2px] flex-none" /><span>Actual check-in time is recorded when the guest checks in.</span></p>
                    <p class="flex items-start gap-2"><Check :size="15" class="mt-[2px] flex-none" /><span>Actual check-out time is recorded when the guest checks out.</span></p>
                  </div>
                </section>
                <div class="border-t border-[#e6e0eb]">
                <section class="grid gap-x-10 gap-y-4 py-6 md:grid-cols-[170px_minmax(0,1fr)]">
                  <div><h3 class="text-base font-semibold text-[#22182a]">Room type</h3><p class="mt-1 text-sm leading-[1.55] text-[#675e70]">Walk-in guests choose an available physical room here, before payment. Other bookings can be assigned at check-in.</p></div>
                  <div class="grid gap-x-4 gap-y-4 sm:grid-cols-2">
                    <div v-if="requestedShort" class="sm:col-span-2 rounded-sm border border-[#e6e0eb] bg-[#faf7fb] px-4 py-3 text-sm leading-[1.55] text-[#4a4155]">
                      <p class="font-semibold text-[#22182a]">No {{ form.roomType }} rooms are left for those dates.</p>
                      <ul class="mt-2 grid gap-2">
                        <li v-for="alt in alternatives" :key="alt.type" class="flex flex-wrap items-center justify-between gap-2">
                          <span>{{ alt.type }} · {{ alt.available }} free · {{ money(alt.rate) }} a night · {{ alt.isUpgrade ? `+${money(alt.difference)} a night` : `${money(-alt.difference)} less a night` }}</span>
                          <button type="button" class="font-semibold text-[#35004b] underline underline-offset-2" @click="chooseAlternative(alt)">Choose</button>
                        </li>
                      </ul>
                      <div v-if="pendingUpgrade" class="mt-3 flex flex-wrap items-center gap-3">
                        <span>Upgrade from {{ form.roomType }}:</span>
                        <button type="button" class="rounded-sm border border-[#35004b] px-3 py-1 font-semibold text-[#35004b]" @click="applyUpgrade(pendingUpgrade, false)">Free (keep {{ money(roomRates[form.roomType] ?? 0) }} a night)</button>
                        <button type="button" class="rounded-sm border border-[#35004b] px-3 py-1 font-semibold text-[#35004b]" @click="applyUpgrade(pendingUpgrade, true)">Charged ({{ money(pendingUpgrade.rate) }} a night)</button>
                      </div>
                      <p v-if="form.waitlisted" class="mt-3 font-semibold text-[#35004b]">This request goes on the waitlist. <button type="button" class="font-normal underline underline-offset-2" @click="form.waitlisted = false">Undo</button></p>
                      <button v-else type="button" class="mt-3 font-semibold text-[#35004b] underline underline-offset-2" @click="putOnWaitlist">Put on the waitlist</button>
                    </div>
                    <label class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Room type *</span><select v-model="form.roomType" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[12px] text-sm text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" @change="form.mealPlanCode = ''"><option value="">Choose a room type</option><option v-for="type in roomTypes" :key="type" :value="type" :disabled="!form.waitlisted && (typeAvailability[type] ?? 0) < roomCount">{{ roomTypeOptionLabel(type) }}</option></select></label>
                    <label class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Number of rooms *</span><input v-model.number="form.numberOfRooms" type="number" min="1" :max="Math.max(1, typeCapacity)" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[12px] text-sm text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" /></label>
                  </div>
                  <dl class="grid grid-cols-2 gap-x-4 gap-y-4 sm:col-span-2 sm:grid-cols-2 md:col-span-1 md:col-start-2">
                    <div><dt class="text-sm text-[#675e70]">Capacity</dt><dd class="mt-1 text-base font-semibold text-[#22182a]">{{ roomCapacity }} guests</dd></div>
                    <div><dt class="text-sm text-[#675e70]">Availability</dt><dd class="mt-1 text-base font-semibold text-[#22182a]">{{ roomAvailabilityLabel() }}</dd></div>
                  </dl>
                  <div v-if="form.bookingSource === 'Walk-in'" class="space-y-3 border-t border-[#e6e0eb] pt-5 md:col-start-2">
                    <div>
                      <h4 class="text-sm font-semibold text-[#22182a]">Assign physical room(s) *</h4>
                      <p class="mt-1 text-sm text-[#675e70]">Choose a different available room for each room in this walk-in.</p>
                    </div>
                    <p v-if="form.checkIn !== today" class="text-sm text-[#8a5a12]">Walk-in room assignment is available for stays starting today.</p>
                    <label v-for="roomIndex in roomCount" :key="roomIndex" class="block min-w-0">
                      <span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Room {{ roomIndex }}</span>
                      <select v-model.number="form.selectedRoomIds[roomIndex - 1]" :disabled="form.checkIn !== today" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[12px] text-sm text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none disabled:cursor-not-allowed disabled:bg-[#f7f5f9]">
                        <option :value="null">Choose an available room</option>
                        <option v-for="room in roomOptionsForAssignment(roomIndex - 1)" :key="room.id" :value="room.id">Room {{ room.number }} · Floor {{ room.floor }}</option>
                      </select>
                    </label>
                  </div>
                </section>
                <p v-if="form.bookingSource !== 'Walk-in'" class="border-t border-[#e6e0eb] pt-5 text-sm text-[#675e70]">The reservation holds a room of this type. The front desk assigns the actual room at check-in.</p>
                </div>
              </template>

              <template v-else-if="step === 2">
                <section class="grid gap-x-10 gap-y-4 py-6 md:grid-cols-[170px_minmax(0,1fr)]">
                  <div><h3 class="text-base font-semibold text-[#22182a]">Rate</h3><p class="mt-1 text-sm leading-[1.55] text-[#675e70]">Choose a configured rate type. It sets the room price, included meals, and payment timing.</p></div>
                  <div class="grid gap-x-4 gap-y-4 sm:grid-cols-2">
                    
                    <p v-if="form.upgradeFromType" class="sm:col-span-2 text-sm text-[#4a4155]">Upgraded from {{ form.upgradeFromType }}, {{ form.upgradeCharged ? 'charged' : 'free' }}.</p>

                    <div v-if="rateSuggestion" class="sm:col-span-2 rounded-sm border border-[#e6e0eb] bg-[#faf7fb] px-4 py-3 text-sm leading-[1.55] text-[#4a4155]">
                      <template v-if="form.rateOverride !== rateSuggestion.rate">
                        <p>Returning guest. Last {{ form.roomType }} stay ({{ formatHotelDate(rateSuggestion.checkIn, { day: 'numeric', month: 'short', year: 'numeric' }) }} to {{ formatHotelDate(rateSuggestion.checkOut, { day: 'numeric', month: 'short', year: 'numeric' }) }}, {{ rateSuggestion.confirmationNumber }}) was {{ money(rateSuggestion.rate) }} a night.</p>
                        <button type="button" class="mt-2 font-semibold text-[#35004b] underline underline-offset-2" @click="form.rateOverride = rateSuggestion.rate">Use {{ money(rateSuggestion.rate) }} a night</button>
                      </template>
                      <template v-else>
                        <p>Using the previous rate of {{ money(rateSuggestion.rate) }} a night.</p>
                        <button type="button" class="mt-2 font-semibold text-[#35004b] underline underline-offset-2" @click="form.rateOverride = null">Use today's rate instead</button>
                      </template>
                    </div>
                    <label class="block min-w-0 sm:col-span-2"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Rate type *</span><select v-model="form.mealPlanCode" :disabled="!mealPlanOptions.length" :aria-describedby="mealPlanOptions.length ? undefined : 'meal-plan-empty'" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[12px] text-sm text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none disabled:cursor-not-allowed disabled:bg-[#f7f5f9] disabled:text-[#675e70]"><option value="">{{ mealPlanOptions.length ? 'Choose a rate type' : 'No rates available' }}</option><option v-for="plan in mealPlanOptions" :key="plan.code" :value="plan.code">{{ plan.name }} · {{ plan.meal_plan_label }} · {{ money(Number(plan.rate)) }} / night</option></select><small v-if="selectedMealPlan" class="mt-[6px] block text-sm text-[#675e70]">{{ mealsText(selectedMealPlan.included_meals) }}{{ selectedMealPlan.included_meals.length ? ' for every guest in the room' : '' }}</small><small v-else id="meal-plan-empty" class="mt-[6px] block text-sm leading-[1.45] text-[#8a5a12]">{{ form.roomType ? (mealPlanOptions.length ? 'Choose the rate type for this booking.' : `No active room rate for ${form.roomType} on the current business date. Add one in Admin → Room rates.`) : 'Choose a room type first.' }}</small></label>
                    <div class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Base room rate / night</span><div class="flex h-[40px] items-center rounded-sm border border-[#e6e0eb] bg-[#faf8fb] px-[12px] text-sm text-[#4a4155] tabular-nums">{{ selectedMealPlan ? `${money(baseRate)} · computed` : 'Choose a rate type' }}</div></div>
                    <dl class="grid grid-cols-2 gap-4"><div><dt class="text-sm text-[#675e70]">Occupancy-adjusted</dt><dd class="mt-1 text-base font-semibold text-[#22182a] tabular-nums">{{ selectedMealPlan ? money(occupancyRate) : '—' }}</dd></div><div><dt class="text-sm text-[#675e70]">Rate plan</dt><dd class="mt-1 text-base font-semibold text-[#22182a] tabular-nums">{{ selectedMealPlan ? money(ratePerNight) : '—' }}</dd></div></dl>
                  </div>
                </section>
                <section class="grid gap-x-10 gap-y-4 border-t border-[#e6e0eb] py-6 md:grid-cols-[170px_minmax(0,1fr)]">
                  <div><h3 class="text-base font-semibold text-[#22182a]">Discount and charges</h3></div>
                  <div class="grid gap-x-4 gap-y-4 sm:grid-cols-2">
                    <label class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Discount type</span><select v-model="form.discountType" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[12px] text-sm text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none"><option>Fixed</option><option>Percentage</option></select></label>
                    <label class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Discount {{ form.discountType === 'Percentage' ? '(%)' : 'amount' }}</span><input v-model.number="form.discountValue" type="number" min="0" :max="form.discountType === 'Percentage' ? 100 : preDiscountSubtotal" step="0.01" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[12px] text-sm text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" /></label>
                    <label class="block min-w-0 sm:col-span-2"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Discount reason {{ form.discountValue > 0 ? '*' : '' }}</span><input v-model="form.discountReason" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[12px] text-sm text-[#22182a] placeholder:text-[#a097a8] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" placeholder="Required when applying a discount" /></label>
                  </div>
                </section>
                <div class="border-t border-[#e6e0eb]">
                <section class="grid gap-x-10 gap-y-4 py-6 md:grid-cols-[170px_minmax(0,1fr)]">
                  <div><h3 class="text-base font-semibold text-[#22182a]">Extras</h3><p class="mt-1 text-sm leading-[1.55] text-[#675e70]">Services offered during the stay.</p></div>
                  <div>
                    <div class="divide-y divide-[#f0ebf3] border-y border-[#e6e0eb]">
                      <div v-for="charge in serviceCharges" :key="charge.id" class="flex items-center gap-3 py-3"><input :checked="Boolean(form.selectedExtras[charge.id])" type="checkbox" class="size-[16px] accent-[#35004b]" :aria-label="`Add ${charge.name}`" @change="toggleExtra(charge, ($event.target as HTMLInputElement).checked)" /><span class="min-w-0 flex-1"><strong class="block text-sm font-medium text-[#22182a]">{{ charge.name }}</strong><span class="mt-[2px] block text-sm text-[#675e70]">{{ charge.amount ? `${money(charge.amount)} · ${charge.basis.toLowerCase()}` : charge.basis.toLowerCase() }}</span></span><input v-if="charge.basis !== 'Included' && form.selectedExtras[charge.id]" v-model.number="form.extraQuantities[charge.id]" type="number" min="1" class="h-[36px] w-[68px] rounded-sm border border-[#e6e0eb] bg-white px-2 text-sm text-[#22182a]" aria-label="Quantity" /></div>
                    </div>
                    <div class="mt-3 flex justify-between text-sm text-[#4a4155]"><span>Extras total</span><strong class="font-semibold text-[#22182a] tabular-nums">{{ money(extrasTotal) }}</strong></div>
                  </div>
                </section>
                <section class="grid gap-x-10 gap-y-4 border-t border-[#e6e0eb] py-6 md:grid-cols-[170px_minmax(0,1fr)]">
                  <div><h3 class="text-base font-semibold text-[#22182a]">Booking details</h3><p class="mt-1 text-sm leading-[1.55] text-[#675e70]">Booking date is set to today. Confirmation numbers are generated on save.</p></div>
                  <div class="grid gap-x-4 gap-y-4 sm:grid-cols-2">
                    <label class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Noted by (desk clerk) *</span><input v-model="form.notedBy" readonly class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-[#faf8fb] px-[12px] text-sm text-[#4a4155]" autocomplete="name" required /><small class="mt-1 block text-xs text-[#8c8490]">Filled from your signed-in account.</small></label>
                    <label class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Group booking reference</span><input v-model="form.groupBookingReference" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[12px] text-sm text-[#22182a] placeholder:text-[#a097a8] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" placeholder="Optional group code" /></label>
                    <label class="block min-w-0 sm:col-span-2"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Internal notes</span><textarea v-model="form.internalNotes" rows="3" class="block min-h-[90px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[12px] py-[10px] text-sm text-[#22182a] placeholder:text-[#a097a8] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" placeholder="Front office only" /></label>
                  </div>
                </section>
                </div>
              </template>

              <template v-else>
                <dl class="space-y-5 pt-6">
                    <div>
                      <dt class="text-sm font-medium text-[#675e70]">Guest</dt>
                      <dd class="mt-2 font-serif text-2xl text-[#22182a]">{{ form.firstName }} {{ form.lastName }}</dd>
                      <dd class="mt-1 text-sm leading-[1.6] text-[#4a4155]">{{ form.nationality }} · {{ form.email || 'No email' }} · {{ form.phone }}<span v-if="form.landline"> · Landline {{ form.landline }}</span></dd>
                      <dd v-if="form.homeAddress" class="text-sm text-[#4a4155]">{{ form.homeAddress }}</dd>
                      <dd v-if="form.companyName" class="text-sm text-[#4a4155]">Company: {{ form.companyName }}<span v-if="form.companyAddress"> · {{ form.companyAddress }}</span></dd>
                      <dd v-if="form.isForeignGuest" class="text-sm text-[#4a4155]">Foreign guest · {{ form.countryOfOrigin }} · Passport {{ form.passportNumber }} · Issued at {{ form.passportIssuedAt }} · Next destination {{ form.nextDestination }}</dd>
                      <dd class="text-sm text-[#4a4155]">{{ form.adults }} adults · {{ form.children }} children · {{ form.infants }} infants</dd>
                      <dd v-if="additionalGuestNames.length" class="text-sm text-[#4a4155]">Additional guests: {{ additionalGuestNames.join(', ') }}</dd>
                      <dd v-if="form.specialRequests || form.internalNotes" class="text-sm text-[#4a4155]">Remarks: {{ [form.specialRequests, form.internalNotes].filter(Boolean).join(' · ') }}</dd>
                      <dd class="mt-2 text-sm text-[#675e70]">Noted by {{ form.notedBy }}<span v-if="form.screeningSupervisor"> · Screening reviewed by {{ form.screeningSupervisor }}</span></dd>
                    </div>
                    <div class="border-t border-[#e6e0eb] pt-6">
                      <dt class="text-sm font-medium text-[#675e70]">Stay</dt>
                      <dd class="mt-2 text-base font-semibold text-[#22182a]">{{ formatDate(form.checkIn) }} – {{ formatDate(form.checkOut) }} · {{ nights }} night(s)</dd>
                      <dd class="mt-1 text-sm text-[#4a4155]">{{ form.roomType }} · {{ roomCount }} room(s) · room assigned at check-in</dd>
                      <dd class="mt-1 text-sm text-[#4a4155]">Expected arrival {{ form.expectedArrivalTime }}</dd>
                    </div>
                    <div class="border-t border-[#e6e0eb] pt-6">
                      <dt class="text-sm font-medium text-[#675e70]">Rate and extras</dt>
                      <dd v-if="selectedMealPlan" class="mt-2 text-sm text-[#22182a]"><span class="font-semibold">{{ selectedMealPlan.name }}</span> · {{ selectedMealPlan.meal_plan_label }} · {{ mealsText(selectedMealPlan.included_meals) }}</dd>
                      <dd class="mt-1 text-sm text-[#4a4155]">{{ money(ratePerNight) }} / night · {{ money(discountAmount) }} discount</dd>
                      <dd class="mt-1 text-sm text-[#4a4155]">Bill settlement and payment details are entered next.</dd>
                      <dd class="mt-1 text-sm text-[#4a4155]">{{ selectedExtras.map((extra) => extra.name).join(', ') || 'No extras selected' }}</dd>
                      <dd class="mt-1 text-sm text-[#4a4155]">Source: {{ form.bookingSource }}<span v-if="form.groupBookingReference"> · Group: {{ form.groupBookingReference }}</span></dd>
                    </div>
                  </dl>
                <div class="border-t border-[#e6e0eb]">
                <div class="space-y-2 pt-6">
                  <p class="text-sm font-semibold text-[#22182a]">Record the required payment to confirm this reservation.</p>
                  <p class="text-sm text-[#675e70]">Required now: <strong class="tabular-nums">{{ money(requiredDeposit) }}</strong> · Total: <strong class="tabular-nums">{{ money(totalAmount) }}</strong></p>
                </div>
                <section class="grid gap-x-10 gap-y-4 border-t border-[#e6e0eb] py-6 md:grid-cols-[170px_minmax(0,1fr)]">
                  <div><h3 class="text-base font-semibold text-[#22182a]">Payment</h3><p class="mt-1 text-sm leading-[1.55] text-[#675e70]">The selected rate controls when payment is due. Reservation and payment statuses stay separate.</p></div>
                  <div class="grid gap-x-4 gap-y-4 sm:grid-cols-2">
                    <label class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Bill settlement *</span><select v-model="form.billSettlementMethod" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[12px] text-sm text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none"><option v-for="method in billSettlementMethods" :key="method">{{ method }}</option></select></label>
                    <div class="block min-w-0 rounded-sm border border-[#e6e0eb] bg-[#faf8fb] px-3 py-2"><span class="block text-sm font-semibold text-[#675e70]">Payment terms from selected rate</span><strong class="mt-1 block text-sm font-medium text-[#22182a]">{{ paymentTerms }}</strong></div>
                    <label class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Required before confirmation</span><input :value="requiredDeposit.toFixed(2)" type="number" readonly class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-[#faf8fb] px-[12px] text-sm text-[#4a4155] tabular-nums" /></label>
                    <div class="sm:col-span-2 flex flex-wrap gap-2" role="group" aria-label="When the guest pays"><button type="button" class="rounded-sm border px-[14px] py-[8px] text-sm whitespace-nowrap disabled:cursor-not-allowed disabled:opacity-[.55]" :class="!paymentNow ? 'border-[#35004b] bg-[#f1e9f5] font-semibold text-[#35004b]' : 'border-[#e6e0eb] bg-white text-[#22182a] hover:bg-[#f7f5f9]'" :aria-pressed="!paymentNow" :disabled="requiredDeposit > 0" @click="payNow = false; form.depositPaid = 0">Pay at hotel</button><button type="button" class="rounded-sm border px-[14px] py-[8px] text-sm whitespace-nowrap disabled:cursor-not-allowed disabled:opacity-[.55]" :class="paymentNow ? 'border-[#35004b] bg-[#f1e9f5] font-semibold text-[#35004b]' : 'border-[#e6e0eb] bg-white text-[#22182a] hover:bg-[#f7f5f9]'" :aria-pressed="paymentNow" @click="payNow = true">Pay now</button></div><label v-if="paymentNow" class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Amount paid now</span><input v-model.number="form.depositPaid" type="number" min="0" :max="totalAmount" step="0.01" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[12px] text-sm text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" /></label>
                    <label v-if="paidAmount > 0" class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Payment method *</span><select v-model="form.paymentMethod" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[12px] text-sm text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none"><option value="">Choose method</option><option>Card</option><option>Cash</option><option value="Mobile money">Mobile money · GCash / Maya</option><option>Bank transfer</option></select></label>
                    <label class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Transaction reference</span><input v-model="form.transactionReference" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[12px] text-sm text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" /></label>
                    <label class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Commission amount</span><input v-model.number="form.commissionAmount" type="number" min="0" step="0.01" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[12px] text-sm text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" /></label>
                    <p class="sm:col-span-2 border-l-2 border-[#d9cbe3] pl-3 text-sm leading-[1.6] text-[#4a4155]">{{ requiredDeposit > 0 ? `${paymentTerms} requires at least ${money(requiredDeposit)} before confirmation.` : paymentTerms === 'Pay at Hotel' || paymentTerms === 'Pay at Check-in' ? 'No payment is required to confirm. Collect the room balance at check-in.' : paymentTerms === 'Pay at Check-out' ? 'No room payment is due until check-out.' : paymentTerms === 'Company Billing' ? 'No guest payment is due when the company account is authorized.' : 'No room payment is required for this rate.' }} {{ paymentNow ? 'Advance or partial payment can still be recorded now.' : 'Choose Pay now to record a payment at booking.' }}</p>
                  </div>
                </section>
                <dl class="grid grid-cols-2 border-y border-[#e6e0eb] sm:grid-cols-4">
                  <div class="px-3 py-4 first:pl-0"><dt class="text-sm text-[#675e70]">Reservation</dt><dd class="mt-1 text-base font-semibold text-[#2f6b44]">Confirmed on save</dd></div>
                  <div class="border-l border-[#e6e0eb] px-3 py-4"><dt class="text-sm text-[#675e70]">Payment</dt><dd class="mt-1 text-base font-semibold text-[#22182a]">{{ paymentStatus }}</dd></div>
                  <div class="border-l border-[#e6e0eb] px-3 py-4"><dt class="text-sm text-[#675e70]">VAT · {{ Math.round(VAT_RATE * 100) }}%</dt><dd class="mt-1 text-base font-semibold text-[#22182a] tabular-nums">{{ money(taxAmount) }}</dd></div>
                  <div class="border-l border-[#e6e0eb] px-3 py-4"><dt class="text-sm text-[#675e70]">Remaining</dt><dd class="mt-1 text-base font-semibold text-[#22182a] tabular-nums">{{ money(remainingAmount) }}</dd></div>
                </dl>
                </div>
              </template>

              <p v-if="wizardError" class="mt-6 border-l-2 border-[#a25454] bg-[#fff6f3] px-3 py-2 text-sm text-[#8f3b3b]">{{ wizardError }}</p>
            </div>

            <footer class="flex items-center justify-between gap-3 border-t border-[#e6e0eb] px-6 py-4 sm:px-10">
              <span class="text-sm text-[#675e70] tabular-nums">Step {{ step + 1 }} of {{ steps.length }} · * required<span v-if="hasPricedSelection" class="lg:hidden"> · Total <strong class="text-[#22182a]">{{ money(totalAmount) }}</strong></span></span>
              <div class="flex gap-2">
                <button v-if="step > 0" type="button" class="inline-flex h-[40px] items-center justify-center gap-[6px] rounded-sm border border-[#e6e0eb] bg-white px-[16px] text-sm font-medium text-[#22182a] hover:bg-[#f7f5f9]" @click="previousStep"><ArrowLeft :size="15" /> Back</button>
                <button v-if="step < steps.length - 1" type="button" class="inline-flex h-[40px] items-center justify-center gap-[6px] rounded-sm bg-[#35004b] px-[18px] text-sm font-semibold text-white hover:bg-[#4a0a66] in-data-shell:bg-[#35004b] in-data-shell:text-white in-data-shell:hover:bg-[#4a0a66]" @click="nextStep">Continue <ArrowRight :size="15" /></button>
                <button v-else type="button" class="inline-flex h-[40px] items-center justify-center gap-[6px] rounded-sm bg-[#35004b] px-[18px] text-sm font-semibold text-white hover:bg-[#4a0a66] in-data-shell:bg-[#35004b] in-data-shell:text-white in-data-shell:hover:bg-[#4a0a66] disabled:cursor-wait disabled:opacity-70" :disabled="saving" @click="createReservation"><LoaderCircle v-if="saving" :size="15" class="animate-spin" /><Check v-else :size="15" /> {{ saving ? 'Saving…' : form.waitlisted ? 'Add to waitlist' : paidAmount > 0 ? 'Record payment & confirm' : 'Confirm reservation' }}</button>
              </div>
            </footer>
          </div>

          <!-- Live summary: what is booked so far and what it costs, on every step. -->
          <aside class="hidden min-h-0 overflow-y-auto border-l border-[#e6e0eb] bg-[#faf8fb] px-6 py-6 lg:block" aria-label="Booking summary">
            <p class="text-xs font-semibold tracking-[0.1em] text-[#675e70] uppercase">Booking summary</p>
            <dl class="mt-4 space-y-4 text-sm text-[#22182a]">
              <div><dt class="text-sm text-[#675e70]">Guest</dt><dd class="mt-0.5 font-semibold">{{ `${form.firstName} ${form.lastName}`.trim() || 'Not entered yet' }}</dd><dd class="text-sm text-[#675e70]">{{ partySummary }}<template v-if="additionalGuestNames.length"> · +{{ additionalGuestNames.length }} named</template></dd></div>
              <div><dt class="text-sm text-[#675e70]">Stay</dt><dd class="mt-0.5 font-semibold tabular-nums">{{ form.checkIn && form.checkOut ? `${formatDate(form.checkIn)} → ${formatDate(form.checkOut)}` : 'Choose stay dates' }}</dd><dd v-if="nights" class="text-sm text-[#675e70]">{{ nights }} night{{ nights === 1 ? '' : 's' }}<template v-if="form.expectedArrivalTime"> · arrives {{ form.expectedArrivalTime }}</template></dd></div>
              <div><dt class="text-sm text-[#675e70]">Room</dt><dd class="mt-0.5 font-semibold">{{ form.roomType ? `${roomCount} × ${form.roomType}` : 'Choose a room type' }}</dd><dd v-if="form.roomType" class="text-sm text-[#675e70]">{{ roomAvailabilityLabel() }}</dd></div>
              <div><dt class="text-sm text-[#675e70]">Rate</dt><dd class="mt-0.5 font-semibold">{{ selectedMealPlan?.name || (form.roomType && !mealPlanOptions.length ? 'No active rate available' : 'Choose a rate type') }}</dd><dd v-if="selectedMealPlan" class="text-sm text-[#675e70] tabular-nums">{{ money(ratePerNight) }} / night · {{ paymentTerms }}</dd></div>
            </dl>
            <dl v-if="hasPricedSelection" class="mt-5 space-y-2 border-t border-[#e6e0eb] pt-4 text-sm text-[#4a4155]">
              <div class="flex justify-between gap-3"><dt>Room{{ roomCount === 1 ? '' : 's' }} × {{ nights }} night{{ nights === 1 ? '' : 's' }}</dt><dd class="tabular-nums">{{ money(roomSubtotal) }}</dd></div>
              <div class="flex justify-between gap-3"><dt>Extras</dt><dd class="tabular-nums">{{ money(extrasTotal) }}</dd></div>
              <div v-if="discountAmount > 0" class="flex justify-between gap-3"><dt>Discount</dt><dd class="tabular-nums">−{{ money(discountAmount) }}</dd></div>
              <div class="flex justify-between gap-3"><dt>VAT {{ Math.round(VAT_RATE * 100) }}%</dt><dd class="tabular-nums">{{ money(taxAmount) }}</dd></div>
            </dl>
            <div v-if="hasPricedSelection" class="mt-4 border-t-2 border-[#35004b] pt-3">
              <p class="text-sm text-[#675e70]">Total including VAT</p>
              <p class="mt-1 font-serif text-3xl leading-none text-[#22182a] tabular-nums">{{ money(totalAmount) }}</p>
              <p v-if="requiredDeposit > 0" class="mt-3 rounded-sm bg-[#fbf0de] px-3 py-2 text-sm text-[#8a5306]"><strong class="tabular-nums">{{ money(requiredDeposit) }}</strong> due before confirmation ({{ paymentTerms }}).</p>
              <p v-else class="mt-3 text-sm text-[#675e70]">No payment needed to confirm.</p>
            </div>
            <p v-else class="mt-5 border-t border-[#e6e0eb] pt-4 text-sm leading-[1.5] text-[#675e70]">Choose the stay dates, room type, and rate to see the booking total here.</p>
          </aside>
        </div>
      </section>
    </div>
  </section>
  <GuestDocumentPrint :document="printDocument" />
</template>
