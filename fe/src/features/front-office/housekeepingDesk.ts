import { arrivalsDue } from '@/features/front-office/deskBoard'
import type { Reservation } from '@/features/front-office/stores/reservations'
import type { HousekeepingRoom, RoomStatusCode } from '@/features/housekeeping/stores/housekeeping'

/** What the desk can do with an arrival, given its room's state. */
export type Readiness = 'Ready' | 'Awaiting inspection' | 'Being cleaned' | 'Dirty' | 'Guest still in room' | 'Out of order' | 'No room assigned'

const OCCUPIED: RoomStatusCode[] = ['OC', 'OD', 'OI']
const BLOCKED: RoomStatusCode[] = ['OOO', 'OOS']
const READINESS_ORDER: Record<Readiness, number> = {
  'Guest still in room': 0,
  Dirty: 1,
  'Out of order': 2,
  'Being cleaned': 3,
  'Awaiting inspection': 4,
  'No room assigned': 5,
  Ready: 6,
}

export function arrivalReadiness(reservation: Reservation, room: HousekeepingRoom | undefined): Readiness {
  if (reservation.room === 'Unassigned' || !room) return 'No room assigned'
  const code = room.statusCode
  if (code === 'VI') return 'Ready'
  if (code === 'VC') return 'Awaiting inspection'
  if (code && BLOCKED.includes(code)) return 'Out of order'
  if (code && OCCUPIED.includes(code)) return 'Guest still in room'
  if (room.taskState === 'Cleaning') return 'Being cleaned'
  return 'Dirty'
}

/** Today's arrivals with their room's readiness. Rooms that are not ready come first; arrival time order is kept within each group. */
export function readinessBoard(reservations: Reservation[], rooms: HousekeepingRoom[], today: string) {
  const roomByNumber = new Map(rooms.map((room) => [room.number, room]))
  return arrivalsDue(reservations, today)
    .map((reservation) => {
      const room = roomByNumber.get(reservation.room)
      return { reservation, room, readiness: arrivalReadiness(reservation, room) }
    })
    .sort((a, b) => READINESS_ORDER[a.readiness] - READINESS_ORDER[b.readiness])
}

/** The day's cleaning work: rooms to turn over (departures), rooms to service (stayovers) and arrivals due today. */
export function cleaningLoad(reservations: Reservation[], today: string) {
  const inHouse = reservations.filter((reservation) => reservation.status === 'In house')
  return {
    departures: inHouse.filter((reservation) => reservation.checkOut === today),
    stayovers: inHouse.filter((reservation) => reservation.checkIn < today && reservation.checkOut > today),
    arrivals: arrivalsDue(reservations, today),
  }
}

/** How many rooms sit in each combined status code. */
export function statusCounts(rooms: HousekeepingRoom[]): Record<RoomStatusCode, number> {
  const counts: Record<RoomStatusCode, number> = { VI: 0, VC: 0, VD: 0, PU: 0, OI: 0, OC: 0, OD: 0, OOO: 0, OOS: 0 }
  for (const room of rooms) {
    if (room.statusCode) counts[room.statusCode] += 1
  }
  return counts
}
