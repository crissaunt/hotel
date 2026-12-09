import type { ApiProperty } from '@/api/types'
import type { FolioCharge, Reservation } from '@/features/front-office/stores/reservations'
import { peso } from '@/utils/money'
import { formatHotelDate, HOTEL_TIME_ZONE } from '@/utils/time'

/**
 * Printable guest documents for TESDA TRS5123105 PC 2.4 / 2.6:
 * a reservation confirmation letter, an accommodation voucher and a credit note.
 * The builders are pure so they can be unit-tested; GuestDocumentPrint.vue renders the result.
 */
export type DocumentLine = { label: string; value: string }
export type GuestDocument = {
  kind: 'confirmation' | 'voucher' | 'credit-note' | 'reservation-card' | 'registration-card'
  title: string
  number: string
  /** YYYY-MM-DD, the property's business date. */
  issuedOn: string
  hotelName: string
  addressee: string
  lines: DocumentLine[]
  notes: string[]
  /** The reservation card's Changes / amendments section. */
  amendments?: { type: string; detail: string; notedBy: string; date: string }[]
}

function longDate(value: string) {
  return formatHotelDate(value, { day: 'numeric', month: 'long', year: 'numeric' })
}
function nights(reservation: Reservation) {
  const start = Date.parse(`${reservation.checkIn}T00:00:00Z`)
  const end = Date.parse(`${reservation.checkOut}T00:00:00Z`)
  return Math.max(1, Math.round((end - start) / 86_400_000))
}
/** Keeps only rows that have something to show, so no document ever prints "undefined". */
function rows(entries: [string, string | number | null | undefined | false][]): DocumentLine[] {
  return entries
    .filter((entry): entry is [string, string | number] => entry[1] !== undefined && entry[1] !== null && entry[1] !== false && String(entry[1]).trim() !== '')
    .map(([label, value]) => ({ label, value: String(value) }))
}
function addressee(reservation: Reservation) {
  return reservation.billingType === 'Guest' ? reservation.guest : reservation.billingPerson || reservation.guest
}
function guestsText(reservation: Reservation) {
  if (!reservation.adults) return undefined
  const children = reservation.children ? `, ${reservation.children} child${reservation.children === 1 ? '' : 'ren'}` : ''
  return `${reservation.adults} adult${reservation.adults === 1 ? '' : 's'}${children}`
}
function base(kind: GuestDocument['kind'], title: string, number: string, reservation: Reservation, property: ApiProperty) {
  return { kind, title, number, issuedOn: property.business_date, hotelName: property.name, addressee: addressee(reservation) }
}

export function buildConfirmationLetter(reservation: Reservation, property: ApiProperty): GuestDocument {
  if (reservation.status === 'Cancelled') throw new Error('A cancelled booking has no confirmation letter.')
  const arrivalTime = reservation.expectedArrivalTime || reservation.arrivalTime
  return {
    ...base('confirmation', 'Reservation confirmation', reservation.id, reservation, property),
    lines: rows([
      ['Confirmation number', reservation.id],
      ['Guest', reservation.guest],
      ['Arrival', `${longDate(reservation.checkIn)}${arrivalTime ? `, about ${arrivalTime}` : ''}`],
      ['Departure', longDate(reservation.checkOut)],
      ['Nights', nights(reservation)],
      ['Room type', reservation.roomType],
      ['Room', reservation.room !== 'Unassigned' && reservation.room],
      ['Guests', guestsText(reservation)],
      ['Rate per night', peso(reservation.rate)],
      ['Meal plan', reservation.mealPlanLabel],
      ['Payment guarantee', reservation.paymentGuarantee],
      ['Deposit paid', (reservation.depositPaid || 0) > 0 && peso(reservation.depositPaid)],
      ['Special requests', reservation.specialRequests],
    ]),
    notes: [
      `Check-in is from ${property.check_in_time}; check-out is by ${property.check_out_time}.`,
      `Free cancellation up to ${property.cancellation_deadline_hours} hours before arrival. Later cancellations and no-shows may be charged under the hotel's policy.`,
      'Please bring a valid ID and quote your confirmation number on arrival.',
    ],
  }
}

