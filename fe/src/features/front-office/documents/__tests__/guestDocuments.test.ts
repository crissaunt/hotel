import { describe, expect, test } from 'vitest'
import type { ApiProperty } from '@/api/types'
import type { FolioCharge, Reservation } from '@/features/front-office/stores/reservations'
import { buildConfirmationLetter, buildCreditNote, buildRegistrationCard, buildReservationCard, buildVoucher } from '../guestDocuments'

function reservation(overrides: Partial<Reservation> = {}): Reservation {
  return {
    id: 'RES-0001', billingPerson: 'Mariama Seidu', billingType: 'Guest', status: 'Confirmed', purpose: 'Leisure',
    room: '104', roomType: 'Deluxe', checkIn: '2026-11-24', arrivalTime: '15:00', checkOut: '2026-11-26',
    guest: 'Mariama Seidu', rate: 2500, otherCharges: 0, adults: 2, children: 0, paymentGuarantee: 'Card pre-authorized',
    ...overrides,
  }
}
function property(overrides: Partial<ApiProperty> = {}): ApiProperty {
  return {
    name: 'CTHM Hotel', currency: 'PHP', vat_rate: '0.12', business_date: '2026-11-23', cancellation_deadline_hours: 24,
    city_ledger_payment_days: 30, check_in_time: '14:00', check_out_time: '12:00', ...overrides,
  }
}
const voided: FolioCharge = { description: 'Minibar', date: '2026-11-23', amount: 350, status: 'Voided', apiId: 42, voidReason: 'Posted twice', voidedAt: '2026-11-23T20:00:00' }

describe('reservation card upgrade', () => {
  test('says whether the upgrade was free or charged', () => {
    const free = buildReservationCard(reservation({ upgradeFrom: 'Deluxe', upgradeCharged: false }), property())
    expect(free.lines.find((l) => l.label === 'Upgrade')?.value).toBe('From Deluxe, free')
    const charged = buildReservationCard(reservation({ upgradeFrom: 'Deluxe', upgradeCharged: true }), property())
    expect(charged.lines.find((l) => l.label === 'Upgrade')?.value).toBe('From Deluxe, charged')
  })
})

describe('reservation card transport', () => {
  test('a bus shows its details', () => {
    const doc = buildReservationCard(reservation({ transportMode: 'Bus', transportDetails: 'Victory Liner from Baguio' }), property())
    expect(doc.lines.find((l) => l.label === 'Transport')?.value).toBe('Bus: Victory Liner from Baguio')
  })
  test('a flight shows its number and origin', () => {
    const doc = buildReservationCard(reservation({ transportMode: 'Flight', flightNumber: 'PR 103', flightOrigin: 'San Francisco' }), property())
    expect(doc.lines.find((l) => l.label === 'Transport')?.value).toBe('Flight PR 103 from San Francisco')
  })
})

describe('reservation card guest name', () => {
  test('shows the title before the guest name', () => {
    const doc = buildReservationCard(reservation({ guest: 'Ama Serwaa', guestTitle: 'Ms.' }), property())
    expect(doc.lines.find((l) => l.label === 'Guest name')?.value).toBe('Ms. Ama Serwaa')
  })
})

describe('confirmation letter', () => {
  test('lists the booking and the special requests', () => {
    const doc = buildConfirmationLetter(reservation({ id: 'RES-0915', specialRequests: 'Twin beds' }), property({ check_in_time: '14:00' }))
    expect(doc.kind).toBe('confirmation')
    expect(doc.title).toBe('Reservation confirmation')
    expect(doc.number).toBe('RES-0915')
    expect(doc.issuedOn).toBe('2026-11-23')
    expect(doc.hotelName).toBe('CTHM Hotel')
    expect(doc.lines.find((l) => l.label === 'Special requests')?.value).toBe('Twin beds')
    expect(doc.lines.find((l) => l.label === 'Nights')?.value).toBe('2')
    expect(doc.lines.find((l) => l.label === 'Rate per night')?.value).toBe('₱2,500.00')
    expect(doc.notes.join(' ')).toContain('14:00')
    expect(doc.notes.join(' ')).toContain('24 hours')
  })
  test('omits special requests when there are none', () => {
    expect(buildConfirmationLetter(reservation({ specialRequests: undefined }), property()).lines.map((l) => l.label)).not.toContain('Special requests')
  })
  test('omits the room when none is assigned', () => {
    expect(buildConfirmationLetter(reservation({ room: 'Unassigned' }), property()).lines.map((l) => l.label)).not.toContain('Room')
  })
  test('never prints undefined or null', () => {
    const doc = buildConfirmationLetter(reservation({ roomType: undefined, paymentGuarantee: undefined, adults: undefined }), property())
    expect(JSON.stringify(doc)).not.toMatch(/undefined|null/)
  })
  test('refuses a confirmation letter for a cancelled booking', () => {
    expect(() => buildConfirmationLetter(reservation({ status: 'Cancelled' }), property())).toThrow('A cancelled booking has no confirmation letter.')
  })
})

describe('voucher', () => {
  test('voucher number is built from the confirmation number', () => {
    expect(buildVoucher(reservation({ id: 'RES-0915' }), property()).number).toBe('VCH-RES-0915')
  })
  test('company bookings are addressed to the company', () => {
    const doc = buildVoucher(reservation({ billingType: 'Company', billingPerson: 'Acme Corp' }), property())
    expect(doc.addressee).toBe('Acme Corp')
    expect(doc.lines.find((l) => l.label === 'Billed to')?.value).toBe('Acme Corp')
  })
  test('refuses a voucher for a cancelled booking', () => {
    expect(() => buildVoucher(reservation({ status: 'Cancelled' }), property())).toThrow('A cancelled booking has no voucher.')
  })
})

