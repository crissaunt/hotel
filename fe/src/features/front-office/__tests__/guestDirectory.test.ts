import { describe, expect, test } from 'vitest'
import type { Reservation } from '../stores/reservations'
import { groupProfiles, idDocumentStatus, staysForAccount, staysForGuest } from '../guestDirectory'

const today = '2026-12-09'
function stay(overrides: Partial<Reservation>): Reservation {
  return { id: 'RES-0', billingPerson: 'Guest', billingType: 'Guest', status: 'Confirmed', purpose: 'Leisure', room: 'Unassigned', checkIn: today, arrivalTime: '14:00', checkOut: '2026-12-11', guest: 'Guest', rate: 2000, otherCharges: 0, ...overrides }
}
const ids = (list: Reservation[]) => list.map((reservation) => reservation.id)

describe('staysForGuest', () => {
  test('matches the guest record, not the name, newest first', () => {
    const list = [
      stay({ id: 'old', guestId: 'GU-7', checkIn: '2026-01-02' }),
      stay({ id: 'new', guestId: 'GU-7', checkIn: '2026-11-02' }),
      stay({ id: 'same-name', guestId: 'GU-8', guest: 'Guest' }),
    ]
    expect(ids(staysForGuest(list, 7))).toEqual(['new', 'old'])
  })
})

describe('staysForAccount', () => {
  test('matches the account id, and by name only for bookings with no account link', () => {
    const list = [
      stay({ id: 'linked', companyId: 3, companyName: 'Acme' }),
      stay({ id: 'other-acme', companyId: 4, companyName: 'Acme' }),
      stay({ id: 'unlinked', billingType: 'Company', billingPerson: 'acme ' }),
      stay({ id: 'guest-billed', billingPerson: 'Acme' }),
    ]
    expect(ids(staysForAccount(list, 3, 'Acme')).sort()).toEqual(['linked', 'unlinked'])
  })
})

describe('groupProfiles', () => {
  test('gathers each group’s rooms, dates, guests and account', () => {
    const list = [
      stay({ id: 'a', groupReference: 'WED-01', guest: 'Ana', checkIn: '2026-12-12', checkOut: '2026-12-14', companyName: 'Island Trips', room: '102' }),
      stay({ id: 'b', groupReference: 'WED-01', guest: 'Ben', checkIn: '2026-12-12', checkOut: '2026-12-15', status: 'Cancelled', room: '101' }),
      stay({ id: 'c', guest: 'Solo' }),
    ]
    const [group] = groupProfiles(list, today)
    expect(group).toMatchObject({ reference: 'WED-01', arrival: '2026-12-12', departure: '2026-12-15', guests: ['Ben', 'Ana'], account: 'Island Trips', activeRooms: 1, inHouse: 0 })
    expect(groupProfiles(list, today)).toHaveLength(1)
  })
  test('lists current and upcoming groups before past ones', () => {
    const list = [
      stay({ id: 'past', groupReference: 'OLD', checkIn: '2026-10-01', checkOut: '2026-10-03', status: 'Checked out' }),
      stay({ id: 'later', groupReference: 'LATER', checkIn: '2027-01-05', checkOut: '2027-01-07' }),
      stay({ id: 'now', groupReference: 'NOW', checkIn: '2026-12-08', checkOut: '2026-12-10', status: 'In house' }),
    ]
    expect(groupProfiles(list, today).map((group) => group.reference)).toEqual(['NOW', 'LATER', 'OLD'])
  })
})

describe('idDocumentStatus', () => {
  test('flags expired and soon-to-expire documents', () => {
    expect(idDocumentStatus('2026-12-01', today)).toBe('Expired')
    expect(idDocumentStatus('2027-01-20', today)).toBe('Expires soon')
    expect(idDocumentStatus('2028-01-01', today)).toBe('Valid')
    expect(idDocumentStatus(null, today)).toBeNull()
  })
})