export function buildVoucher(reservation: Reservation, property: ApiProperty): GuestDocument {
  if (reservation.status === 'Cancelled') throw new Error('A cancelled booking has no voucher.')
  return {
    ...base('voucher', 'Accommodation voucher', `VCH-${reservation.id}`, reservation, property),
    lines: rows([
      ['Voucher number', `VCH-${reservation.id}`],
      ['Confirmation number', reservation.id],
      ['Guest', reservation.guest],
      ['Stay dates', `${longDate(reservation.checkIn)} – ${longDate(reservation.checkOut)} (${nights(reservation)} night${nights(reservation) === 1 ? '' : 's'})`],
      ['Room type', reservation.roomType],
      ['Meal plan', reservation.mealPlanLabel],
      ['Included meals', reservation.includedMeals?.join(', ')],
      ['Extras', reservation.extras?.map((extra) => `${extra.name} ×${extra.quantity}`).join(', ')],
      ['Billed to', reservation.billingType === 'Guest' ? 'Guest' : reservation.billingPerson],
      ['Special requests', reservation.specialRequests],
    ]),
    notes: ['Present this voucher at the front desk on arrival. Services not listed above are paid by the guest.'],
  }
}

export function buildCreditNote(charge: FolioCharge, reservation: Reservation, property: ApiProperty): GuestDocument {
  if (charge.status !== 'Voided') throw new Error('Only a voided charge can be credited.')
  const number = `CN-${String(charge.apiId ?? 0).padStart(6, '0')}`
  return {
    ...base('credit-note', 'Credit note', number, reservation, property),
    lines: rows([
      ['Credit note number', number],
      ['Confirmation number', reservation.id],
      ['Original charge', charge.description],
      ['Charge date', longDate(charge.date)],
      ['Amount credited', peso(charge.originalAmount ?? charge.amount)],
      ['Reason', charge.voidReason],
      ['Voided on', charge.voidedAt && longDate(charge.voidedAt)],
    ]),
    notes: ['This amount has been removed from the guest folio and will not be billed.'],
  }
}

/** One Transport line: "Flight PR 103 from San Francisco", or "Bus: Victory Liner from Baguio". */
function transportText(reservation: Reservation) {
  if (reservation.transportMode === 'Flight' || (!reservation.transportMode && reservation.flightNumber)) {
    return [reservation.transportMode ?? 'Flight', reservation.flightNumber, reservation.flightOrigin && `from ${reservation.flightOrigin}`].filter(Boolean).join(' ') || undefined
  }
  if (!reservation.transportMode) return undefined
  return reservation.transportDetails ? `${reservation.transportMode}: ${reservation.transportDetails}` : reservation.transportMode
}

const BILLING_ON_CARD: Record<Reservation['billingType'], string> = {
  Guest: 'Guest account',
  Company: 'Charge to company (send bill)',
  'Third party': 'Charge to third party (send bill)',
}
const cardDate = new Intl.DateTimeFormat('en-GB', { timeZone: HOTEL_TIME_ZONE, day: 'numeric', month: 'short', year: 'numeric' })

/** "Ben Reyes on 23 Nov 2026": who accepted the booking and when it was confirmed. */
function acceptedText(reservation: Reservation) {
  if (!reservation.approvedBy) return undefined
  return reservation.approvedAt ? `${reservation.approvedBy} on ${cardDate.format(new Date(reservation.approvedAt))}` : reservation.approvedBy
}

function guaranteeText(reservation: Reservation) {
  if (!reservation.paymentGuarantee || reservation.paymentGuarantee === 'Not required') return 'No'
  const parts = ['Yes']
  if (reservation.guaranteedBy) parts.push(`by ${reservation.guaranteedBy}`)
  if (reservation.guaranteeAccountNumber) parts.push(`account ${reservation.guaranteeAccountNumber}`)
  return `${parts.join(' · ')} (${reservation.paymentGuarantee})`
}
function discountText(discount: Reservation['bookingDiscount']) {
  if (!discount || discount.amount <= 0) return undefined
  const size = discount.type === 'Percentage' && discount.value ? `${discount.value}% (${peso(discount.amount)})` : peso(discount.amount)
  return discount.reason ? `${size} · ${discount.reason}` : size
}
function joined(...parts: (string | undefined)[]) {
  const kept = parts.filter((part): part is string => Boolean(part?.trim()))
  return kept.length ? kept.join(' · ') : undefined
}

