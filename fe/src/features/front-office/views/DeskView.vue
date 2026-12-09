<script setup lang="ts">
import { peso } from '@/utils/money'
import { formatHotelDate, formatHotelTime, hotelTimeKey } from '@/utils/time'
import { computed, nextTick, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { Check, CircleAlert, Clock3, LoaderCircle, LogIn, Plus, Printer, Search, X } from '@lucide/vue'
import { canSignOutletCharge, dateKey, hasSponsorSigningAuthorization, isCashBasisReservation, outletChargeTotal, reservations, type Reservation } from '@/features/front-office/stores/reservations'
import { api } from '@/api/frontOffice'
import ReservationTraces from '@/features/messages/components/ReservationTraces.vue'
import { loadFrontOffice, mapReservation, rateForRoomType, roomIdFor, roomTypes, saveAndReload } from '@/features/front-office/stores/frontOfficeData'
import { businessDate, nextDate } from '@/features/front-office/stores/nightAudit'
import { apiErrorMessage } from '@/api/http'
import type { ApiGuestProfile } from '@/api/types'
import GuestProfileCard from './GuestProfileCard.vue'
import DeskBoard from '@/features/front-office/components/DeskBoard.vue'
import InHouseStayTools from '@/features/front-office/components/InHouseStayTools.vue'
import { isEarlyDeparture } from '@/features/front-office/deskBoard'
import { housekeepingRooms as floorRooms } from '@/features/housekeeping/stores/housekeeping'
import { defaultPaymentWindow, hasWindowB, isGuaranteed, roomRevenue, windowSummaries, type FolioWindow } from '@/features/front-office/stores/folio'
import { VAT_RATE } from '@/features/front-office/stores/reservations'
import { mealPlanClass, mealsText } from '@/features/front-office/stores/mealPlans'

type PaymentGuarantee = '' | 'Deposit received' | 'Card pre-authorized' | 'Company account' | 'Not required'

// The desk works on the hotel's business date, which only moves forward when night audit closes the day.
const today = businessDate.value
const selectedArrival = ref<Reservation | null>(null)
const roomNumbers = computed(() => floorRooms.value.map((room) => room.number))
function reservationRoomType(reservation: Reservation) {
  return reservation.roomType || floorRooms.value.find((room) => room.number === reservation.room)?.type || '—'
}
const showWalkInForm = ref(false)
const walkInGuestSearch = ref('')
const walkInFirstName = ref('')
const walkInLastName = ref('')
const walkInPhone = ref('')
const walkInEmail = ref('')
const walkInNationality = ref('')
const walkInAdditionalFirstName = ref('')
const walkInAdditionalLastName = ref('')
const walkInGuests = ref<string[]>([])
const walkInPrimaryName = computed(() => `${walkInFirstName.value.trim()} ${walkInLastName.value.trim()}`.trim())
const walkInRoom = ref('')
const walkInCheckOut = ref('')
const walkInRate = ref('')
const walkInThirdParty = ref(false)
const walkInPayer = ref('')
const walkInPurpose = ref<'Leisure' | 'Business' | 'Group'>('Leisure')
const walkInPurposeDetails = ref('')
const walkInSource = ref('Walk-in')
const walkInSpecialRequests = ref('')
const walkInTaxExempt = ref(false)
const walkInTaxExemptionRef = ref('')
const walkInError = ref('')
const roomDraft = ref('')
const roomConfirmed = ref(false)
const roomReadyConfirmed = ref(false)
const roomError = ref('')
const roomMethodLabel = ref('')
const autoAssigning = ref(false)
// A room of another type is an upgrade and needs a reason before it can be confirmed.
const upgradeReason = ref('')
const UPGRADE_REASONS = ['Complimentary upgrade', 'Booked room type not available', 'Paid upgrade', 'Guest request · rate unchanged'] as const
const identityType = ref<'Passport' | 'National ID' | 'Driver’s license' | 'Other' | ''>('')
const identityVerified = ref(false)
const paymentGuarantee = ref<PaymentGuarantee>('')
const guaranteeReference = ref('')
const keyIssued = ref(false)
const paymentMethod = ref('Card')
const paymentAmount = ref('')
const paymentError = ref('')
const signingDepositAmount = ref('')
const signingDepositMethod = ref('Cash')
const signingDepositError = ref('')
const registrationPrinted = ref(false)
const registrationSigned = ref(false)
const deskNotice = ref('')
const leaveBalanceOnAccount = ref(false)
const showChargeForm = ref(false)
const chargeDescription = ref('Restaurant - Dinner')
const chargeAmount = ref('')
const chargeError = ref('')
const discountAmount = ref('')
const discountReason = ref('')
const discountError = ref('')
const showDiscountForm = ref(false)
const extensionError = ref('')
const showWakeUpForm = ref(false)
const wakeUpDate = ref(today)
const wakeUpTime = ref('07:00')
const wakeUpNote = ref('')
const wakeUpError = ref('')
const showCheckoutConfirm = ref(false)
const checkoutError = ref('')
const checkInError = ref('')
const vatRate = VAT_RATE
const paymentWindow = ref<FolioWindow>('A')

function arrivalStatus(reservation: Reservation) {
  if (reservation.status === 'Checked out') return 'Checked out'
  if (reservation.status === 'Cancelled' || reservation.status === 'No show' || reservation.status === 'Clash') return reservation.status
  if (reservation.status === 'In house' || (reservation.checkIn < today && reservation.checkOut > today)) return 'In house'
  if (reservation.checkIn === today) return 'Arriving'
  if (reservation.checkOut === today) return 'Check-out'
  return reservation.status === 'Pending' ? 'Pending' : 'Expected'
}
function statusClass(status: string) {
  return {
    Arriving: 'bg-[#e3f1f3] text-[#1d6e78]', Expected: 'bg-[#fbf0de] text-[#a8650a]', 'In house': 'bg-[#e8eef7] text-[#36588a]',
    'Check-out': 'bg-[#fcebd2] text-[#9a5a00]', 'Checked out': 'bg-[#fcebd2] text-[#9a5a00]', Clash: 'bg-[#fbe7ea] text-[#b4233c]', Cancelled: 'bg-[#f1eff3] text-[#6b6373]',
    'No show': 'bg-[#fcebd2] text-[#9a5a00]', Pending: 'bg-[#fbf0de] text-[#a8650a]',
  }[status] || 'bg-[#fcebd2] text-[#9a5a00]'
}
function formatDate(value: string) {
  return formatHotelDate(value, { day: '2-digit', month: 'short', year: 'numeric' })
}
function formatTime(value: string) {
  const [hour = '0', minute = '00'] = value.split(':')
  const h = Number(hour)
  return `${String(h % 12 || 12).padStart(2, '0')}:${minute} ${h >= 12 ? 'PM' : 'AM'}`
}
function nightCount(reservation: Reservation) {
  const nights = Math.round((new Date(`${reservation.checkOut}T00:00:00`).getTime() - new Date(`${reservation.checkIn}T00:00:00`).getTime()) / 86400000)
  return Math.max(1, nights)
}
const postedChargeTotal = computed(() => (selectedArrival.value?.charges || []).filter((charge) => !['Voided', 'Moved', 'Split'].includes(charge.status || 'Posted')).reduce((total, charge) => total + charge.amount, 0))
const currentDiscount = computed(() => selectedArrival.value?.discount?.amount || 0)
const roomRentTotal = computed(() => selectedArrival.value ? roomRevenue(selectedArrival.value) : 0)
const staySubtotal = computed(() => selectedArrival.value ? Math.max(0, roomRentTotal.value + selectedArrival.value.otherCharges + postedChargeTotal.value - currentDiscount.value) : 0)
const effectiveVatRate = computed(() => selectedArrival.value?.taxExempt ? 0 : vatRate)
const vatAmount = computed(() => Math.round(staySubtotal.value * effectiveVatRate.value * 100) / 100)
const stayTotal = computed(() => staySubtotal.value + vatAmount.value)
const totalPaid = computed(() => Math.round((selectedArrival.value?.amountPaid || 0) * 100) / 100)
const outstanding = computed(() => Math.max(0, Math.round((stayTotal.value - totalPaid.value) * 100) / 100))
const checkInPaymentDue = computed(() => !['Pay at Check-out', 'Company Billing', 'No Payment Required'].includes(selectedArrival.value?.paymentTerms || 'Pay at Hotel'))
const selectedInHouse = computed(() => Boolean(selectedArrival.value && arrivalStatus(selectedArrival.value) === 'In house'))
const existingGuestSuggestions = computed(() => {
  const query = walkInGuestSearch.value.trim().toLowerCase()
  if (!query) return []
  return [...new Set(reservations.value.flatMap((reservation) => [reservation.guest, ...(reservation.additionalGuests || [])]))]
    .filter((guest) => guest.toLowerCase().includes(query) && guest.toLowerCase() !== walkInPrimaryName.value.toLowerCase() && !walkInGuests.value.some((added) => added.toLowerCase() === guest.toLowerCase()))
    .slice(0, 5)
})
const availableWalkInRooms = computed(() => roomNumbers.value.filter((room) => {
  return roomOperationalStatus(room) === 'Available' && !hasRoomConflict(room, today, walkInCheckOut.value)
}))
const walkInRoomConflict = computed(() => !walkInRoom.value || !availableWalkInRooms.value.includes(walkInRoom.value))
const walkInNights = computed(() => Math.max(1, Math.round((new Date(`${walkInCheckOut.value || nextDate(today)}T00:00:00`).getTime() - new Date(`${today}T00:00:00`).getTime()) / 86400000)))
const walkInSubtotal = computed(() => Math.max(0, Number(walkInRate.value) || 0) * walkInNights.value)
const walkInVat = computed(() => walkInTaxExempt.value ? 0 : Math.round(walkInSubtotal.value * vatRate * 100) / 100)
const arrivalSteps = computed(() => [
  { done: roomConfirmed.value && roomReadyConfirmed.value },
  { done: identityVerified.value },
  { done: Boolean(paymentGuarantee.value) },
  { done: registrationSigned.value },
  { done: keyIssued.value },
])
const arrivalStepsDone = computed(() => arrivalSteps.value.filter((step) => step.done).length)
function arrivalStepDone(index: number) { return Boolean(arrivalSteps.value[index]?.done) }
const walkInChecks = computed(() => [
  { label: 'Main guest named', ok: Boolean(walkInFirstName.value.trim() && walkInLastName.value.trim()), applies: true },
  { label: 'Room free for these dates', ok: !walkInRoomConflict.value, applies: true },
  { label: 'Check-out is after today', ok: Boolean(walkInCheckOut.value) && walkInCheckOut.value > today, applies: true },
  { label: 'Nightly rate entered', ok: Number(walkInRate.value) > 0, applies: true },
  { label: 'Third-party payer named', ok: Boolean(walkInPayer.value.trim()), applies: walkInThirdParty.value },
  { label: 'Exemption reference entered', ok: Boolean(walkInTaxExemptionRef.value.trim()), applies: walkInTaxExempt.value },
])
const roomConflict = computed(() => Boolean(selectedArrival.value && roomDraft.value && hasRoomConflict(roomDraft.value, selectedArrival.value.checkIn, selectedArrival.value.checkOut, selectedArrival.value.id)))
const guaranteeConfirmed = computed(() => {
  const terms = selectedArrival.value?.paymentTerms || 'Pay at Hotel'
  if (terms === 'Company Billing') return selectedArrival.value?.billingType === 'Company' && paymentGuarantee.value === 'Company account'
  if (terms === 'No Payment Required' || terms === 'Pay at Check-out') return true
  if (checkInPaymentDue.value) return outstanding.value <= 0.005
  if (!paymentGuarantee.value) return false
  if (paymentGuarantee.value === 'Deposit received') return totalPaid.value > 0
  if (paymentGuarantee.value === 'Card pre-authorized') return guaranteeReference.value.trim().length > 0
  if (paymentGuarantee.value === 'Company account') return selectedArrival.value?.billingType === 'Company'
  return true
})
const canApproveCompanyBalance = computed(() => Boolean(selectedArrival.value
  && selectedArrival.value.billingType === 'Company'
  && paymentGuarantee.value === 'Company account'))
watch(canApproveCompanyBalance, (canApprove) => {
  if (!canApprove) leaveBalanceOnAccount.value = false
})
const canCheckoutWithBalance = computed(() => Boolean(selectedArrival.value
  && selectedArrival.value.billingType === 'Company'
  && selectedArrival.value.paymentGuarantee === 'Company account'
  && selectedArrival.value.balanceOnAccount))
const deskWindows = computed(() => selectedArrival.value && hasWindowB(selectedArrival.value) ? windowSummaries(selectedArrival.value) : null)
// With split billing the guest must settle window A; window B can go to the company's city ledger when approved.
const checkoutAllowed = computed(() => deskWindows.value
  ? deskWindows.value.A.balance <= 0.005 && (deskWindows.value.B.balance <= 0.005 || canCheckoutWithBalance.value)
  : outstanding.value <= 0.005 || canCheckoutWithBalance.value)
const paymentLimit = computed(() => deskWindows.value ? deskWindows.value[paymentWindow.value].balance : outstanding.value)
const selectedRoomStatus = computed(() => roomOperationalStatus(roomDraft.value))
const selectedRoomReady = computed(() => Boolean(selectedArrival.value && roomDraft.value && selectedRoomStatus.value === 'Available' && !roomConflict.value))
const canCheckIn = computed(() => Boolean(selectedArrival.value && !selectedInHouse.value && selectedArrival.value.checkIn <= today && roomConfirmed.value && roomReadyConfirmed.value && selectedRoomReady.value && identityVerified.value && identityType.value && guaranteeConfirmed.value && registrationSigned.value && keyIssued.value && !['Cancelled', 'No show', 'Clash', 'In house'].includes(selectedArrival.value.status)))

function roomOperationalStatus(roomNumber: string) {
  if (!roomNumber || roomNumber === 'Unassigned') return 'Room not assigned'
  const room = floorRooms.value.find((item) => item.number === roomNumber)
  if (!room) return 'Status unavailable'
  // OOO / OOS come from the server's combined room status.
  if (room.outOfService || room.statusCode === 'OOO' || room.statusCode === 'OOS') return 'Out of service'
  if (room.occupancy === 'Occupied') return 'Occupied'
  if (room.taskState === 'Inspection') return 'Awaiting inspection'
  if (room.taskState === 'Cleaning') return 'Being cleaned'
  if (room.taskState === 'Dirty') return 'Needs cleaning'
  if (room.taskState === 'Pick up') return 'Needs touch-up'
  return 'Available'
}
function hasRoomConflict(roomNumber: string, checkIn: string, checkOut: string, excludeReservationId?: string) {
  return reservations.value.some((reservation) => reservation.id !== excludeReservationId
    && reservation.room === roomNumber && !['Cancelled', 'No show', 'Checked out'].includes(reservation.status)
    && checkIn < reservation.checkOut && checkOut > reservation.checkIn)
}
function isUpgradeRoom(roomNumber: string) {
  const room = floorRooms.value.find((item) => item.number === roomNumber)
  return Boolean(selectedArrival.value && room && room.type !== reservationRoomType(selectedArrival.value))
}
function roomOptionLabel(roomNumber: string) {
  const room = floorRooms.value.find((item) => item.number === roomNumber)
  const status = roomOperationalStatus(roomNumber)
  return isUpgradeRoom(roomNumber) ? `Room ${roomNumber} · ${room?.type} (upgrade) · ${status}` : `Room ${roomNumber} · ${status}`
}
const selectedIsUpgrade = computed(() => isUpgradeRoom(roomDraft.value))
// What is wrong with the room already put on a booking, so the desk can fix it before the guest arrives.
function assignedRoomProblem(reservation: Reservation, includeHousekeeping = true) {
  if (reservation.room === 'Unassigned' || reservation.status === 'In house') return ''
  const room = floorRooms.value.find((item) => item.number === reservation.room)
  if (!room) return ''
  if (room.outOfService || room.statusCode === 'OOO' || room.statusCode === 'OOS') return 'Out of service'
  if (hasRoomConflict(reservation.room, reservation.checkIn, reservation.checkOut, reservation.id)) return 'Double-booked'
  if (!includeHousekeeping) return ''
  if (room.occupancy === 'Occupied') return 'Still occupied'
  if (room.taskState === 'Dirty' || room.taskState === 'Cleaning' || room.taskState === 'Inspection' || room.taskState === 'Pick up') return 'Not cleaned yet'
  return ''
}
function roomCanBeAssigned(roomNumber: string) {
  if (!selectedArrival.value) return false
  const room = floorRooms.value.find((item) => item.number === roomNumber)
  if (!room) return false
  if (roomOperationalStatus(roomNumber) !== 'Available') return false
  return Boolean(selectedArrival.value && !hasRoomConflict(roomNumber, selectedArrival.value.checkIn, selectedArrival.value.checkOut, selectedArrival.value.id))
}
const checkInReadinessMessage = computed(() => {
  if (!roomConfirmed.value || !roomReadyConfirmed.value || !selectedRoomReady.value) return 'Confirm an available, clean room for this guest.'
  if (!identityVerified.value || !identityType.value) return 'Verify the guest’s ID.'
  if (!guaranteeConfirmed.value) return checkInPaymentDue.value && outstanding.value > 0.005
    ? `Collect the remaining ${peso(outstanding.value)} before check-in.`
    : 'Confirm the payment guarantee for this rate.'
  if (!registrationSigned.value) return 'Print and confirm the signed registration card.'
  if (!keyIssued.value) return 'Issue the room key.'
  return 'Ready to check in.'
})

function openArrival(reservation: Reservation) {
  selectedArrival.value = reservation
  roomDraft.value = reservation.room === 'Unassigned'
    || (reservation.status !== 'In house' && assignedRoomProblem(reservation) === 'Out of service')
    ? roomNumbers.value.find((room) => floorRooms.value.find((item) => item.number === room)?.type === reservationRoomType(reservation)
      && roomOperationalStatus(room) === 'Available'
      && !hasRoomConflict(room, reservation.checkIn, reservation.checkOut, reservation.id)) || ''
    : reservation.room
  upgradeReason.value = ''
  roomConfirmed.value = false
  roomMethodLabel.value = ''
  roomReadyConfirmed.value = false
  roomError.value = ''
  identityType.value = reservation.identityType || ''
  identityVerified.value = Boolean(reservation.identityVerified)
  paymentGuarantee.value = reservation.paymentGuarantee || ''
  guaranteeReference.value = reservation.paymentGuaranteeReference || ''
  keyIssued.value = Boolean(reservation.keyIssued)
  paymentError.value = ''
  signingDepositAmount.value = ''
  signingDepositMethod.value = 'Cash'
  signingDepositError.value = ''
  paymentWindow.value = defaultPaymentWindow(reservation)
  paymentAmount.value = (hasWindowB(reservation) ? windowSummaries(reservation)[paymentWindow.value].balance : outstanding.value).toFixed(2)
  paymentMethod.value = 'Card'
  registrationPrinted.value = false
  registrationSigned.value = false
  leaveBalanceOnAccount.value = false
  showChargeForm.value = false
  chargeAmount.value = ''
  chargeError.value = ''
  discountAmount.value = selectedArrival.value.discount?.amount.toFixed(2) || ''
  discountReason.value = selectedArrival.value.discount?.reason || ''
  discountError.value = ''
  showDiscountForm.value = false
  extensionError.value = ''
  showWakeUpForm.value = false
  showCheckoutConfirm.value = false
  checkoutError.value = ''
  wakeUpDate.value = today
  wakeUpTime.value = '07:00'
  wakeUpNote.value = ''
  wakeUpError.value = ''
}
function openWalkIn() {
  walkInFromLookup.value = false
  returningCandidates.value = []
  walkInGuestId.value = null
  walkInPhone.value = ''
  walkInEmail.value = ''
  walkInNationality.value = ''
  walkInGuestSearch.value = ''
  walkInFirstName.value = ''
  walkInLastName.value = ''
  walkInAdditionalFirstName.value = ''
  walkInAdditionalLastName.value = ''
  walkInGuests.value = []
  walkInCheckOut.value = nextDate(today)
  walkInThirdParty.value = false
  walkInPayer.value = ''
  walkInPurpose.value = 'Leisure'
  walkInPurposeDetails.value = ''
  walkInSpecialRequests.value = ''
  walkInSource.value = 'Walk-in'
  walkInTaxExempt.value = false
  walkInTaxExemptionRef.value = ''
  walkInError.value = ''
  walkInRoom.value = availableWalkInRooms.value[0] || ''
  walkInRate.value = String(rateForRoomType(floorRooms.value.find((room) => room.number === walkInRoom.value)?.type) || '')
  showWalkInForm.value = true
}
// Guest arrival: the desk asks the guest's first and last name, and a phone or email to tell same-name guests apart.
// A booking due today (or a late arrival) goes straight to check-in; with no booking, a walk-in starts with the
// name filled in. Either way the guest's profile (past stays, preferences, notes, warnings) is shown.
// The guest-arrival lookup lives in a modal, opened from the button at the top right of the desk.
const showArrivalLookup = ref(false)
const arrivalLookupTrigger = ref<HTMLButtonElement | null>(null)
const arrivalFirstNameInput = ref<HTMLInputElement | null>(null)
// Focus goes back to whichever button opened the lookup: this view's own, or the page header's.
let arrivalLookupOpener: HTMLElement | null = null
async function openArrivalLookup() {
  arrivalLookupOpener = document.activeElement instanceof HTMLElement ? document.activeElement : null
  showArrivalLookup.value = true
  await nextTick()
  arrivalFirstNameInput.value?.focus()
}
function closeArrivalLookup(returnFocus = true) {
  showArrivalLookup.value = false
  if (returnFocus) void nextTick(() => (arrivalLookupOpener ?? arrivalLookupTrigger.value)?.focus())
}
const arrivalFirstName = ref('')
const arrivalLastName = ref('')
const arrivalContact = ref('')
const arrivalLookupError = ref('')
const arrivalLookingUp = ref(false)
const arrivalMatches = ref<Reservation[] | null>(null)
/** Guest profiles found by the last lookup, by guest id. */
const lookupProfiles = ref<ApiGuestProfile[]>([])
const walkInFromLookup = ref(false)
/** Profiles the walk-in could belong to, and the one it is linked to (null = a new profile). */
const returningCandidates = ref<ApiGuestProfile[]>([])
const walkInGuestId = ref<number | null>(null)
/** The profile of the guest whose check-in panel is open. */
const arrivalProfile = ref<ApiGuestProfile | null>(null)

const normalizeName = (value?: string) => (value || '').trim().toLowerCase().replace(/\s+/g, ' ')
const digitsOf = (value?: string) => (value || '').replace(/\D+/g, '')
// Compare whole names: "florence cris" + "solayao" and "florence" + "cris solayao" are the same guest,
// and the booking may have split a multi-word name differently from how the clerk types it.
function reservationFullNames(reservation: Reservation) {
  return new Set([
    normalizeName(`${reservation.firstName || ''} ${reservation.lastName || ''}`),
    normalizeName(reservation.guest),
  ].filter(Boolean))
}
const guestIdOf = (reservation: Reservation) => {
  const id = Number(reservation.guestId?.replace('GU-', ''))
  return Number.isFinite(id) && id > 0 ? id : null
}
/** True when the phone or email the guest gave matches this booking. */
function bookingMatchesContact(reservation: Reservation, contact: string) {
  const id = guestIdOf(reservation)
  if (id && lookupProfiles.value.some((profile) => profile.id === id && profile.contact_match)) return true
  if (contact.includes('@')) return normalizeName(reservation.guestEmail) === normalizeName(contact)
  const digits = digitsOf(contact)
  return digits.length >= 7 && digitsOf(reservation.guestPhone).slice(-10) === digits.slice(-10)
}
function profileFor(reservation: Reservation) {
  const id = guestIdOf(reservation)
  return id ? lookupProfiles.value.find((profile) => profile.id === id) || null : null
}
/** A booking the guest can check in to now: due today or earlier, not yet in house, and the stay is not over. */
function isDueForCheckIn(reservation: Reservation) {
  return ['Pending', 'Confirmed', 'Clash'].includes(reservation.status) && reservation.checkIn <= today && reservation.checkOut > today
}

async function lookUpArrival() {
  arrivalLookupError.value = ''
  const first = normalizeName(arrivalFirstName.value)
  const last = normalizeName(arrivalLastName.value)
  const contact = arrivalContact.value.trim()
  if (!first || !last) {
    arrivalLookupError.value = 'Enter the guest’s first and last name.'
    return
  }
  const fullName = `${first} ${last}`
  arrivalLookingUp.value = true
  try {
    lookupProfiles.value = await api.lookupGuests({ name: fullName, contact: contact || undefined })
  } catch (error) {
    lookupProfiles.value = []
    arrivalLookupError.value = apiErrorMessage(error, 'Guest profiles could not be searched. Bookings were still checked.')
  } finally {
    arrivalLookingUp.value = false
  }

  // Every live booking in this name: due now, already in house, or coming later.
  let matches = reservations.value
    .filter((reservation) => reservationFullNames(reservation).has(fullName))
    .filter((reservation) => !['Cancelled', 'No show', 'Checked out'].includes(reservation.status) && reservation.checkOut > today)
    .sort((a, b) => a.checkIn.localeCompare(b.checkIn))
  // A phone or email narrows same-name bookings to this guest's; if none match it, keep them all for the clerk to judge.
  if (contact) {
    const confirmed = matches.filter((reservation) => bookingMatchesContact(reservation, contact))
    if (confirmed.length) matches = confirmed
  }
  // Show what was found (reservation, booking history, or a new guest); the clerk then checks in or starts a walk-in.
  arrivalMatches.value = matches
}
/** The profiles to show: the one whose phone or email matched, otherwise every profile with this name. */
const shownProfiles = computed(() => {
  const matched = lookupProfiles.value.filter((profile) => profile.contact_match)
  return matched.length ? matched : lookupProfiles.value
})
type ArrivalOutcome = 'reservation' | 'returning' | 'profile' | 'new'
/** What the lookup found, most useful first: a booking to check in, a returning guest, a known profile with no stays, or a new guest. */
const arrivalOutcome = computed<ArrivalOutcome | null>(() => {
  if (!arrivalMatches.value) return null
  if (arrivalMatches.value.length) return 'reservation'
  if (shownProfiles.value.some((profile) => profile.visits > 0)) return 'returning'
  return shownProfiles.value.length ? 'profile' : 'new'
})
const returningVisits = computed(() => Math.max(0, ...shownProfiles.value.map((profile) => profile.visits)))
function clearArrivalLookup() {
  arrivalFirstName.value = ''
  arrivalLastName.value = ''
  arrivalContact.value = ''
  arrivalLookupError.value = ''
  arrivalMatches.value = null
  lookupProfiles.value = []
}
function checkInFromLookup(reservation: Reservation) {
  const profile = profileFor(reservation)
  clearArrivalLookup()
  closeArrivalLookup(false)
  openArrival(reservation)
  if (profile) arrivalProfile.value = profile
}
function startWalkInFromLookup() {
  const firstName = arrivalFirstName.value.trim()
  const lastName = arrivalLastName.value.trim()
  const contact = arrivalContact.value.trim()
  const profiles = [...lookupProfiles.value]
  clearArrivalLookup()
  closeArrivalLookup(false)
  openWalkIn()
  walkInFirstName.value = firstName
  walkInLastName.value = lastName
  if (contact.includes('@')) walkInEmail.value = contact
  else if (contact) walkInPhone.value = contact
  walkInFromLookup.value = true
  // Link the profile whose phone or email matched, or the only profile with this name. The clerk can change it.
  returningCandidates.value = profiles
  linkWalkInGuest(profiles.find((profile) => profile.contact_match) || (profiles.length === 1 ? profiles[0]! : null))
}
const linkedWalkInGuest = computed(() => returningCandidates.value.find((guest) => guest.id === walkInGuestId.value) || null)
function linkWalkInGuest(guest: ApiGuestProfile | null) {
  walkInGuestId.value = guest?.id ?? null
  if (guest) {
    walkInFirstName.value = guest.first_name
    walkInLastName.value = guest.last_name
  }
}
function guestContact(guest: ApiGuestProfile) {
  return [guest.phone, guest.email, guest.nationality].filter(Boolean).join(' · ') || 'No phone or email on file'
}
function lookupMatchNote(reservation: Reservation) {
  if (reservation.status === 'In house') return `Already checked in${reservation.room && reservation.room !== 'Unassigned' ? ` to room ${reservation.room}` : ''}`
  if (reservation.checkIn > today) return `Booked from ${formatDate(reservation.checkIn)}. It can’t be checked in before then.`
  return reservation.checkIn < today ? `Late arrival, booked from ${formatDate(reservation.checkIn)}` : 'Arriving today'
}
// Any check-in panel shows the guest's profile, however it was opened.
watch(() => selectedArrival.value?.guestId, async () => {
  const id = selectedArrival.value ? guestIdOf(selectedArrival.value) : null
  if (!id) {
    arrivalProfile.value = null
    return
  }
  if (arrivalProfile.value?.id === id) return
  arrivalProfile.value = null
  try {
    const [profile] = await api.lookupGuests({ guest_id: id })
    if (selectedArrival.value && guestIdOf(selectedArrival.value) === id) arrivalProfile.value = profile || null
  } catch {
    // The profile is extra information; check-in works without it.
  }
})

// The walk-in rate starts at the room type's best available rate from the API.
watch(walkInRoom, (number) => {
  const rate = rateForRoomType(floorRooms.value.find((room) => room.number === number)?.type)
  if (rate) walkInRate.value = String(rate)
})
function addWalkInGuest(name: string) {
  const guest = name.trim()
  if (!guest || guest.toLowerCase() === walkInPrimaryName.value.toLowerCase() || walkInGuests.value.some((added) => added.toLowerCase() === guest.toLowerCase())) return
  walkInGuests.value.push(guest)
  walkInGuestSearch.value = ''
  walkInError.value = ''
}
function addNewWalkInGuest() {
  const firstName = walkInAdditionalFirstName.value.trim()
  const lastName = walkInAdditionalLastName.value.trim()
  if (!firstName || !lastName) {
    walkInError.value = 'Enter both first and last names for the additional guest.'
    return
  }
  addWalkInGuest(`${firstName} ${lastName}`)
  walkInAdditionalFirstName.value = ''
  walkInAdditionalLastName.value = ''
}
function removeWalkInGuest(index: number) {
  walkInGuests.value.splice(index, 1)
}
const busy = ref(false)
async function runBusy(task: () => Promise<unknown>) {
  if (busy.value) return
  busy.value = true
  try {
    await task()
  } finally {
    busy.value = false
  }
}
async function createWalkIn() {
  walkInError.value = ''
  const rate = Number(walkInRate.value)
  if (!walkInFirstName.value.trim() || !walkInLastName.value.trim() || !walkInCheckOut.value || walkInCheckOut.value <= today || !Number.isFinite(rate) || rate <= 0) {
    walkInError.value = 'Enter the guest’s first and last names, choose a future check-out date, and enter a valid nightly rate.'
    return
  }
  if (walkInThirdParty.value && !walkInPayer.value.trim()) {
    walkInError.value = 'Enter the third-party payer name.'
    return
  }
  if (walkInTaxExempt.value && !walkInTaxExemptionRef.value.trim()) {
    walkInError.value = 'Enter the tax exemption reference before applying an exemption.'
    return
  }
  const room = floorRooms.value.find((item) => item.number === walkInRoom.value)
  const roomType = roomTypes.value.find((type) => type.name === room?.type)
  if (walkInRoomConflict.value || !room?.id || !roomType) {
    walkInError.value = 'Choose a room that is available for these dates.'
    return
  }
  try {
    // A walk-in is a booking made and checked in on the spot: create it here, then check in below.
    const created = await api.createReservation({
      // A returning guest is booked on their existing profile, so their stay history stays in one place.
      ...(walkInGuestId.value
        ? { guest_id: walkInGuestId.value }
        : { guest: {
          first_name: walkInFirstName.value.trim(),
          last_name: walkInLastName.value.trim(),
          phone: walkInPhone.value.trim() || null,
          email: walkInEmail.value.trim() || null,
          nationality: walkInNationality.value.trim() || null,
        } }),
      room_type_id: roomType.id,
      room_id: room.id,
      check_in: today,
      check_out: walkInCheckOut.value,
      arrival_time: hotelTimeKey(),
      nightly_rate: rate,
      adults: 1 + walkInGuests.value.length,
      billing_type: walkInThirdParty.value ? 'Third party' : 'Guest',
      billing_name: walkInThirdParty.value ? walkInPayer.value.trim() : null,
      purpose: walkInPurpose.value,
      booking_source: walkInSource.value,
      is_tax_exempt: walkInTaxExempt.value,
      tax_exemption_reference: walkInTaxExempt.value ? walkInTaxExemptionRef.value.trim() : null,
      internal_notes: walkInPurposeDetails.value.trim() || null,
      special_requests: walkInSpecialRequests.value.trim() || null,
      status: 'Confirmed',
    })
    await loadFrontOffice()
    showWalkInForm.value = false
    openArrival(reservations.value.find((reservation) => reservation.apiId === created.id) || mapReservation(created))
    roomConfirmed.value = true
    roomReadyConfirmed.value = true
  } catch (error) {
    walkInError.value = apiErrorMessage(error, 'The walk-in could not be created.')
  }
}
async function confirmRoom() {
  roomError.value = ''
  roomMethodLabel.value = ''
  const arrival = selectedArrival.value
  if (!arrival?.apiId || !roomDraft.value) {
    roomError.value = 'Choose a room before confirming the assignment.'
    return
  }
  if (roomConflict.value) {
    roomError.value = 'This room is already assigned for overlapping dates. Choose another room.'
    return
  }
  if (selectedIsUpgrade.value && !upgradeReason.value) {
    roomError.value = `Room ${roomDraft.value} is not a ${reservationRoomType(arrival)} room. Choose an upgrade reason first.`
    return
  }
  if (!selectedRoomReady.value) {
    roomError.value = `Room ${roomDraft.value} is ${selectedRoomStatus.value.toLowerCase()}. Choose a room marked available after housekeeping.`
    return
  }
  if (arrival.room !== roomDraft.value) {
    const roomId = roomIdFor(roomDraft.value)
    const reservationId = arrival.apiId
    const reason = selectedIsUpgrade.value ? upgradeReason.value : undefined
    const error = roomId ? await saveAndReload(() => api.assignRoom(reservationId, roomId, reason)) : 'That room is not in the room list.'
    if (error) {
      roomError.value = error
      return
    }
  }
  roomConfirmed.value = true
}
async function autoAssignArrival() {
  roomError.value = ''
  const arrival = selectedArrival.value
  if (!arrival?.apiId) return
  const reservationId = arrival.apiId
  autoAssigning.value = true
  let assigned: { room?: { number: string | null; assignment_method?: { label: string } } } | undefined
  const error = await saveAndReload(async () => {
    const response = await api.autoAssignRoom(reservationId)
    assigned = response.data.data
  })
  autoAssigning.value = false
  const number = assigned?.room?.number
  if (error || !number) {
    roomError.value = error || 'No room was assigned.'
    return
  }
  roomDraft.value = number
  roomMethodLabel.value = assigned?.room?.assignment_method?.label || 'Automatic'
  roomConfirmed.value = true
}
async function takePayment() {
  paymentError.value = ''
  const arrival = selectedArrival.value
  const amount = Number(paymentAmount.value)
  if (!arrival?.apiId || !Number.isFinite(amount) || amount <= 0) {
    paymentError.value = 'Enter a payment amount greater than zero.'
    return
  }
  const reservationId = arrival.apiId
  // The server checks the balance, stamps your till and opens one automatically when cash is collected.
  const error = await saveAndReload(() => api.payReservation(reservationId, { window: deskWindows.value ? paymentWindow.value : 'A', method: paymentMethod.value, amount }))
  if (error) {
    paymentError.value = error
    return
  }
  if (selectedArrival.value) {
    paymentWindow.value = defaultPaymentWindow(selectedArrival.value)
    paymentAmount.value = paymentLimit.value.toFixed(2)
  }
  if (showCheckoutConfirm.value && checkoutAllowed.value) checkoutError.value = ''
}
async function takeSigningDeposit() {
  signingDepositError.value = ''
  const reservation = selectedArrival.value
  const amount = Math.round(Number(signingDepositAmount.value) * 100) / 100
  if (!reservation?.apiId || !isCashBasisReservation(reservation)) {
    signingDepositError.value = 'Signing deposits are only recorded for cash-basis reservations.'
    return
  }
  if (!Number.isFinite(amount) || amount <= 0) {
    signingDepositError.value = 'Enter a signing deposit greater than zero.'
    return
  }
  // A deposit is a payment on the guest's window ahead of the charges it will cover.
  const reservationId = reservation.apiId
  const error = await saveAndReload(() => api.payReservation(reservationId, { window: 'A', method: signingDepositMethod.value, amount, reference: 'Signing deposit' }))
  if (error) {
    signingDepositError.value = error
    return
  }
  signingDepositAmount.value = ''
}
async function addNight() {
  const arrival = selectedArrival.value
  if (!arrival?.apiId || !selectedInHouse.value) return
  const reservationId = arrival.apiId
  extensionError.value = await saveAndReload(() => api.extendStay(reservationId, 1))
  if (!extensionError.value) {
    deskNotice.value = `${arrival.guest} extended to ${formatDate(nextDate(arrival.checkOut))}. Night audit posts the extra night.`
    window.setTimeout(() => { deskNotice.value = '' }, 5000)
  }
}
async function postCharge() {
  chargeError.value = ''
  const arrival = selectedArrival.value
  const amount = Number(chargeAmount.value)
  if (!arrival?.apiId || !chargeDescription.value.trim() || !Number.isFinite(amount) || amount <= 0) {
    chargeError.value = 'Enter a charge description and amount greater than zero.'
    return
  }
  const chargeTotal = outletChargeTotal(arrival, amount)
  if (!canSignOutletCharge(arrival, chargeTotal)) {
    chargeError.value = `This guest cannot sign ${peso(chargeTotal)}. Collect a signing deposit or ask the guest to pay now.`
    return
  }
  // Routing on the server decides which billing window the charge lands on.
  const reservationId = arrival.apiId
  const error = await saveAndReload(() => api.postCharge(reservationId, { description: chargeDescription.value.trim(), amount }))
  if (error) {
    chargeError.value = error
    return
  }
  chargeAmount.value = ''
  showChargeForm.value = false
}
async function applyDiscount() {
  discountError.value = ''
  const arrival = selectedArrival.value
  const amount = Number(discountAmount.value)
  if (!arrival?.apiId || !Number.isFinite(amount) || amount <= 0 || !discountReason.value.trim()) {
    discountError.value = 'Enter a valid discount amount and reason.'
    return
  }
  const reservationId = arrival.apiId
  discountError.value = await saveAndReload(() => api.applyDiscount(reservationId, amount, discountReason.value.trim()))
  if (!discountError.value) showDiscountForm.value = false
}
async function clearDiscount() {
  const arrival = selectedArrival.value
  if (!arrival?.apiId) return
  const reservationId = arrival.apiId
  discountError.value = await saveAndReload(() => api.removeDiscount(reservationId))
  if (discountError.value) return
  discountAmount.value = ''
  discountReason.value = ''
  showDiscountForm.value = false
  extensionError.value = ''
}
async function scheduleWakeUpCall() {
  wakeUpError.value = ''
  const arrival = selectedArrival.value
  if (!arrival?.apiId || !wakeUpDate.value || !wakeUpTime.value) {
    wakeUpError.value = 'Choose a date and time for the wake-up call.'
    return
  }
  if (wakeUpDate.value < today || wakeUpDate.value >= arrival.checkOut) {
    wakeUpError.value = 'Choose a date during the guest’s stay.'
    return
  }
  const reservationId = arrival.apiId
  wakeUpError.value = await saveAndReload(() => api.scheduleWakeUpCall(reservationId, wakeUpDate.value, wakeUpTime.value, wakeUpNote.value.trim() || undefined))
  if (wakeUpError.value) return
  showWakeUpForm.value = false
  wakeUpNote.value = ''
}
function printRegistration() {
  if (!selectedArrival.value) return
  registrationPrinted.value = true
  window.print()
}
async function completeCheckIn() {
  const arrival = selectedArrival.value
  if (!canCheckIn.value || !arrival?.apiId) return
  const reservationId = arrival.apiId
  checkInError.value = ''
  try {
    // The server re-checks everything: business date, a vacant clean room, ID, guarantee and key.
    await api.checkIn(reservationId, {
      identity_type: identityType.value,
      identity_reference: arrival.guestIdNumber || null,
      identity_verified: identityVerified.value,
      key_issued: keyIssued.value,
      payment_guarantee: paymentGuarantee.value || 'Not required',
      guarantee_reference: guaranteeReference.value.trim() || null,
    })
    if (leaveBalanceOnAccount.value) await api.updateReservation(reservationId, { balance_on_account_approved: true })
  } catch (error) {
    checkInError.value = apiErrorMessage(error, 'Check-in failed.')
    return
  }
  await loadFrontOffice().catch(() => undefined)
  deskNotice.value = `${arrival.guest} checked in to room ${roomDraft.value || arrival.room}.`
  selectedArrival.value = null
  window.setTimeout(() => { deskNotice.value = '' }, 5000)
}
function showDeskNotice(message: string) {
  deskNotice.value = message
  window.setTimeout(() => { if (deskNotice.value === message) deskNotice.value = '' }, 5000)
}
/** From the departures list: open the stay with the checkout summary showing. */
function openCheckout(reservation: Reservation) {
  openArrival(reservation)
  prepareCheckout()
}
const selectedLeavesEarly = computed(() => Boolean(selectedArrival.value && isEarlyDeparture(selectedArrival.value, today)))
function prepareCheckout() {
  showCheckoutConfirm.value = true
  checkoutError.value = checkoutAllowed.value ? '' : deskWindows.value
    ? 'Collect window A from the guest. Window B can only stay open on an approved company account.'
    : 'Collect the full balance or confirm that the approved company account will cover it.'
}
async function completeCheckout() {
  const arrival = selectedArrival.value
  if (!arrival?.apiId || !selectedInHouse.value) return
  if (!checkoutAllowed.value) {
    checkoutError.value = deskWindows.value ? 'Collect window A from the guest before checkout.' : 'Collect the full balance or confirm that the approved company account will cover it.'
    return
  }
  const reservationId = arrival.apiId
  const companyBalance = deskWindows.value ? deskWindows.value.B.balance : 0
  const refund = arrival.serverFolios?.A?.credit || 0
  // The server settles the stay: the company's unpaid window becomes an invoice on its city ledger, and the room goes to housekeeping.
  const early = isEarlyDeparture(arrival, today)
  checkoutError.value = await saveAndReload(() => api.checkOut(reservationId))
  if (checkoutError.value) return
  deskNotice.value = `${early ? 'Early check-out: ' : ''}Room ${arrival.room} is checked out and waiting for housekeeping.${companyBalance > 0.005 ? ` ${peso(companyBalance)} moved to ${arrival.billingPerson}’s city ledger.` : ''}${refund > 0.005 ? ` Refund ${peso(refund)} of unused deposit to the guest.` : ''}`
  selectedArrival.value = null
  showCheckoutConfirm.value = false
  window.setTimeout(() => { deskNotice.value = '' }, 5000)
}

const confirmedDailyArrivals = computed(() => reservations.value
  .filter((reservation) => reservation.checkIn === today && reservation.status === 'Confirmed')
  .sort((a, b) => a.arrivalTime.localeCompare(b.arrivalTime) || a.guest.localeCompare(b.guest)))
// Guests still in house on or after their check-out date: the desk must check them out. Overdue ones first.
const checkoutAlerts = computed(() => reservations.value
  .filter((reservation) => reservation.status === 'In house' && reservation.checkOut <= today)
  .sort((a, b) => a.checkOut.localeCompare(b.checkOut) || a.room.localeCompare(b.room, undefined, { numeric: true })))
const cashBasisAlerts = computed(() => reservations.value.filter((reservation) => reservation.status === 'In house'
  && isCashBasisReservation(reservation)
  && !hasSponsorSigningAuthorization(reservation)
  && ((reservation.cashBasisDepositBalance || 0) <= 0 || Boolean(reservation.cashBasisDepositAlert))))
const tomorrow = nextDate(today)
// Pre-arrival: the evening shift prepares tomorrow's arrivals so check-in is quick.
const arrivalRoomProblems = computed(() => [
  ...confirmedDailyArrivals.value.filter((reservation) => assignedRoomProblem(reservation)),
  ...reservations.value.filter((reservation) => reservation.checkIn === tomorrow && ['Confirmed', 'Pending'].includes(reservation.status) && assignedRoomProblem(reservation, false)),
])

// After every save the reservations are reloaded from the API; keep the open stay pointing at its fresh copy.
watch(reservations, (list) => {
  if (selectedArrival.value) selectedArrival.value = list.find((reservation) => reservation.apiId === selectedArrival.value?.apiId) || null
})

// Opened from the Reservations page (/desk?open=RES-0001): go straight to that booking's check-in or stay panel.
const deskRoute = useRoute()
const deskRouter = useRouter()
watch([() => deskRoute.query.open, () => reservations.value.length], () => {
  const id = typeof deskRoute.query.open === 'string' ? deskRoute.query.open : ''
  const target = id ? reservations.value.find((reservation) => reservation.id === id) : undefined
  if (!target) return
  openArrival(target)
  void deskRouter.replace({ query: { ...deskRoute.query, open: undefined } })
}, { immediate: true })
// Embedded in the front desk page, which shows its own header and opens the lookup through openArrivalLookup.
defineProps<{ embedded?: boolean }>()
defineExpose({ openArrivalLookup })
</script>

<template>
  <section class="[--plum:#35004b] [--plum-soft:#f1e9f5] [--ink:#22182a] [--muted:#675e70] [--line:#e6e0eb] [--canvas:#f7f5f9] text-[var(--ink)] [&_button:focus-visible]:outline-2 [&_button:focus-visible]:outline-[var(--plum)] [&_button:focus-visible]:outline-offset-[2px] [&_input:focus-visible]:outline-2 [&_input:focus-visible]:outline-[var(--plum)] [&_input:focus-visible]:outline-offset-[2px]">
    <!-- On the front desk page, the page header carries the title, date and Guest arrival button instead. -->
    <header v-if="!embedded" class="flex flex-wrap items-center justify-between gap-[8px]">
      <div>
        <h1 class="text-3xl leading-[1.15] font-bold tracking-[-0.02em] text-[var(--plum)]">Front desk</h1>
        <p class="mt-[6px] flex items-center gap-[6px] text-base text-[var(--muted)]"><Clock3 :size="15" aria-hidden="true" /> {{ formatHotelDate(today, { weekday: 'long', day: 'numeric', month: 'long' }) }}</p>
      </div>
      <button ref="arrivalLookupTrigger" type="button" class="ml-auto inline-flex h-[40px] items-center gap-[8px] rounded-sm bg-[#35004b] px-[16px] text-sm font-semibold text-white hover:bg-[#4a0a66]" aria-haspopup="dialog" @click="openArrivalLookup"><LogIn :size="16" aria-hidden="true" /> Guest arrival</button>
    </header>

    <div v-if="deskNotice" role="status" aria-live="polite" class="mt-[16px] flex items-center gap-[8px] rounded-sm bg-[#e6f3ec] p-[10px_14px] text-sm text-[#17603f]"><Check :size="16" />{{ deskNotice }}</div>

    <!-- Guest at the desk: find their booking by name, or start a walk-in. Opened from the header button. -->
    <div v-if="showArrivalLookup" class="fixed inset-0 z-[60] flex items-start justify-center overflow-y-auto bg-[rgb(24_34_39_/_38%)] p-[16px] pt-[8vh]" @click.self="closeArrivalLookup()" @keydown.esc="closeArrivalLookup()">
    <section class="w-[min(100%,_760px)] rounded-[10px] border border-[#e8e0ef] bg-white p-[20px_22px] shadow-[0_24px_70px_rgb(35_25_45_/_24%)]" role="dialog" aria-modal="true" aria-labelledby="guest-arrival-title">
      <div class="flex items-start justify-between gap-[12px]">
        <h2 id="guest-arrival-title" class="flex items-center gap-[8px] text-lg font-semibold text-(--plum)"><LogIn :size="18" aria-hidden="true" /> Guest arrival</h2>
        <button type="button" class="rounded-sm p-1.5 text-[#84908f] hover:bg-[#f1f3ef]" aria-label="Close guest arrival" @click="closeArrivalLookup()"><X :size="16" /></button>
      </div>
      <p class="mt-[4px] text-sm text-(--muted)">Ask for the guest’s first and last name. You’ll see whether they have a reservation, a booking history, or are a new guest.</p>
      <form class="mt-[12px] flex flex-wrap items-end gap-[10px]" @submit.prevent="lookUpArrival">
        <label class="block min-w-[180px] flex-1 text-sm font-semibold text-[#675e70]">First name<input ref="arrivalFirstNameInput" v-model="arrivalFirstName" class="mt-[6px] block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" autocomplete="off" /></label>
        <label class="block min-w-[180px] flex-1 text-sm font-semibold text-[#675e70]">Last name<input v-model="arrivalLastName" class="mt-[6px] block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" autocomplete="off" /></label>
        <label class="block min-w-[200px] flex-1 text-sm font-semibold text-[#675e70]">Phone or email <span class="font-normal">(optional)</span><input v-model="arrivalContact" class="mt-[6px] block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" autocomplete="off" placeholder="Tells same-name guests apart" /></label>
        <button type="submit" class="inline-flex h-[40px] items-center gap-[6px] rounded-sm bg-[#35004b] px-[16px] text-sm font-semibold text-white hover:bg-[#4a0a66] disabled:opacity-60" :disabled="arrivalLookingUp"><LoaderCircle v-if="arrivalLookingUp" :size="15" class="animate-spin" /><Search v-else :size="15" /> Find booking</button>
        <button v-if="arrivalMatches || arrivalFirstName || arrivalLastName" type="button" class="h-[40px] rounded-sm px-[10px] text-sm text-(--muted) hover:bg-[#f7f5f9]" @click="clearArrivalLookup">Clear</button>
      </form>
      <p v-if="arrivalLookupError" role="alert" class="mt-[8px] text-sm text-[#9c4343]">{{ arrivalLookupError }}</p>
      <div v-if="arrivalMatches" class="mt-[14px] space-y-[12px]">
        <!-- What was found for this name, at a glance. -->
        <div class="flex flex-wrap items-center gap-[8px]" role="status">
          <span class="text-sm font-semibold">{{ arrivalFirstName }} {{ arrivalLastName }}:</span>
          <span class="rounded-sm px-[8px] py-[3px] text-sm font-semibold" :class="arrivalMatches.length ? 'bg-[#e3f1f3] text-[#1d6e78]' : 'bg-[#f1eff3] text-[#6b6373]'">{{ arrivalMatches.length ? (arrivalMatches.length === 1 ? 'Has a reservation' : `${arrivalMatches.length} reservations`) : 'No reservation' }}</span>
          <span v-if="arrivalOutcome === 'returning' || (arrivalOutcome === 'reservation' && returningVisits > 0)" class="rounded-sm bg-[#efe9f7] px-[8px] py-[3px] text-sm font-semibold text-[#6a4a9c]">Returning guest · {{ returningVisits }} past stay{{ returningVisits === 1 ? '' : 's' }}</span>
          <span v-else-if="shownProfiles.length" class="rounded-sm bg-[#f1eff3] px-[8px] py-[3px] text-sm font-semibold text-[#6b6373]">Guest profile on file · no past stays</span>
          <span v-else class="rounded-sm bg-[#fbf0de] px-[8px] py-[3px] text-sm font-semibold text-[#8a5306]">New guest · no booking history</span>
        </div>

        <!-- Reservations under this name -->
        <div v-if="arrivalMatches.length">
          <p class="text-sm font-semibold text-(--muted)">Reservation{{ arrivalMatches.length === 1 ? '' : 's' }}<template v-if="arrivalMatches.length > 1">: confirm which one with the guest’s phone or email</template></p>
          <ul class="mt-[6px] divide-y divide-[#eee8f2] rounded-sm border border-(--line)">
            <li v-for="reservation in arrivalMatches" :key="`lookup-${reservation.id}`" class="flex flex-wrap items-center justify-between gap-[10px] p-[10px_12px]">
              <div class="min-w-0">
                <p class="text-base font-semibold">{{ reservation.guest }} <span class="text-sm font-normal text-(--muted)">{{ reservation.id }}</span><span v-if="Number(profileFor(reservation)?.unpaid_balance) > 0" class="ml-[6px] rounded-xs bg-[#fbe7ea] px-[6px] py-[1px] text-xs font-semibold text-[#8f1d31]">Unpaid balance</span></p>
                <p class="text-sm text-(--muted)">{{ formatDate(reservation.checkIn) }} – {{ formatDate(reservation.checkOut) }} · {{ reservationRoomType(reservation) }}<template v-if="reservation.guestPhone || reservation.guestEmail"> · {{ [reservation.guestPhone, reservation.guestEmail].filter(Boolean).join(' · ') }}</template></p>
                <p class="text-sm" :class="reservation.checkIn > today ? 'text-[#a8650a]' : 'text-[#1d6e78]'">{{ lookupMatchNote(reservation) }}</p>
              </div>
              <button v-if="isDueForCheckIn(reservation)" class="rounded-sm bg-[#35004b] px-[12px] py-[7px] text-sm font-semibold text-white hover:bg-[#4a0a66]" @click="checkInFromLookup(reservation)">Check in</button>
              <button v-else-if="reservation.status === 'In house'" class="inline-flex items-center gap-[6px] rounded-sm border border-(--line) bg-white px-[12px] py-[7px] text-sm font-medium text-(--plum) hover:border-(--plum)" @click="checkInFromLookup(reservation)">Manage stay</button>
            </li>
          </ul>
        </div>

        <!-- Booking history (guest profile) -->
        <div v-if="shownProfiles.length" class="space-y-[8px]">
          <p class="text-sm font-semibold text-(--muted)">Booking history<template v-if="shownProfiles.length > 1"> · {{ shownProfiles.length }} guests with this name: ask for a phone or email to tell them apart</template></p>
          <GuestProfileCard v-for="profile in shownProfiles.slice(0, 3)" :key="`profile-${profile.id}`" :profile="profile" />
        </div>
        <p v-else class="rounded-sm bg-[#fbf0de] px-[12px] py-[8px] text-sm text-[#8a5306]">No guest profile or past bookings under this name. A walk-in will create a new guest profile.</p>

        <div class="flex flex-wrap gap-[8px]">
          <button v-if="!arrivalMatches.some(isDueForCheckIn)" class="inline-flex items-center gap-[6px] rounded-sm bg-[#35004b] px-[12px] py-[7px] text-sm font-semibold text-white hover:bg-[#4a0a66]" @click="startWalkInFromLookup"><Plus :size="14" /> Create walk-in</button>
          <button v-else class="inline-flex items-center gap-[6px] rounded-sm border border-(--line) bg-white px-[12px] py-[7px] text-sm font-medium text-(--plum) hover:border-(--plum)" @click="startWalkInFromLookup"><Plus :size="14" /> Not this booking: new walk-in</button>
        </div>
      </div>
    </section>
    </div>

    <!-- Things that need fixing before the guest notices. -->
    <section v-if="checkoutAlerts.length || arrivalRoomProblems.length || cashBasisAlerts.length" class="mt-[20px] rounded-sm bg-[#fdf6f7] p-[14px_16px] [&_ul]:mt-[8px] [&_ul]:divide-y [&_ul]:divide-[#f3e3e6] [&_li]:flex [&_li]:flex-wrap [&_li]:items-center [&_li]:justify-between [&_li]:gap-[10px] [&_li]:py-[9px] [&_li]:text-sm [&_li_p]:before:mr-[8px] [&_li_p]:before:inline-block [&_li_p]:before:size-[9px] [&_li_p]:before:rounded-xs [&_li_p]:before:bg-[var(--tone)] [&_li_p]:before:align-middle" aria-labelledby="desk-attention-title">
      <h2 id="desk-attention-title" class="flex items-center gap-[8px] text-base font-semibold text-[#8f1d31]"><CircleAlert :size="17" aria-hidden="true" /> Needs attention</h2>
      <ul>
        <li v-for="reservation in checkoutAlerts" :key="`checkout-${reservation.id}`" class="[--tone:#b4233c] [--tone-soft:#fbe7ea]">
          <p><strong>{{ reservation.guest }}</strong> in room {{ reservation.room }} <template v-if="reservation.checkOut < today">was due to check out on {{ formatDate(reservation.checkOut) }} and is still in house</template><template v-else>is due to check out today</template>. Check the guest out or extend the stay.</p>
          <button class="rounded-sm border border-[var(--line)] bg-white px-[12px] py-[7px] text-sm font-medium whitespace-nowrap text-[var(--plum)] hover:border-[var(--plum)] hover:bg-[var(--plum-soft)] justify-self-end" @click="openArrival(reservation)">Check out</button>
        </li>
        <li v-for="reservation in arrivalRoomProblems" :key="`room-problem-${reservation.id}`" class="[--tone:#b4233c] [--tone-soft:#fbe7ea]">
          <p><strong>{{ reservation.guest }}</strong> arrives {{ reservation.checkIn === today ? 'today' : formatDate(reservation.checkIn) }}, but room {{ reservation.room }} is {{ assignedRoomProblem(reservation, reservation.checkIn === today).toLowerCase() }}.</p>
          <button class="rounded-sm border border-[var(--line)] bg-white px-[12px] py-[7px] text-sm font-medium whitespace-nowrap text-[var(--plum)] hover:border-[var(--plum)] hover:bg-[var(--plum-soft)] justify-self-end" v-if="reservation.checkIn === today" @click="openArrival(reservation)">Reassign room</button>
        </li>
        <li v-for="reservation in cashBasisAlerts" :key="`cash-basis-${reservation.id}`" class="[--tone:#a8650a] [--tone-soft:#fbf0de]">
          <p><strong>{{ reservation.guest }}</strong> in room {{ reservation.room }} has no signing deposit, so they can’t charge meals or laundry to the room. Available: {{ peso(reservation.cashBasisDepositBalance || 0) }}.</p>
          <button class="rounded-sm border border-[var(--line)] bg-white px-[12px] py-[7px] text-sm font-medium whitespace-nowrap text-[var(--plum)] hover:border-[var(--plum)] hover:bg-[var(--plum-soft)] justify-self-end" @click="openArrival(reservation)">Record deposit</button>
        </li>
      </ul>
    </section>

    <DeskBoard :today="today" @open="openArrival" @checkout="openCheckout" @walk-in="openWalkIn" />
  </section>

  <div v-if="showWalkInForm" class="fixed inset-0 z-[60] flex items-center justify-center overflow-y-auto bg-[rgb(24_34_39_/_38%)] p-[16px]" @click.self="showWalkInForm = false">
    <section class="flex h-[min(calc(100vh_-_32px),_820px)] w-[min(100%,_880px)] flex-col overflow-hidden rounded-[10px] border border-[#e8e0ef] bg-[#fffdfb] shadow-[0_24px_70px_rgb(35_25_45_/_24%)]" role="dialog" aria-modal="true" aria-labelledby="walkin-title">
      <header class="flex shrink-0 items-start justify-between gap-4 border-b border-[#e9ece7] px-6 py-4">
        <div>
          <p class="text-xs font-medium uppercase tracking-[0.12em] text-[#675e70]">Front desk · same-day stay</p>
          <h2 id="walkin-title" class="mt-1 font-serif text-2xl text-[#30243e]">New walk-in</h2>
          <p class="mt-1 text-sm text-[#7e8a8e]">Book the guest for tonight, then continue to check-in.</p>
          <p v-if="walkInFromLookup" class="mt-2 rounded-sm bg-[#fbf0de] px-3 py-1.5 text-sm text-[#8a5306]">No booking found for {{ walkInFirstName }} {{ walkInLastName }}. Creating a walk-in.</p>
          <div v-if="returningCandidates.length" class="mt-2 rounded-sm border border-[#e0d2ec] bg-[#f7f2fb] px-3 py-2 text-sm text-[#4a3a5c]">
            <p class="font-semibold text-[#583b78]">{{ returningCandidates.length === 1 ? 'Returning guest found' : `${returningCandidates.length} guest profiles with this name. Ask for their phone or email.` }}</p>
            <ul class="mt-1 space-y-1">
              <li v-for="guest in returningCandidates" :key="guest.id">
                <label class="flex cursor-pointer items-start gap-2">
                  <input type="radio" name="walkin-guest-profile" class="mt-[3px] accent-[#35004b]" :checked="walkInGuestId === guest.id" @change="linkWalkInGuest(guest)" />
                  <span><strong>{{ guest.first_name }} {{ guest.last_name }}</strong> · {{ guestContact(guest) }}<span v-if="guest.contact_match" class="ml-1 rounded-xs bg-[#e6f3ec] px-1 text-xs font-semibold text-[#1f7a55]">Phone/email matches</span><span class="block text-[#675e70]">{{ guest.visits ? `${guest.visits} previous stay${guest.visits === 1 ? '' : 's'}` : 'No completed stays yet' }}</span></span>
                </label>
              </li>
              <li>
                <label class="flex cursor-pointer items-center gap-2">
                  <input type="radio" name="walkin-guest-profile" class="accent-[#35004b]" :checked="walkInGuestId === null" @change="linkWalkInGuest(null)" />
                  <span>{{ returningCandidates.length === 1 ? 'Not this person: create a new guest profile' : 'None of these: create a new guest profile' }}</span>
                </label>
              </li>
            </ul>
            <p v-if="linkedWalkInGuest" class="mt-1 text-[#675e70]">This stay will be added to {{ linkedWalkInGuest.first_name }} {{ linkedWalkInGuest.last_name }}’s guest history.</p>
          </div>
          <GuestProfileCard v-if="linkedWalkInGuest" :profile="linkedWalkInGuest" class="mt-2" />
        </div>
        <button class="rounded-sm p-1.5 text-[#84908f] hover:bg-[#f1f3ef]" aria-label="Close walk-in form" @click="showWalkInForm = false"><X :size="16" /></button>
      </header>

      <div class="grid min-h-0 flex-1 grid-cols-1 overflow-y-auto md:grid-cols-[1fr_280px]">
        <div class="space-y-7 px-6 py-5">

          <!-- 1. Guests -->
          <div class="space-y-3">
            <div class="flex items-center gap-2"><span class="flex size-6 items-center justify-center rounded-full bg-[#35004b] text-xs font-semibold text-white">1</span><h3 class="text-base font-semibold text-[#30243e]">Guests</h3></div>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
              <label class="block text-sm font-semibold text-[#675e70]">First name <span class="text-[#a25454]">*</span><input v-model="walkInFirstName" :readonly="Boolean(walkInGuestId)" :title="walkInGuestId ? 'Name from the guest profile' : undefined" class="mt-[6px] block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" autocomplete="given-name" placeholder="First name" /></label>
              <label class="block text-sm font-semibold text-[#675e70]">Last name <span class="text-[#a25454]">*</span><input v-model="walkInLastName" :readonly="Boolean(walkInGuestId)" :title="walkInGuestId ? 'Name from the guest profile' : undefined" class="mt-[6px] block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" autocomplete="family-name" placeholder="Last name" /></label>
            </div>
            <!-- A new guest profile keeps contact details, so the guest is recognised next time. -->
            <div v-if="!walkInGuestId" class="grid grid-cols-1 gap-3 sm:grid-cols-3">
              <label class="block text-sm font-semibold text-[#675e70]">Phone<input v-model="walkInPhone" class="mt-[6px] block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" autocomplete="off" inputmode="tel" /></label>
              <label class="block text-sm font-semibold text-[#675e70]">Email<input v-model="walkInEmail" class="mt-[6px] block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" autocomplete="off" type="email" /></label>
              <label class="block text-sm font-semibold text-[#675e70]">Nationality<input v-model="walkInNationality" class="mt-[6px] block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" autocomplete="off" /></label>
            </div>
            <label class="block text-sm font-semibold text-[#675e70]">Returning guest<input v-model="walkInGuestSearch" class="mt-[6px] block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" autocomplete="off" placeholder="Search previous guests by name to add them" /></label>
            <div v-if="existingGuestSuggestions.length" class="rounded-sm border border-[#e8e0ef] bg-white p-1">
              <button v-for="guest in existingGuestSuggestions" :key="guest" class="flex w-full items-center justify-between rounded-[4px] px-[10px] py-[7px] text-left text-sm text-[#5f5667] hover:bg-[#f7f2fb] hover:text-[#583b78]" @click="addWalkInGuest(guest)">{{ guest }}<span class="font-semibold text-[#785ba0]">Add</span></button>
            </div>
            <div v-if="walkInGuests.length" class="flex flex-wrap gap-2">
              <span v-for="(guest, index) in walkInGuests" :key="guest" class="inline-flex items-center gap-[6px] rounded-[99px] border border-[#e2d6ed] bg-white py-[4px] pl-[10px] pr-[6px] text-sm text-[#59446d]">{{ guest }}<button class="text-[#89799a] hover:text-[#583b78]" :aria-label="`Remove ${guest}`" @click="removeWalkInGuest(index)"><X :size="12" /></button></span>
            </div>
            <div class="rounded-sm border border-dashed border-[#d9c8e8] bg-[#fbf7ff] p-3">
              <p class="text-sm font-semibold text-[#67547a]">Add another guest <span class="font-normal text-[#8c7aa0]">(counts toward the number of adults)</span></p>
              <div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-[1fr_1fr_auto]">
                <label class="block text-sm font-semibold text-[#675e70]">First name<input v-model="walkInAdditionalFirstName" class="mt-[6px] block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" autocomplete="off" placeholder="First name" /></label>
                <label class="block text-sm font-semibold text-[#675e70]">Last name<input v-model="walkInAdditionalLastName" class="mt-[6px] block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" autocomplete="off" placeholder="Last name" /></label>
                <button class="inline-flex h-[40px] items-center justify-center gap-[4px] self-end rounded-[5px] border border-[#d9c8e8] bg-white px-[12px] text-sm font-semibold text-[#65428e] hover:bg-[#f5eefb]" @click="addNewWalkInGuest"><Plus :size="13" /> Add guest</button>
              </div>
            </div>
          </div>

          <!-- 2. Room and dates -->
          <div class="space-y-3">
            <div class="flex items-center gap-2"><span class="flex size-6 items-center justify-center rounded-full bg-[#35004b] text-xs font-semibold text-white">2</span><h3 class="text-base font-semibold text-[#30243e]">Room and dates</h3></div>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
              <label class="block text-sm font-semibold text-[#675e70]">Room<select v-model="walkInRoom" class="mt-[6px] block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none"><option value="" disabled>Select an available room</option><option v-for="room in availableWalkInRooms" :key="room" :value="room">Room {{ room }}</option></select></label>
              <label class="block text-sm font-semibold text-[#675e70]">Nightly rate (₱)<input v-model="walkInRate" type="number" min="0.01" step="0.01" class="mt-[6px] block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" /><span class="mt-1 block text-xs font-normal text-[#8c8492]">Starts at the room type’s best available rate.</span></label>
              <label class="block text-sm font-semibold text-[#675e70]">Check-in<input :value="today" type="date" class="mt-[6px] block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-[#f4f2f5] px-[10px] text-sm font-normal text-[#5f5667]" disabled /><span class="mt-1 block text-xs font-normal text-[#8c8492]">Walk-ins check in today.</span></label>
              <label class="block text-sm font-semibold text-[#675e70]">Check-out<input v-model="walkInCheckOut" type="date" :min="nextDate(today)" class="mt-[6px] block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" /></label>
            </div>
            <p v-if="availableWalkInRooms.length === 0" class="text-sm text-[#a25454]">No rooms are available for the selected stay dates.</p>
          </div>

          <!-- 3. Billing and notes -->
          <div class="space-y-3">
            <div class="flex items-center gap-2"><span class="flex size-6 items-center justify-center rounded-full bg-[#35004b] text-xs font-semibold text-white">3</span><h3 class="text-base font-semibold text-[#30243e]">Billing and purpose</h3></div>
            <div class="flex flex-wrap items-center gap-2">
              <span class="text-sm font-semibold text-[#675e70]">Who pays</span>
              <button class="rounded-[5px] border px-[12px] py-[7px] text-sm" :class="!walkInThirdParty ? 'border-[#35004b] bg-[#f2ebf8] font-semibold text-[#35004b]' : 'border-[#e6e0eb] bg-white text-[#675e70]'" :aria-pressed="!walkInThirdParty" @click="walkInThirdParty = false">Guest pays</button>
              <button class="rounded-[5px] border px-[12px] py-[7px] text-sm" :class="walkInThirdParty ? 'border-[#35004b] bg-[#f2ebf8] font-semibold text-[#35004b]' : 'border-[#e6e0eb] bg-white text-[#675e70]'" :aria-pressed="walkInThirdParty" @click="walkInThirdParty = true">Third party pays</button>
            </div>
            <label v-if="walkInThirdParty" class="block text-sm font-semibold text-[#675e70]">Third-party payer<input v-model="walkInPayer" class="mt-[6px] block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" placeholder="Company or payer name" /></label>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
              <label class="block text-sm font-semibold text-[#675e70]">Purpose of stay<select v-model="walkInPurpose" class="mt-[6px] block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none"><option>Leisure</option><option>Business</option><option>Group</option></select></label>
              <label class="block text-sm font-semibold text-[#675e70]">Booking source<select v-model="walkInSource" class="mt-[6px] block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none"><option>Walk-in</option><option>Phone</option><option>Hotel website</option><option>Travel agent</option><option>Other</option></select></label>
            </div>
            <label class="block text-sm font-semibold text-[#675e70]">Notes for the desk<input v-model="walkInPurposeDetails" class="mt-[6px] block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" placeholder="Reason for stay or internal notes" /></label>
            <label class="block text-sm font-semibold text-[#675e70]">Special requests<textarea v-model="walkInSpecialRequests" rows="2" maxlength="1000" class="mt-[6px] block w-full rounded-sm border border-[#e6e0eb] bg-white px-[10px] py-2 text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" placeholder="Cot, twin beds, late check-out, dietary needs…" /></label>
            <div class="rounded-sm border border-[#eee3c8] bg-[#fffaf0] p-3">
              <label class="flex items-center justify-between gap-3 text-sm font-semibold text-[#6d5832]"><span>Tax exempt<span class="block text-xs font-normal text-[#8e7952]">Only with an approved exemption reference.</span></span><input v-model="walkInTaxExempt" type="checkbox" class="size-4 accent-[#7047a8]" /></label>
              <label v-if="walkInTaxExempt" class="mt-3 block text-sm font-semibold text-[#675e70]">Exemption reference<input v-model="walkInTaxExemptionRef" class="mt-[6px] block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" placeholder="Certificate or approval number" /></label>
            </div>
          </div>
        </div>

        <!-- Live summary -->
        <aside class="border-t border-[#e9ece7] bg-[#f8f6f9] px-5 py-5 md:border-l md:border-t-0">
          <h3 class="text-sm font-semibold uppercase tracking-[0.08em] text-[#675e70]">Booking summary</h3>
          <dl class="mt-3 space-y-3 text-sm">
            <div><dt class="text-[#8c8492]">Guests</dt><dd class="font-medium text-[#30243e]">{{ [walkInPrimaryName, ...walkInGuests].filter(Boolean).join(', ') || 'No guest yet' }}</dd></div>
            <div><dt class="text-[#8c8492]">Pays</dt><dd class="font-medium text-[#30243e]">{{ walkInThirdParty ? (walkInPayer.trim() || 'Third party (name needed)') : 'Guest' }}</dd></div>
            <div><dt class="text-[#8c8492]">Stay</dt><dd class="font-medium text-[#30243e]">Room {{ walkInRoom || '—' }} · {{ walkInNights }} night{{ walkInNights === 1 ? '' : 's' }}</dd><dd class="text-[#6f6675]">{{ formatDate(today) }} – {{ formatDate(walkInCheckOut) }}</dd></div>
          </dl>
          <div class="mt-4 space-y-2 border-t border-[#e4dde8] pt-4 text-sm text-[#5f5667]">
            <div class="flex justify-between"><span>Room × {{ walkInNights }} night{{ walkInNights === 1 ? '' : 's' }}</span><span>{{ peso(walkInSubtotal) }}</span></div>
            <div class="flex justify-between"><span>VAT {{ walkInTaxExempt ? '(exempt)' : `(${Math.round(vatRate * 100)}%)` }}</span><span>{{ peso(walkInVat) }}</span></div>
            <div class="flex justify-between border-t border-[#e4dde8] pt-2 text-base font-semibold text-[#30243e]"><span>Estimated total</span><span>{{ peso(walkInSubtotal + walkInVat) }}</span></div>
          </div>
          <ul class="mt-4 space-y-2 border-t border-[#e4dde8] pt-4 text-sm">
            <li v-for="check in walkInChecks.filter((item) => item.applies)" :key="check.label" class="flex items-center gap-2" :class="check.ok ? 'text-[#1f7a55]' : 'text-[#8c8492]'">
              <Check v-if="check.ok" :size="14" /><CircleAlert v-else :size="14" class="text-[#b07a2a]" />{{ check.label }}
            </li>
          </ul>
          <p class="mt-4 rounded-sm bg-[#f0e9f6] px-3 py-2 text-xs text-[#5b4870]">Next: payment and registration signature to finish check-in.</p>
        </aside>
      </div>

      <footer class="flex shrink-0 flex-wrap items-center justify-between gap-3 border-t border-[#e9ece7] px-6 py-4">
        <p v-if="walkInError" class="flex items-center gap-2 text-sm text-[#a25454]"><CircleAlert :size="14" />{{ walkInError }}</p>
        <p v-else class="text-sm text-[#7e8a8e]">Fields marked <span class="text-[#a25454]">*</span> are required.</p>
        <div class="flex gap-2">
          <button class="inline-flex min-h-[40px] items-center justify-center rounded-sm border border-[#e6e0eb] bg-white px-[16px] text-sm font-medium text-[#22182a] hover:bg-[#f7f5f9]" @click="showWalkInForm = false">Cancel</button>
          <button class="inline-flex min-h-[40px] items-center justify-center gap-[6px] whitespace-nowrap rounded-sm border border-[#35004b] bg-[#35004b] px-[16px] text-sm font-semibold text-white hover:enabled:bg-[#4a0a66] disabled:cursor-not-allowed disabled:opacity-[.45]" :disabled="availableWalkInRooms.length === 0 || busy" @click="runBusy(createWalkIn)"><LoaderCircle v-if="busy" :size="14" class="animate-spin" /><Check v-else :size="14" /> {{ busy ? 'Saving…' : 'Create & continue check-in' }}</button>
        </div>
      </footer>
    </section>
  </div>

  <div v-if="selectedArrival" class="fixed inset-0 z-[60] flex items-center justify-center overflow-y-auto bg-[rgb(24_34_39_/_38%)] p-[16px]" @click.self="selectedArrival = null">
    <section class="flex h-[min(calc(100vh_-_28px),_860px)] w-[min(100%,_980px)] flex-col overflow-hidden rounded-[10px] border border-[#e2e6e1] bg-[#f6f7f5] shadow-[0_22px_60px_rgb(20_32_28_/_22%)]" role="dialog" aria-modal="true" aria-labelledby="arrival-title">

      <!-- Header -->
      <header class="flex shrink-0 items-start gap-4 bg-[#2a2032] px-6 py-4 text-white">
        <div class="min-w-0 flex-1">
          <p class="text-xs font-medium uppercase tracking-[0.12em] text-white/70">{{ selectedArrival.id }} · {{ selectedArrival.room === 'Unassigned' ? 'Room not assigned' : `Room ${selectedArrival.room}` }}</p>
          <h2 id="arrival-title" class="mt-1 font-serif text-2xl leading-7">{{ selectedArrival.guest }}</h2>
          <p class="mt-1 text-sm text-white/70">{{ nightCount(selectedArrival) }} night{{ nightCount(selectedArrival) === 1 ? '' : 's' }} · {{ selectedArrival.purpose }} · billed to {{ selectedArrival.billingPerson }}</p>
        </div>
        <span class="mt-1 inline-flex items-center rounded-sm px-[10px] py-[4px] text-sm font-semibold whitespace-nowrap" :class="statusClass(arrivalStatus(selectedArrival))">{{ arrivalStatus(selectedArrival) }}</span>
        <button v-if="selectedInHouse" class="inline-flex items-center gap-[6px] whitespace-nowrap rounded-sm border border-white/25 bg-white/10 px-[10px] py-[7px] text-sm font-semibold text-white hover:bg-white/20" @click="showWakeUpForm = !showWakeUpForm"><Clock3 :size="14" /> Wake-up call</button>
        <button class="rounded-sm p-1.5 text-white/75 hover:bg-white/10" aria-label="Close arrival details" @click="selectedArrival = null"><X :size="17" /></button>
      </header>

      <div class="min-h-0 flex-1 overflow-y-auto">
        <div class="space-y-4 px-6 pt-5">
          <GuestProfileCard v-if="arrivalProfile" :profile="arrivalProfile" :current-reservation="selectedArrival.id" />
          <p v-if="selectedArrival.specialRequests" class="rounded-sm border border-[#efd7a3] bg-[#fffaf0] px-4 py-2.5 text-sm text-[#785920]"><strong class="font-semibold">Special requests:</strong> {{ selectedArrival.specialRequests }}</p>
          <ReservationTraces v-if="selectedArrival.apiId" :reservation-id="selectedArrival.apiId" />

          <!-- Stay summary -->
          <div class="grid grid-cols-2 gap-3 rounded-[8px] border border-[#e6e9e4] bg-white p-4 sm:grid-cols-4">
            <div><p class="text-xs text-[#8c9798]">Expected check-in</p><p class="mt-1 text-sm font-semibold text-[#36474f]">{{ formatDate(selectedArrival.checkIn) }}</p><p class="text-xs text-[#55718a]">{{ formatTime(selectedArrival.arrivalTime) }}</p></div>
            <div><p class="text-xs text-[#8c9798]">Check-out</p><p class="mt-1 text-sm font-semibold text-[#36474f]">{{ formatDate(selectedArrival.checkOut) }}</p></div>
            <div><p class="text-xs text-[#8c9798]">Room rate</p><p class="mt-1 text-sm font-semibold text-[#36474f]">{{ peso(selectedArrival.rate) }} / night</p></div>
            <div><p class="text-xs text-[#8c9798]">Room</p><p class="mt-1 text-sm font-semibold text-[#36474f]">{{ roomDraft === 'Unassigned' ? 'Choose room' : roomDraft }}</p></div>
            <div class="col-span-2 flex flex-wrap items-center gap-2 border-t border-[#eef0ec] pt-3 text-sm text-[#46565f] sm:col-span-4"><span class="text-xs text-[#8c9798]">Meal plan</span><b class="rounded-xs px-1.5 py-0.5 text-xs font-semibold" :class="mealPlanClass(selectedArrival.mealPlan)">{{ selectedArrival.mealPlan || 'RO' }}</b>{{ selectedArrival.mealPlanLabel || 'Room only' }} · {{ mealsText(selectedArrival.includedMeals) }}<span v-if="selectedArrival.includedMeals?.length" class="text-[#8c8492]">· tell the guest where and when meals are served</span></div>
          </div>
        </div>

        <div class="grid grid-cols-1 gap-5 p-6 md:grid-cols-[1fr_310px]">
          <!-- Left: the workflow -->
          <div class="min-w-0 space-y-4">

            <!-- Arrival: five steps with progress -->
            <template v-if="!selectedInHouse">
              <div class="rounded-[8px] border border-[#e6e9e4] bg-white p-4">
                <div class="flex items-center justify-between gap-3"><p class="text-sm font-semibold text-[#30243e]">Check-in progress</p><p class="text-sm text-[#6f6675]">{{ arrivalStepsDone }} of 5 steps done</p></div>
                <div class="mt-2 h-[6px] overflow-hidden rounded-full bg-[#ece6f1]"><div class="h-full rounded-full bg-[#7b56ad] transition-all" :style="{ width: `${arrivalStepsDone * 20}%` }"></div></div>
              </div>

              <!-- Step 1: room -->
              <section class="rounded-[8px] border border-[#e6e9e4] bg-white p-4">
                <div class="flex flex-wrap items-start justify-between gap-3">
                  <div class="flex items-start gap-3"><span class="flex size-7 shrink-0 items-center justify-center rounded-full text-sm font-semibold" :class="arrivalStepDone(0) ? 'bg-[#1f7a55] text-white' : 'bg-[#35004b] text-white'"><Check v-if="arrivalStepDone(0)" :size="14" /><template v-else>1</template></span><div><h3 class="text-base font-semibold text-[#30243e]">Assign a ready room</h3><p class="mt-0.5 text-sm text-[#8c9798]">Choose a vacant room that housekeeping has marked available.</p></div></div>
                  <span v-if="roomConfirmed" class="inline-flex items-center gap-1 rounded-sm bg-[#e7f3ea] px-2 py-1 text-xs font-medium text-[#497455]"><Check :size="12" /> Room assigned<template v-if="roomMethodLabel"> · {{ roomMethodLabel }}</template></span>
                </div>
                <div class="mt-4 flex flex-col gap-2 sm:flex-row">
                  <label class="sr-only" for="arrival-room">Assign room</label>
                  <select id="arrival-room" v-model="roomDraft" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[10px] text-sm text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none sm:max-w-[260px]" @change="roomConfirmed = false; roomMethodLabel = ''; roomReadyConfirmed = false; roomError = ''"><option v-for="room in roomNumbers" :key="room" :value="room" :disabled="!roomCanBeAssigned(room)">{{ roomOptionLabel(room) }}</option></select>
                  <template v-if="selectedIsUpgrade">
                    <label class="sr-only" for="upgrade-reason">Upgrade reason</label>
                    <select id="upgrade-reason" v-model="upgradeReason" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[10px] text-sm text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none sm:max-w-[240px]" @change="roomConfirmed = false; roomMethodLabel = ''; roomError = ''"><option value="">Choose upgrade reason</option><option v-for="reason in UPGRADE_REASONS" :key="reason">{{ reason }}</option></select>
                  </template>
                  <button class="inline-flex min-h-[40px] items-center justify-center rounded-sm border border-[#35004b] bg-[#35004b] px-[14px] text-sm font-semibold whitespace-nowrap text-white hover:enabled:bg-[#4a0a66] disabled:cursor-not-allowed disabled:opacity-[.45]" :disabled="roomConflict || selectedRoomStatus !== 'Available' || (selectedIsUpgrade && !upgradeReason)" @click="confirmRoom">Confirm room</button>
                  <button type="button" class="inline-flex min-h-[40px] items-center justify-center rounded-sm border border-[#35004b] bg-white px-[14px] text-sm font-semibold whitespace-nowrap text-[#35004b] hover:enabled:bg-[#f4eef7] disabled:cursor-not-allowed disabled:opacity-[.45]" :disabled="autoAssigning" @click="autoAssignArrival">Auto-assign</button>
                </div>
                <p v-if="selectedIsUpgrade" class="mt-2 text-sm text-[#7047a8]">Upgrade from {{ reservationRoomType(selectedArrival) }}. The booked rate stays the same; for a paid upgrade, post the difference as a charge after check-in.</p>
                <p class="mt-3 flex items-center gap-1.5 text-sm" :class="selectedRoomReady ? 'text-[#52745a]' : 'text-[#887847]'"><Check v-if="selectedRoomReady" :size="13" /><CircleAlert v-else :size="13" /> Room status: {{ selectedRoomStatus }}<span v-if="roomConflict"> · assigned to another stay</span></p>
                <label class="mt-3 flex items-start gap-2 text-sm text-[#67757a]" :class="selectedRoomReady && roomConfirmed ? 'cursor-pointer' : 'cursor-not-allowed opacity-50'"><input v-model="roomReadyConfirmed" type="checkbox" class="mt-0.5 accent-[#7047a8]" :disabled="!selectedRoomReady || !roomConfirmed" /> I confirmed this room is clean, inspected, and ready for the guest</label>
                <p v-if="roomError" class="mt-2 text-sm text-[#a25454]">{{ roomError }}</p>
              </section>

              <!-- Step 2: ID -->
              <section class="rounded-[8px] border border-[#e6e9e4] bg-white p-4">
                <div class="flex items-start gap-3"><span class="flex size-7 shrink-0 items-center justify-center rounded-full text-sm font-semibold" :class="arrivalStepDone(1) ? 'bg-[#1f7a55] text-white' : 'bg-[#35004b] text-white'"><Check v-if="arrivalStepDone(1)" :size="14" /><template v-else>2</template></span><div><h3 class="text-base font-semibold text-[#30243e]">Verify guest ID</h3><p class="mt-0.5 text-sm text-[#8c9798]">Check the identity document in person. Do not enter its number here.</p></div></div>
                <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-[220px_1fr] sm:items-end">
                  <label class="block text-sm font-semibold text-[#675e70]">Document type<select v-model="identityType" class="mt-[6px] block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none"><option value="">Choose document type</option><option>Passport</option><option>National ID</option><option>Driver’s license</option><option>Other</option></select></label>
                  <label class="flex items-center gap-2 pb-2 text-sm text-[#67757a]"><input v-model="identityVerified" type="checkbox" class="accent-[#7047a8]" :disabled="!identityType" /> I checked the guest’s ID and name</label>
                </div>
              </section>

              <!-- Step 3: payment cover -->
              <section class="rounded-[8px] border border-[#e6e9e4] bg-white p-4">
                <div class="flex items-start gap-3"><span class="flex size-7 shrink-0 items-center justify-center rounded-full text-sm font-semibold" :class="arrivalStepDone(2) ? 'bg-[#1f7a55] text-white' : 'bg-[#35004b] text-white'"><Check v-if="arrivalStepDone(2)" :size="14" /><template v-else>3</template></span><div><h3 class="text-base font-semibold text-[#30243e]">Confirm payment cover</h3><p class="mt-0.5 text-sm text-[#8c9798]">Record the approved deposit or guarantee for this stay. Record a deposit payment in the folio panel.</p></div></div>
                <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
                  <label class="block text-sm font-semibold text-[#675e70]">Payment guarantee<select v-model="paymentGuarantee" class="mt-[6px] block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none"><option value="">Choose an option</option><option>Deposit received</option><option>Card pre-authorized</option><option :disabled="selectedArrival.billingType === 'Guest'">Company account</option><option>Not required</option></select></label>
                  <label v-if="paymentGuarantee === 'Card pre-authorized'" class="block text-sm font-semibold text-[#675e70]">Authorization reference<input v-model="guaranteeReference" class="mt-[6px] block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" placeholder="Reference from payment terminal" autocomplete="off" /></label>
                </div>
                <p v-if="paymentGuarantee === 'Deposit received' && totalPaid === 0" class="mt-2 text-sm text-[#a25454]">Record the deposit in the folio panel.</p>
                <p v-else-if="paymentGuarantee === 'Card pre-authorized'" class="mt-2 text-sm text-[#8c858f]">Enter the approval reference only. Never store a full card number.</p>
              </section>

              <!-- Step 4: registration -->
              <section class="rounded-[8px] border border-[#e6e9e4] bg-white p-4">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between"><div class="flex items-start gap-3"><span class="flex size-7 shrink-0 items-center justify-center rounded-full text-sm font-semibold" :class="arrivalStepDone(3) ? 'bg-[#1f7a55] text-white' : 'bg-[#35004b] text-white'"><Check v-if="arrivalStepDone(3)" :size="14" /><template v-else>4</template></span><div><h3 class="text-base font-semibold text-[#30243e]">Registration card</h3><p class="mt-0.5 text-sm text-[#8c9798]">Print a copy for the guest to review and sign.</p></div></div><button class="inline-flex items-center justify-center gap-[6px] whitespace-nowrap rounded-sm border border-[#e6e0eb] bg-white px-[12px] py-[7px] text-sm font-medium text-[#35004b] hover:border-[#35004b] hover:bg-[#f1e9f5]" @click="printRegistration"><Printer :size="14" /> Print registration</button></div>
                <label class="mt-3 flex items-center gap-2 text-sm text-[#67757a]" :class="registrationPrinted ? 'cursor-pointer' : 'cursor-not-allowed opacity-50'"><input v-model="registrationSigned" type="checkbox" class="accent-[#7047a8]" :disabled="!registrationPrinted" /> Guest has signed the registration card</label>
                <p v-if="!registrationPrinted" class="mt-1 pl-6 text-sm text-[#9ba4a2]">Print the registration card before confirming the signature.</p>
              </section>

              <!-- Step 5: key -->
              <section class="rounded-[8px] border border-[#e6e9e4] bg-white p-4">
                <div class="flex items-start gap-3"><span class="flex size-7 shrink-0 items-center justify-center rounded-full text-sm font-semibold" :class="arrivalStepDone(4) ? 'bg-[#1f7a55] text-white' : 'bg-[#35004b] text-white'"><Check v-if="arrivalStepDone(4)" :size="14" /><template v-else>5</template></span><div><h3 class="text-base font-semibold text-[#30243e]">Issue room key</h3><p class="mt-0.5 text-sm text-[#8c9798]">Hand the guest a key for room {{ roomDraft === 'Unassigned' ? '—' : roomDraft }}.</p></div></div>
                <label class="mt-3 flex items-center gap-2 text-sm text-[#67757a]" :class="roomConfirmed && selectedRoomReady ? 'cursor-pointer' : 'cursor-not-allowed opacity-50'"><input v-model="keyIssued" type="checkbox" class="accent-[#7047a8]" :disabled="!roomConfirmed || !selectedRoomReady" /> I handed the guest their room key</label>
              </section>
            </template>

            <!-- In house: stay actions and history -->
            <template v-else>
              <section class="rounded-[8px] border border-[#e6e9e4] bg-white p-4">
                <div class="flex flex-wrap items-center justify-between gap-3"><div><h3 class="text-base font-semibold text-[#30243e]">In-house stay</h3><p class="mt-0.5 text-sm text-[#8c9798]">Extend the stay, post services, or check out.</p></div><span class="inline-flex items-center gap-1 rounded-sm bg-[#e7f3ea] px-2 py-1 text-xs font-medium text-[#497455]"><Check :size="12" /> Checked in</span></div>
                <div class="mt-4 flex flex-wrap gap-2">
                  <button class="inline-flex items-center justify-center gap-[6px] whitespace-nowrap rounded-sm border border-[#e6e0eb] bg-white px-[12px] py-[7px] text-sm font-medium text-[#35004b] hover:border-[#35004b] hover:bg-[#f1e9f5]" @click="addNight"><Plus :size="14" /> Add one night</button>
                  <button class="inline-flex items-center justify-center gap-[6px] whitespace-nowrap rounded-sm border border-[#e6e0eb] bg-white px-[12px] py-[7px] text-sm font-medium text-[#35004b] hover:border-[#35004b] hover:bg-[#f1e9f5]" @click="showChargeForm = !showChargeForm">Post charge</button>
                  <button class="inline-flex items-center justify-center gap-[6px] whitespace-nowrap rounded-sm border border-[#e6e0eb] bg-white px-[12px] py-[7px] text-sm font-medium text-[#35004b] hover:border-[#35004b] hover:bg-[#f1e9f5]" @click="showDiscountForm = !showDiscountForm; discountAmount = selectedArrival.discount?.amount.toFixed(2) || ''; discountReason = selectedArrival.discount?.reason || ''; discountError = ''">Discount</button>
                  <button class="inline-flex items-center justify-center gap-[6px] whitespace-nowrap rounded-sm border border-[#e6e0eb] bg-white px-[12px] py-[7px] text-sm font-medium text-[#35004b] hover:border-[#35004b] hover:bg-[#f1e9f5]" @click="showWakeUpForm = !showWakeUpForm"><Clock3 :size="14" /> Wake-up call</button>
                  <button class="inline-flex items-center justify-center gap-[6px] whitespace-nowrap rounded-sm border border-[#e6e0eb] bg-white px-[12px] py-[7px] text-sm font-medium text-[#35004b] hover:border-[#35004b] hover:bg-[#f1e9f5]" @click="printRegistration"><Printer :size="14" /> Registration card</button>
                  <button class="inline-flex items-center justify-center rounded-sm border border-[#e9d6d2] bg-[#fff9f7] px-[12px] py-[7px] text-sm font-semibold whitespace-nowrap text-[#9a554c] hover:bg-[#fbefeb]" @click="prepareCheckout">{{ selectedLeavesEarly ? 'Early check-out' : 'Check out' }}</button>
                </div>
                <p v-if="extensionError" class="mt-3 text-sm text-[#a25454]">{{ extensionError }}</p>
                <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
                  <div class="rounded-sm border border-[#e8ebe6] bg-[#fbfcfa] p-3"><p class="text-xs text-[#8c9798]">Current stay</p><p class="mt-1 text-sm font-medium text-[#52616a]">{{ nightCount(selectedArrival) }} night{{ nightCount(selectedArrival) === 1 ? '' : 's' }} · check-out {{ formatDate(selectedArrival.checkOut) }}</p><p class="mt-1 text-xs text-[#8e9999]">Adding a night moves check-out to the next day.</p></div>
                  <div class="rounded-sm border border-[#e8ebe6] bg-[#fbfcfa] p-3"><p class="text-xs text-[#8c9798]">Registration</p><p class="mt-1 text-sm font-medium text-[#52616a]">Checked in {{ selectedArrival.checkedInAt ? formatHotelTime(selectedArrival.checkedInAt, { hour: 'numeric', minute: '2-digit' }) : formatDate(selectedArrival.checkIn) }}</p><p class="mt-1 text-xs text-[#8e9999]">Room {{ selectedArrival.room }} · {{ selectedArrival.billingPerson }}</p></div>
                  <div class="rounded-sm border border-[#e8ebe6] bg-[#fbfcfa] p-3 sm:col-span-2 sm:grid sm:grid-cols-3 sm:gap-3"><p class="text-xs text-[#8c9798]">Guest ID <strong class="mt-1 block text-sm font-medium text-[#52616a]">{{ selectedArrival.identityVerified ? `${selectedArrival.identityType} verified` : 'Not recorded' }}</strong></p><p class="text-xs text-[#8c9798]">Payment cover <strong class="mt-1 block text-sm font-medium text-[#52616a]">{{ selectedArrival.paymentGuarantee || 'Not recorded' }}</strong></p><p class="text-xs text-[#8c9798]">Room key <strong class="mt-1 block text-sm font-medium text-[#52616a]">{{ selectedArrival.keyIssued ? 'Issued' : 'Not recorded' }}</strong></p></div>
                </div>

                <div v-if="showChargeForm" class="mt-4 rounded-sm border border-[#e6e9e4] bg-[#fbfcfa] p-3">
                  <h4 class="text-sm font-semibold text-[#52616a]">Post a charge to the folio</h4>
                  <div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-[1fr_140px_auto]">
                    <label class="sr-only" for="folio-charge-description">Charge description</label><select id="folio-charge-description" v-model="chargeDescription" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[10px] text-sm text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none"><option>Restaurant - Dinner</option><option>Room service</option><option>Laundry</option><option>Minibar</option><option>Parking</option><option>Other</option></select>
                    <label class="sr-only" for="folio-charge-amount">Charge amount</label><input id="folio-charge-amount" v-model="chargeAmount" type="number" min="0.01" step="0.01" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[10px] text-sm text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" placeholder="Amount" />
                    <button class="inline-flex min-h-[40px] items-center justify-center rounded-sm border border-[#35004b] bg-[#35004b] px-[14px] text-sm font-semibold whitespace-nowrap text-white hover:enabled:bg-[#4a0a66] disabled:opacity-[.45]" @click="postCharge">Post charge</button>
                  </div>
                  <p v-if="chargeError" class="mt-2 text-sm text-[#a25454]">{{ chargeError }}</p>
                </div>

                <div v-if="showDiscountForm" class="mt-4 rounded-sm border border-[#e6e9e4] bg-[#fbfcfa] p-3">
                  <h4 class="text-sm font-semibold text-[#52616a]">Apply a folio discount</h4>
                  <div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-[150px_1fr_auto_auto]">
                    <label class="sr-only" for="folio-discount-amount">Discount amount</label><input id="folio-discount-amount" v-model="discountAmount" type="number" min="0.01" step="0.01" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[10px] text-sm text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" placeholder="Amount" />
                    <label class="sr-only" for="folio-discount-reason">Discount reason</label><input id="folio-discount-reason" v-model="discountReason" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[10px] text-sm text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" placeholder="Reason for discount" />
                    <button class="inline-flex min-h-[40px] items-center justify-center rounded-sm border border-[#35004b] bg-[#35004b] px-[14px] text-sm font-semibold whitespace-nowrap text-white hover:enabled:bg-[#4a0a66] disabled:opacity-[.45]" @click="applyDiscount">Apply</button>
                    <button v-if="selectedArrival.discount" class="inline-flex items-center justify-center rounded-sm border border-[#e6e0eb] bg-white px-[12px] py-[7px] text-sm font-medium whitespace-nowrap text-[#35004b] hover:border-[#35004b] hover:bg-[#f1e9f5]" @click="clearDiscount">Remove</button>
                  </div>
                  <p v-if="discountError" class="mt-2 text-sm text-[#a25454]">{{ discountError }}</p>
                </div>

                <div v-if="showWakeUpForm" class="mt-4 rounded-sm border border-[#e6e9e4] bg-[#fbfcfa] p-3">
                  <h4 class="text-sm font-semibold text-[#52616a]">Schedule a wake-up call</h4>
                  <div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-[1fr_130px_1fr_auto]">
                    <label class="sr-only" for="wake-up-date">Wake-up date</label><input id="wake-up-date" v-model="wakeUpDate" type="date" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[10px] text-sm text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" />
                    <label class="sr-only" for="wake-up-time">Wake-up time</label><input id="wake-up-time" v-model="wakeUpTime" type="time" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[10px] text-sm text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" />
                    <label class="sr-only" for="wake-up-note">Wake-up call note</label><input id="wake-up-note" v-model="wakeUpNote" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[10px] text-sm text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" placeholder="Optional note" />
                    <button class="inline-flex min-h-[40px] items-center justify-center rounded-sm border border-[#35004b] bg-[#35004b] px-[14px] text-sm font-semibold whitespace-nowrap text-white hover:enabled:bg-[#4a0a66] disabled:opacity-[.45]" @click="scheduleWakeUpCall">Schedule</button>
                  </div>
                  <p v-if="wakeUpError" class="mt-2 text-sm text-[#a25454]">{{ wakeUpError }}</p>
                </div>

                <div v-if="showChargeForm || selectedArrival.charges?.length || selectedArrival.discount" class="mt-4 overflow-hidden rounded-sm border border-[#e8ebe6]">
                  <div class="grid grid-cols-[1fr_auto] bg-[#f8f9f7] px-3 py-2 text-xs font-semibold text-[#8d9897]"><span>Other charges</span><span>Amount</span></div>
                  <div v-for="(charge, index) in selectedArrival.charges || []" :key="`${charge.date}-${index}`" class="flex items-center justify-between gap-3 border-t border-[#eceee9] px-3 py-2 text-sm"><span><span class="mr-2 text-[#9ba4a2]">{{ formatDate(charge.date) }}</span>{{ charge.description }}<span v-if="charge.status && charge.status !== 'Posted'" class="ml-2 rounded-xs bg-[#f0edf1] px-1.5 py-0.5 text-xs text-[#817989]">{{ charge.status }}</span></span><span class="font-medium text-[#58666c]" :class="charge.status === 'Voided' || charge.status === 'Moved' || charge.status === 'Split' ? 'line-through opacity-60' : ''">{{ peso(charge.amount) }}</span></div>
                  <div v-if="selectedArrival.discount" class="flex items-center justify-between border-t border-[#eceee9] bg-[#f8fbf8] px-3 py-2 text-sm text-[#4d7958]"><span>Discount · {{ selectedArrival.discount.reason }}</span><span>−{{ peso(selectedArrival.discount.amount) }}</span></div>
                </div>
                <div v-if="selectedArrival.wakeUpCalls?.length" class="mt-4 rounded-sm border border-[#e8ebe6] bg-[#fbfcfa] px-3 py-2"><p class="text-sm font-semibold text-[#52616a]">Wake-up calls</p><p v-for="(call, index) in selectedArrival.wakeUpCalls" :key="index" class="mt-1 text-sm text-[#6d7b7e]">{{ formatDate(call.date) }} · {{ formatTime(call.time) }} · {{ call.status }}<span v-if="call.note"> · {{ call.note }}</span></p></div>
              </section>

              <InHouseStayTools :reservation="selectedArrival" :today="today" @notice="showDeskNotice" />

              <!-- Checkout confirmation -->
              <section v-if="showCheckoutConfirm" class="rounded-[8px] border border-[#d9c8e8] bg-white p-4">
                <div class="flex flex-wrap items-start justify-between gap-3"><div><h3 class="text-base font-semibold text-[#30243e]">{{ selectedLeavesEarly ? 'Early check-out for' : 'Check out' }} {{ selectedArrival.guest }}?</h3><p class="mt-1 text-sm text-[#7b888c]">Room {{ selectedArrival.room }} · {{ formatDate(selectedArrival.checkIn) }} – {{ formatDate(selectedArrival.checkOut) }}</p></div><span class="rounded-sm bg-[#f3edf8] px-2 py-1 text-xs font-medium text-[#65428e]">{{ selectedArrival.taxExempt ? 'Tax exempt' : `VAT included (${Math.round(vatRate * 100)}%)` }}</span></div>
                <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                  <div class="rounded-sm bg-[#f7f5f9] px-3 py-2"><p class="text-xs text-[#675e70]">Subtotal</p><p class="text-base font-semibold tabular-nums text-[#22182a]">{{ peso(staySubtotal) }}</p></div>
                  <div class="rounded-sm bg-[#f7f5f9] px-3 py-2"><p class="text-xs text-[#675e70]">VAT</p><p class="text-base font-semibold tabular-nums text-[#22182a]">{{ peso(vatAmount) }}</p></div>
                  <div class="rounded-sm bg-[#f7f5f9] px-3 py-2"><p class="text-xs text-[#675e70]">Total paid</p><p class="text-base font-semibold tabular-nums text-[#44815a]">{{ peso(totalPaid) }}</p></div>
                  <div class="rounded-sm bg-[#f7f5f9] px-3 py-2"><p class="text-xs text-[#675e70]">Balance due</p><p class="text-base font-semibold tabular-nums" :class="outstanding > 0.005 ? 'text-[#a25454]' : 'text-[#44815a]'">{{ peso(outstanding) }}</p></div>
                </div>
                <div v-if="deskWindows" class="mt-3 grid grid-cols-1 gap-2 text-sm sm:grid-cols-2"><p class="rounded-sm bg-[#faf6fe] px-3 py-2 text-[#5d3f7e]">Window A · {{ deskWindows.A.payer }}: <strong>{{ peso(deskWindows.A.balance) }}</strong> {{ deskWindows.A.balance > 0.005 ? 'to collect now' : 'settled' }}</p><p class="rounded-sm bg-[#f3f7fc] px-3 py-2 text-[#3f5f86]">Window B · {{ deskWindows.B.payer }}: <strong>{{ peso(deskWindows.B.balance) }}</strong> {{ deskWindows.B.balance > 0.005 ? (canCheckoutWithBalance ? 'moves to city ledger' : 'needs approval or payment') : 'settled' }}</p></div>
                <p v-if="deskWindows && !checkoutAllowed && !checkoutError" class="mt-3 flex items-center gap-2 text-sm text-[#a25454]"><CircleAlert :size="14" /> Collect window A from the guest{{ deskWindows.B.balance > 0.005 && !canCheckoutWithBalance ? ', and settle or approve window B' : '' }} before checkout.</p>
                <p v-else-if="deskWindows" class="mt-3 text-sm text-[#52745a]">Ready to check out. The room will be marked Dirty and sent to housekeeping.</p>
                <p v-else-if="outstanding > 0.005 && canCheckoutWithBalance" class="mt-3 flex items-center gap-2 text-sm text-[#52745a]"><Check :size="14" /> The approved company account will be billed for the remaining balance.</p>
                <p v-else-if="!deskWindows && outstanding > 0.005" class="mt-3 flex items-center gap-2 text-sm text-[#a25454]"><CircleAlert :size="14" /> Collect the full balance or approve it on an eligible company account before checkout.</p>
                <p v-else-if="!deskWindows" class="mt-3 text-sm text-[#52745a]">This stay is settled. The room will be marked Dirty and sent to housekeeping.</p>
                <p v-if="selectedLeavesEarly" class="mt-3 rounded-sm bg-[#fbf0de] px-3 py-2 text-sm text-[#8a5306]">Booked until {{ formatDate(selectedArrival.checkOut) }}. The stay ends today and the unused nights go back on sale; only the nights stayed are billed.</p>
                <p v-if="selectedArrival.lateCheckoutTime && selectedArrival.checkOut <= today" class="mt-3 rounded-sm bg-[#f3edf8] px-3 py-2 text-sm text-[#65428e]">Late check-out agreed until {{ selectedArrival.lateCheckoutTime }}.</p>
                <p v-if="(selectedArrival.cashBasisDepositBalance || 0) > 0" class="mt-3 rounded-sm bg-[#fff8e8] px-3 py-2 text-sm text-[#785920]">Refund {{ peso((selectedArrival.cashBasisDepositBalance || 0)) }} unused cash-basis signing deposit to the guest at checkout.</p>
                <p v-if="checkoutError" class="mt-3 text-sm text-[#a25454]">{{ checkoutError }}</p>
                <div class="mt-4 flex justify-end gap-2"><button class="inline-flex min-h-[40px] items-center justify-center rounded-sm border border-[#e6e0eb] bg-white px-[14px] text-sm font-medium text-[#22182a] hover:bg-[#f7f5f9]" @click="showCheckoutConfirm = false; checkoutError = ''">Back</button><button class="inline-flex min-h-[40px] items-center justify-center gap-[6px] rounded-sm bg-[#7b56ad] px-[14px] text-sm font-semibold text-white hover:enabled:bg-[#664497] disabled:cursor-not-allowed disabled:opacity-[.4]" :disabled="!checkoutAllowed || busy" @click="runBusy(completeCheckout)"><LoaderCircle v-if="busy" :size="14" class="animate-spin" /><Check v-else :size="14" /> Check out</button></div>
              </section>
            </template>
          </div>

          <!-- Right: folio and payments -->
          <aside class="min-w-0 space-y-4 md:sticky md:top-0 md:self-start">
            <section class="rounded-[8px] border border-[#e6e9e4] bg-white p-4">
              <h3 class="text-base font-semibold text-[#30243e]">{{ selectedInHouse ? 'Folio' : 'Bill' }}</h3>
              <p class="mt-0.5 text-sm text-[#8c9798]">{{ selectedInHouse ? 'Review the balance before checkout.' : 'Record any deposit received here.' }}</p>
              <dl class="mt-3 space-y-2 text-sm text-[#5f5667]">
                <div class="flex justify-between"><dt>Room &amp; service subtotal</dt><dd class="tabular-nums">{{ peso(staySubtotal) }}</dd></div>
                <div class="flex justify-between"><dt>VAT {{ selectedArrival.taxExempt ? '(exempt)' : `(${Math.round(vatRate * 100)}%)` }}</dt><dd class="tabular-nums">{{ peso(vatAmount) }}</dd></div>
                <div class="flex justify-between border-t border-[#e4dde8] pt-2 font-semibold text-[#30243e]"><dt>Bill total</dt><dd class="tabular-nums">{{ peso(stayTotal) }}</dd></div>
                <div class="flex justify-between text-[#44815a]"><dt>Paid</dt><dd class="tabular-nums">{{ peso(totalPaid) }}</dd></div>
                <div class="flex justify-between text-[#426b9a]"><dt class="font-semibold">Outstanding</dt><dd class="font-semibold tabular-nums">{{ peso(outstanding) }}</dd></div>
              </dl>

              <div v-if="deskWindows" class="mt-4 grid grid-cols-1 gap-2">
                <button v-for="summary in [deskWindows.A, deskWindows.B]" :key="summary.window" class="rounded-sm border p-2.5 text-left" :class="paymentWindow === summary.window ? 'border-[#7047a8] bg-[#faf6fe]' : 'border-[#e8ebe6] bg-white'" @click="paymentWindow = summary.window; paymentAmount = summary.balance.toFixed(2)">
                  <span class="block text-sm font-semibold text-[#52616a]">Window {{ summary.window }} · {{ summary.payer }}</span>
                  <span class="mt-1 flex justify-between text-sm text-[#7b888c]"><span>Total {{ peso(summary.total) }}</span><strong :class="summary.balance > 0.005 ? 'text-[#a25454]' : 'text-[#44815a]'">Due {{ peso(summary.balance) }}</strong></span>
                </button>
              </div>

              <div class="mt-4 border-t border-[#eef0ec] pt-4">
                <p class="text-sm font-semibold text-[#52616a]">Take a payment</p>
                <div class="mt-2 grid grid-cols-1 gap-2">
                  <label class="sr-only" for="arrival-payment-method">Payment method</label><select id="arrival-payment-method" v-model="paymentMethod" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[10px] text-sm text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none"><option>Card</option><option>Cash</option><option value="Mobile money">Mobile money · GCash / Maya</option><option>Bank transfer</option><option>Company account</option></select>
                  <label class="sr-only" for="arrival-payment-amount">Payment amount</label><input id="arrival-payment-amount" v-model="paymentAmount" type="number" min="0.01" step="0.01" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[10px] text-sm text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" placeholder="Amount" />
                  <button class="inline-flex min-h-[40px] items-center justify-center rounded-sm border border-[#35004b] bg-[#35004b] px-[14px] text-sm font-semibold whitespace-nowrap text-white hover:enabled:bg-[#4a0a66] disabled:cursor-not-allowed disabled:opacity-[.45]" :disabled="paymentLimit <= 0 || busy" @click="runBusy(takePayment)"><LoaderCircle v-if="busy" :size="14" class="animate-spin" /> {{ busy ? 'Saving…' : 'Take payment' }}{{ !busy && deskWindows ? ` · window ${paymentWindow}` : '' }}</button>
                </div>
                <label v-if="!selectedInHouse && canApproveCompanyBalance" class="mt-3 flex items-center gap-2 text-sm text-[#748187]"><input v-model="leaveBalanceOnAccount" type="checkbox" class="accent-[#7047a8]" /> Approve remaining balance on this company account</label>
                <p v-if="paymentError" class="mt-2 text-sm text-[#a25454]">{{ paymentError }}</p>
                <p v-else-if="selectedArrival.payments?.length" class="mt-2 text-sm text-[#6e7d81]">Last payment: {{ selectedArrival.payments[selectedArrival.payments.length - 1]?.method }} · {{ peso(selectedArrival.payments[selectedArrival.payments.length - 1]?.amount) }}</p>
              </div>

              <div v-if="selectedInHouse" class="mt-4 border-t border-[#eef0ec] pt-4">
                <button class="inline-flex w-full items-center justify-center rounded-sm border border-[#e9d6d2] bg-[#fff9f7] px-[12px] py-[8px] text-sm font-semibold text-[#9a554c] hover:bg-[#fbefeb]" @click="prepareCheckout">Check out</button>
              </div>
            </section>

            <!-- Cash basis deposit -->
            <section v-if="isCashBasisReservation(selectedArrival)" class="rounded-[8px] border border-[#efd7a3] bg-[#fffdf7] p-4">
              <h3 class="text-sm font-semibold text-[#785920]">Cash basis · Personal Account</h3>
              <p class="mt-1 text-sm text-[#8c7b62]">No outlet, laundry or room-service signing without a sufficient deposit. Unused deposit is refunded at checkout.</p>
              <p class="mt-2 inline-block rounded-sm bg-[#fff0ce] px-2 py-1 text-sm font-semibold text-[#8b6726]">{{ peso((selectedArrival.cashBasisDepositBalance || 0)) }} available</p>
              <div class="mt-3 grid grid-cols-1 gap-2">
                <label class="sr-only" for="signing-deposit-method">Signing deposit payment method</label><select id="signing-deposit-method" v-model="signingDepositMethod" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[10px] text-sm text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none"><option>Cash</option><option>Card</option><option>Bank transfer</option><option value="Mobile money">Mobile money · GCash / Maya</option></select>
                <label class="sr-only" for="signing-deposit-amount">Signing deposit amount</label><input id="signing-deposit-amount" v-model="signingDepositAmount" type="number" min="0.01" step="0.01" class="block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[10px] text-sm text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" placeholder="Additional deposit" />
                <button class="inline-flex min-h-[40px] items-center justify-center rounded-sm border border-[#35004b] bg-[#35004b] px-[14px] text-sm font-semibold whitespace-nowrap text-white hover:enabled:bg-[#4a0a66]" @click="takeSigningDeposit">Record signing deposit</button>
              </div>
              <p v-if="selectedArrival.cashBasisDepositAlert" role="status" class="mt-2 text-sm text-[#9a5555]">{{ selectedArrival.cashBasisDepositAlert }}</p>
              <p v-if="signingDepositError" role="alert" class="mt-2 text-sm text-[#a25454]">{{ signingDepositError }}</p>
              <p v-if="selectedArrival.cashBasisDepositReceipts?.length" class="mt-2 text-xs text-[#7b6b51]">Last deposit: {{ peso(selectedArrival.cashBasisDepositReceipts[selectedArrival.cashBasisDepositReceipts.length - 1]?.amount) }} · {{ selectedArrival.cashBasisDepositReceipts[selectedArrival.cashBasisDepositReceipts.length - 1]?.method }}</p>
            </section>
          </aside>
        </div>
      </div>

      <footer class="flex shrink-0 flex-wrap items-center justify-between gap-3 border-t border-[#e6e9e4] bg-white px-6 py-4">
        <span v-if="selectedInHouse" class="text-sm text-[#8d9897]">In-house stay · balance due {{ peso(outstanding) }}</span>
        <span v-else-if="selectedArrival.checkIn > today" class="text-sm text-[#8d9897]">Check-in will be available on {{ formatDate(selectedArrival.checkIn) }}.</span>
        <span v-else class="text-sm text-[#8d9897]">{{ checkInReadinessMessage }}</span>
        <div class="ml-auto flex flex-wrap items-center gap-2">
          <span v-if="checkInError" class="text-sm text-[#a25454]">{{ checkInError }}</span>
          <button class="inline-flex min-h-[40px] items-center justify-center rounded-sm border border-[#e6e0eb] bg-white px-[14px] text-sm font-medium text-[#22182a] hover:bg-[#f7f5f9]" @click="selectedArrival = null">Close</button>
          <button v-if="!selectedInHouse" class="inline-flex min-h-[40px] items-center justify-center gap-[6px] rounded-sm bg-[#7b56ad] px-[16px] text-sm font-semibold text-white hover:enabled:bg-[#664497] disabled:cursor-not-allowed disabled:opacity-[.4]" :disabled="!canCheckIn || busy" @click="runBusy(completeCheckIn)"><LoaderCircle v-if="busy" :size="14" class="animate-spin" /><Check v-else :size="14" /> {{ busy ? 'Saving…' : 'Check in guest' }}</button>
        </div>
      </footer>
    </section>
  </div>

  <article v-if="selectedArrival" class="hidden [&_h2]:m-[18px_0_12px] [&_h2]:text-sm print:visible! print:[&_*]:visible! print:absolute print:inset-0 print:block! print:w-full print:p-[38px] print:bg-white print:text-[#111]">
    <header class="mb-[26px] border-b-[2px] border-b-[#2a2032] pb-[14px] [&_h1]:font-[Georgia,_serif] [&_h1]:text-2xl [&_p]:mt-[4px] [&_p]:text-[#58666c] [&_p]:text-xs [&_p]:uppercase [&_p]:tracking-[.12em]"><h1>CTHM Hotel</h1><p>Guest Registration Card<span v-if="selectedArrival.isVip"> · VIP</span></p></header>
    <h2>Guest details</h2><div class="grid grid-cols-[repeat(2,_minmax(0,_1fr))] gap-[16px_28px] [&_p]:flex [&_p]:flex-col [&_p]:gap-[4px] [&_p]:border-b [&_p]:border-b-[#d9ddda] [&_p]:pb-[7px] [&_p]:text-xs [&_b]:text-[#67747a] [&_b]:text-xs [&_b]:font-medium"><p><b>Guest name(s)</b><span>{{ [selectedArrival.guest, ...(selectedArrival.additionalGuests || [])].join(', ') }}</span></p><p><b>Reservation</b><span>{{ selectedArrival.id }}</span></p><p><b>Company affiliation</b><span>{{ selectedArrival.companyName || (selectedArrival.billingType === 'Company' ? selectedArrival.billingPerson : '—') }}</span></p><p><b>Billing person</b><span>{{ selectedArrival.billingPerson }}</span></p><p><b>Room</b><span>{{ roomConfirmed ? roomDraft : selectedArrival.room }}</span></p><p><b>Arrival date &amp; time</b><span>{{ formatDate(selectedArrival.checkIn) }} · {{ formatTime(selectedArrival.arrivalTime) }}</span></p><p><b>Departure</b><span>{{ formatDate(selectedArrival.checkOut) }}</span></p><p><b>Guests</b><span>{{ selectedArrival.guestCount || 1 }}</span></p><p><b>Rate per night</b><span>{{ peso(selectedArrival.rate) }}</span></p><p v-if="selectedArrival.specialRequests"><b>Special requests</b><span>{{ selectedArrival.specialRequests }}</span></p><p v-if="selectedArrival.isVip"><b>VIP amenities</b><span>{{ selectedArrival.vipHousekeepingNotes || 'Housekeeping to prepare VIP room amenities' }}</span></p><p v-if="selectedArrival.isVip"><b>Complimentary order</b><span>{{ (selectedArrival.vipComplimentaryItems || []).join(', ') || 'No item selected' }}<template v-if="selectedArrival.vipOrderNotes"> · {{ selectedArrival.vipOrderNotes }}</template></span></p></div>
    <div class="mt-[32px] [&_p]:max-w-[580px] [&_p]:text-[#45535a] [&_p]:text-xs [&_p]:leading-[1.6]"><h2>Guest acknowledgement</h2><p>I confirm that the details above are correct and agree to the hotel’s terms of stay.</p><div class="grid grid-cols-[2fr_1fr] gap-[32px] mt-[70px] [&_p]:flex [&_p]:flex-col [&_p]:gap-[8px] [&_span]:block [&_span]:h-[26px] [&_span]:border-b [&_span]:border-b-[#6e777a]"><p>Guest signature <span></span></p><p>Date <span></span></p></div></div>
  </article>
</template>