describe('credit note', () => {
  test('credit note number pads the folio entry id', () => {
    const doc = buildCreditNote(voided, reservation(), property())
    expect(doc.number).toBe('CN-000042')
    expect(doc.lines.find((l) => l.label === 'Reason')?.value).toBe('Posted twice')
    expect(doc.lines.find((l) => l.label === 'Amount credited')?.value).toBe('₱350.00')
  })
  test('credits the original amount of a split charge', () => {
    expect(buildCreditNote({ ...voided, originalAmount: 500 }, reservation(), property()).lines.find((l) => l.label === 'Amount credited')?.value).toBe('₱500.00')
  })
  test('refuses a credit note for a posted charge', () => {
    expect(() => buildCreditNote({ ...voided, status: 'Posted' }, reservation(), property())).toThrow('Only a voided charge can be credited.')
  })
})

describe('individual reservation card (Fig. 2.1)', () => {
  const card = () => buildReservationCard(reservation({
    id: 'RES-0915', companyName: 'Acme Corp', nationality: 'Filipino', guestAddress: '12 Mabini St, Makati City', guestPhone: '0917 555 0101',
    bookerName: 'Liza Cruz', bookerPhone: '0918 222 3344', flightNumber: 'PR 103', flightOrigin: 'San Francisco',
    guestType: 'Balikbayan', billingType: 'Company', paymentGuarantee: 'Company account', guaranteedBy: 'Company', guaranteeAccountNumber: 'CA-0042',
    bookingDiscount: { type: 'Percentage', value: 10, amount: 500, reason: 'Corporate agreement' }, specialRequests: 'Room on a lower floor',
    bookingSource: 'Fax', enteredBy: 'Rosa Santos', approvedBy: 'Ben Reyes', approvedAt: '2026-11-23T10:00:00+08:00',
    amendments: [{ type: 'Extension', detail: 'Departure 26 Nov 2026 → 27 Nov 2026', notedBy: 'Rosa Santos', notedAt: '2026-11-23T10:00:00+08:00' }],
  }), property())
  const value = (label: string) => card().lines.find((line) => line.label === label)?.value

  test('carries every field on the card', () => {
    expect(card().kind).toBe('reservation-card')
    expect(card().title).toBe('Individual reservation card')
    expect(value('Reservation number')).toBe('RES-0915')
    expect(value('Company')).toBe('Acme Corp')
    expect(value('Address and phone')).toBe('12 Mabini St, Makati City · 0917 555 0101')
    expect(value('Booked by')).toBe('Liza Cruz · 0918 222 3344')
    expect(value('Transport')).toBe('Flight PR 103 from San Francisco')
    expect(value('Room nights')).toBe('2')
    expect(value('Guest type')).toBe('Balikbayan')
    expect(value('Billing')).toBe('Charge to company (send bill)')
    expect(value('Guaranteed')).toBe('Yes · by Company · account CA-0042 (Company account)')
    expect(value('Discount')).toBe('10% (₱500.00) · Corporate agreement')
    expect(value('Special remarks')).toBe('Room on a lower floor')
    expect(value('Room')).toBe('Deluxe · 2 pax · ₱2,500.00 · room 104')
    expect(value('Received via')).toBe('Fax')
    expect(value('Received / entered by')).toBe('Rosa Santos')
    expect(value('Status')).toBe('Confirmed')
    expect(value('Accepted')).toBe('Ben Reyes on 23 Nov 2026')
  })
  test('lists the amendments with who noted them', () => {
    expect(card().amendments).toEqual([{ type: 'Extension', detail: 'Departure 26 Nov 2026 → 27 Nov 2026', notedBy: 'Rosa Santos', date: '23 Nov 2026' }])
  })
  test('shows an unguaranteed booking still to be confirmed', () => {
    const doc = buildReservationCard(reservation({ status: 'Pending', paymentGuarantee: 'Not required', approvedBy: undefined }), property())
    expect(doc.lines.find((line) => line.label === 'Guaranteed')?.value).toBe('No')
    expect(doc.lines.find((line) => line.label === 'Status')?.value).toBe('To be confirmed')
    expect(doc.lines.map((line) => line.label)).not.toContain('Accepted')
  })
  test('a cancelled booking still prints its card', () => {
    expect(buildReservationCard(reservation({ status: 'Cancelled' }), property()).lines.find((line) => line.label === 'Status')?.value).toBe('Cancelled')
  })
})

describe('registration card', () => {
  const line = (card: ReturnType<typeof buildRegistrationCard>, label: string) => card.lines.find((item) => item.label === label)?.value
  test('names every guest and the assigned room', () => {
    const card = buildRegistrationCard(reservation({ additionalGuests: ['Kofi Seidu'] }), property())
    expect(line(card, 'Guest name(s)')).toBe('Mariama Seidu, Kofi Seidu')
    expect(line(card, 'Room')).toBe('104 · Deluxe')
    expect(card.kind).toBe('registration-card')
  })
  test('a pre-registered card without a room says it is still to be assigned', () => {
    expect(line(buildRegistrationCard(reservation({ room: 'Unassigned' }), property()), 'Room')).toBe('To be assigned · Deluxe')
  })
  test('shows an agreed late check-out with the departure', () => {
    expect(line(buildRegistrationCard(reservation({ lateCheckoutTime: '15:00' }), property()), 'Departure')).toMatch(/2026, late check-out until 15:00$/)
  })
})
