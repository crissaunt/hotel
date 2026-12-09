import type { Reservation } from '@/features/front-office/stores/reservations'

/**
 * Links between client profiles and bookings, for the client directory. Kept pure so they can be unit-tested.
 */
const newestFirst = (a: Reservation, b: Reservation) => b.checkIn.localeCompare(a.checkIn) || b.id.localeCompare(a.id)

/** Every booking a guest profile is the lead guest on, newest first. */
export function staysForGuest(reservations: Reservation[], guestId: number) {
  return reservations.filter((reservation) => reservation.guestId === `GU-${guestId}`).sort(newestFirst)
}

/** Every booking billed to or booked through an account. Older bookings without an account link match by name. */
export function staysForAccount(reservations: Reservation[], accountId: number, name: string) {
  const key = name.trim().toLowerCase()
  return reservations.filter((reservation) => reservation.companyId === accountId
    || (!reservation.companyId && [reservation.companyName, reservation.billingType === 'Company' ? reservation.billingPerson : ''].some((value) => value?.trim().toLowerCase() === key)))
    .sort(newestFirst)
}

const CLOSED = ['Cancelled', 'No show', 'Refused', 'Checked out']

export type GroupProfile = {
  reference: string
  stays: Reservation[]
  arrival: string
  departure: string
  guests: string[]
  account: string
  /** Rooms still arriving or in house. */
  activeRooms: number
  inHouse: number
}

/** Group bookings, one profile per group reference: its rooms, dates, guests and billed account. Upcoming and current groups first. */
export function groupProfiles(reservations: Reservation[], today: string): GroupProfile[] {
  const groups = new Map<string, Reservation[]>()
  for (const reservation of reservations) {
    const reference = reservation.groupReference?.trim()
    if (reference) groups.set(reference, [...(groups.get(reference) || []), reservation])
  }
  return [...groups.entries()].map(([reference, stays]) => {
    const sorted = [...stays].sort((a, b) => a.checkIn.localeCompare(b.checkIn) || a.room.localeCompare(b.room, undefined, { numeric: true }))
    const live = sorted.filter((stay) => !CLOSED.includes(stay.status))
    return {
      reference,
      stays: sorted,
      arrival: sorted[0]!.checkIn,
      departure: sorted.reduce((latest, stay) => (stay.checkOut > latest ? stay.checkOut : latest), sorted[0]!.checkOut),
      guests: [...new Set(sorted.map((stay) => stay.guest))],
      account: sorted.find((stay) => stay.companyName)?.companyName || sorted.find((stay) => stay.billingType !== 'Guest')?.billingPerson || '',
      activeRooms: live.length,
      inHouse: sorted.filter((stay) => stay.status === 'In house').length,
    }
  }).sort((a, b) => {
    const aCurrent = a.departure >= today ? 0 : 1
    const bCurrent = b.departure >= today ? 0 : 1
    return aCurrent - bCurrent || (aCurrent ? b.arrival.localeCompare(a.arrival) : a.arrival.localeCompare(b.arrival))
  })
}

export type IdDocumentStatus = 'Expired' | 'Expires soon' | 'Valid'

/** Whether the identity document on file can still be accepted. Soon means within 60 days. */
export function idDocumentStatus(expiresOn: string | null | undefined, today: string): IdDocumentStatus | null {
  if (!expiresOn) return null
  if (expiresOn < today) return 'Expired'
  const soon = new Date(`${today}T12:00:00Z`)
  soon.setUTCDate(soon.getUTCDate() + 60)
  return expiresOn <= soon.toISOString().slice(0, 10) ? 'Expires soon' : 'Valid'
}
