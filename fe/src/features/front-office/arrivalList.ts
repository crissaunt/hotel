import type { Reservation, ReservationStatus } from './stores/reservations'

/** Stays on the arrival list: booked or awaiting confirmation. */
const ARRIVING: ReservationStatus[] = ['Pending', 'Confirmed']

/** One block of the arrival list: a group booking's members, or the individual guests (reference null). */
export type ArrivalGroup = { reference: string | null; stays: Reservation[] }

/**
 * Stays arriving on `date`, grouped by group reference (groups first, in reference order), then individual guests.
 * Within each block, stays go by arrival time, then guest name. Blocks with no stays are left out.
 */
export function groupArrivals(reservations: Reservation[], date: string): ArrivalGroup[] {
  const arriving = reservations.filter((reservation) => reservation.checkIn === date && ARRIVING.includes(reservation.status))
  const byArrival = (a: Reservation, b: Reservation) => (a.arrivalTime || '').localeCompare(b.arrivalTime || '') || a.guest.localeCompare(b.guest)

  const groups = new Map<string, Reservation[]>()
  const individuals: Reservation[] = []
  for (const reservation of arriving) {
    if (reservation.groupReference) {
      groups.set(reservation.groupReference, [...(groups.get(reservation.groupReference) ?? []), reservation])
    } else {
      individuals.push(reservation)
    }
  }

  const result: ArrivalGroup[] = [...groups.keys()]
    .sort((a, b) => a.localeCompare(b))
    .map((reference) => ({ reference, stays: [...(groups.get(reference) ?? [])].sort(byArrival) }))
  if (individuals.length) result.push({ reference: null, stays: individuals.sort(byArrival) })
  return result
}
