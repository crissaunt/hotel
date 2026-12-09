import type { GuestMessage, Reservation } from '@/features/front-office/stores/reservations'

/**
 * The front desk board's lists, worked out from the bookings on the hotel's business date.
 * Kept pure so they can be unit-tested; DeskBoard.vue renders them.
 */
const ARRIVING = ['Pending', 'Confirmed', 'Clash']
const byRoom = (a: Reservation, b: Reservation) => a.room.localeCompare(b.room, undefined, { numeric: true }) || a.guest.localeCompare(b.guest)

/** Guests due to check in now: arriving today, plus late arrivals whose stay has not ended. Earliest expected first. */
export function arrivalsDue(reservations: Reservation[], today: string) {
  return reservations
    .filter((reservation) => ARRIVING.includes(reservation.status) && reservation.checkIn <= today && reservation.checkOut > today)
    .sort((a, b) => (a.expectedArrivalTime || a.arrivalTime || '').localeCompare(b.expectedArrivalTime || b.arrivalTime || '') || a.guest.localeCompare(b.guest))
}

/** A late arrival was booked to arrive before today and has not checked in. */
export function isLateArrival(reservation: Reservation, today: string) {
  return ARRIVING.includes(reservation.status) && reservation.checkIn < today
}

/** Bookings arriving on a later date (usually tomorrow) that the desk prepares ahead: room blocked, registration card printed. */
export function preRegistrationList(reservations: Reservation[], date: string) {
  return reservations.filter((reservation) => ['Pending', 'Confirmed'].includes(reservation.status) && reservation.checkIn === date)
    .sort((a, b) => (a.expectedArrivalTime || a.arrivalTime || '').localeCompare(b.expectedArrivalTime || b.arrivalTime || '') || a.guest.localeCompare(b.guest))
}

/** Done when a room is on the booking and its registration card is ready. */
export function isPreRegistered(reservation: Reservation) {
  return reservation.room !== 'Unassigned' && Boolean(reservation.preArrival?.registrationPrepared)
}

export function inHouseList(reservations: Reservation[]) {
  return reservations.filter((reservation) => reservation.status === 'In house').sort(byRoom)
}

/** In-house guests due out today or overdue. Overdue first, then late check-outs last, by agreed time. */
export function departuresDue(reservations: Reservation[], today: string) {
  return reservations.filter((reservation) => reservation.status === 'In house' && reservation.checkOut <= today)
    .sort((a, b) => a.checkOut.localeCompare(b.checkOut) || (a.lateCheckoutTime || '').localeCompare(b.lateCheckoutTime || '') || byRoom(a, b))
}

/** Checking out before the booked departure date. */
export function isEarlyDeparture(reservation: Reservation, today: string) {
  return reservation.status === 'In house' && reservation.checkOut > today
}

export type WakeUpEntry = { reservation: Reservation; id?: number; time: string; note: string; status: 'Scheduled' | 'Completed' | 'Cancelled' }

/** Every wake-up call booked for a day, for guests in house or arriving. Calls still to make come first, by time. */
export function wakeUpCallsOn(reservations: Reservation[], date: string): WakeUpEntry[] {
  const order = { Scheduled: 0, Completed: 1, Cancelled: 2 }
  return reservations
    .filter((reservation) => reservation.status === 'In house' || ARRIVING.includes(reservation.status))
    .flatMap((reservation) => (reservation.wakeUpCalls || []).filter((call) => call.date === date).map((call) => ({ reservation, id: call.id, time: call.time, note: call.note, status: call.status })))
    .sort((a, b) => order[a.status] - order[b.status] || a.time.localeCompare(b.time))
}

export type MessageEntry = { reservation: Reservation; message: GuestMessage }

/** Messages not yet handed to in-house guests, oldest first. */
export function undeliveredMessages(reservations: Reservation[]): MessageEntry[] {
  return reservations.filter((reservation) => reservation.status === 'In house')
    .flatMap((reservation) => (reservation.guestMessages || []).filter((message) => !message.deliveredAt).map((message) => ({ reservation, message })))
    .sort((a, b) => a.message.takenAt.localeCompare(b.message.takenAt))
}

export type RoomMoveKind = 'Same type' | 'Upgrade' | 'Downgrade' | 'Room type change'

/** How a room move compares to the current room: by type, then by the types' rates. */
export function roomMoveKind(currentType: string, currentTypeRate: number, newType: string, newTypeRate: number): RoomMoveKind {
  if (currentType === newType) return 'Same type'
  if (newTypeRate > currentTypeRate) return 'Upgrade'
  if (newTypeRate < currentTypeRate) return 'Downgrade'
  return 'Room type change'
}

/** The nights still to be stayed, from today up to the night before departure, as YYYY-MM-DD. */
export function remainingNights(today: string, checkOut: string) {
  const nights: string[] = []
  const cursor = new Date(`${today}T12:00:00Z`)
  const end = new Date(`${checkOut}T12:00:00Z`)
  while (cursor < end) {
    nights.push(cursor.toISOString().slice(0, 10))
    cursor.setUTCDate(cursor.getUTCDate() + 1)
  }
  return nights
}