/** The individual reservation card (Fig. 2.1), filled from the booking, with its amendment record. */
export function buildReservationCard(reservation: Reservation, property: ApiProperty): GuestDocument {
  const arrivalTime = reservation.expectedArrivalTime || reservation.arrivalTime
  const pax = (reservation.adults || 0) + (reservation.children || 0)
  const room = reservation.room !== 'Unassigned' ? `room ${reservation.room}` : 'room to be assigned'
  return {
    ...base('reservation-card', 'Individual reservation card', reservation.id, reservation, property),
    addressee: reservation.guest,
    lines: rows([
      ['Reservation number', reservation.id],
      ['Guest name', reservation.guestTitle ? `${reservation.guestTitle} ${reservation.guest}` : reservation.guest],
      ['Company', reservation.companyName],
      ['Nationality', reservation.nationality],
      ['Address and phone', joined(reservation.guestAddress, reservation.guestPhone)],
      ['Booked by', joined(reservation.bookerName, reservation.bookerPhone)],
      ['Arrival', `${longDate(reservation.checkIn)}${arrivalTime ? `, ${arrivalTime}` : ''}`],
      ['Transport', transportText(reservation)],
      ['Upgrade', reservation.upgradeFrom ? `From ${reservation.upgradeFrom}, ${reservation.upgradeCharged ? 'charged' : 'free'}` : undefined],
      ['Departure', longDate(reservation.checkOut)],
      ['Room nights', nights(reservation)],
      ['Guest type', reservation.guestType],
      ['Billing', BILLING_ON_CARD[reservation.billingType]],
      ['Guaranteed', guaranteeText(reservation)],
      ['Discount', discountText(reservation.bookingDiscount)],
      ['Special remarks', reservation.specialRequests],
      ['Room', `${reservation.roomType || 'Room'} · ${pax || 1} pax · ${peso(reservation.rate)} · ${room}`],
      ['Received via', reservation.bookingSource],
      ['Received / entered by', reservation.enteredBy],
      ['Status', reservation.status === 'Pending' ? 'To be confirmed' : reservation.status],
      ['Accepted', acceptedText(reservation)],
    ]),
    notes: [],
    amendments: (reservation.amendments || []).map((change) => ({
      type: change.type,
      detail: change.detail,
      notedBy: change.notedBy || '—',
      date: cardDate.format(new Date(change.notedAt)),
    })),
  }
}

/**
 * The guest registration card the guest checks and signs at check-in. Pre-registration prints it the day before,
 * so only the signature is left when the guest arrives; the room may still read "to be assigned".
 */
export function buildRegistrationCard(reservation: Reservation, property: ApiProperty): GuestDocument {
  const arrivalTime = reservation.expectedArrivalTime || reservation.arrivalTime
  return {
    ...base('registration-card', 'Guest registration card', reservation.id, reservation, property),
    addressee: reservation.guest,
    lines: rows([
      ['Guest name(s)', [reservation.guestTitle ? `${reservation.guestTitle} ${reservation.guest}` : reservation.guest, ...(reservation.additionalGuests || [])].join(', ')],
      ['Reservation', reservation.id],
      ['Nationality', reservation.nationality],
      ['Address', reservation.guestAddress],
      ['Phone / email', joined(reservation.guestPhone, reservation.guestEmail)],
      ['Company', reservation.companyName],
      ['Billing', reservation.billingType === 'Guest' ? 'Guest' : reservation.billingPerson],
      ['Room', reservation.room !== 'Unassigned' ? `${reservation.room} · ${reservation.roomType || ''}`.replace(/ · $/, '') : `To be assigned · ${reservation.roomType || 'Room'}`],
      ['Arrival', `${longDate(reservation.checkIn)}${arrivalTime ? `, ${arrivalTime}` : ''}`],
      ['Departure', `${longDate(reservation.checkOut)}${reservation.lateCheckoutTime ? `, late check-out until ${reservation.lateCheckoutTime}` : ''}`],
      ['Room nights', nights(reservation)],
      ['Guests', guestsText(reservation)],
      ['Rate per night', peso(reservation.rate)],
      ['Meal plan', reservation.mealPlanLabel],
      ['Special requests', reservation.specialRequests],
      ['Passport / next destination', reservation.passportNumber ? joined(reservation.passportNumber, reservation.nextDestination) : undefined],
    ]),
    notes: [
      'I confirm that the details above are correct and agree to the hotel’s terms of stay.',
      'Valuables should be kept in the in-room safe or deposited at the front desk.',
    ],
  }
}
