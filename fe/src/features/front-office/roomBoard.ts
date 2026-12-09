import type { Reservation } from '@/features/front-office/stores/reservations'
import type { HousekeepingRoom } from '@/features/housekeeping/stores/housekeeping'

/**
 * Room management views worked out from rooms, bookings and room blocks: availability by type, the room diary,
 * the floor plan corridor and front office / housekeeping discrepancies. Pure, so they can be unit-tested.
 */
export type RoomBlockEntry = NonNullable<HousekeepingRoom['blocks']>[number]

/** Statuses that hold a room for their nights. Waitlisted, cancelled and finished stays do not. */
const HOLDING = ['Pending', 'Confirmed', 'Clash', 'In house']

/** `count` consecutive dates from `start`, as YYYY-MM-DD. */
export function dayKeys(start: string, count: number) {
  const cursor = new Date(`${start}T12:00:00Z`)
  return Array.from({ length: count }, () => {
    const key = cursor.toISOString().slice(0, 10)
    cursor.setUTCDate(cursor.getUTCDate() + 1)
    return key
  })
}

const coversNight = (from: string, to: string, night: string) => from <= night && to > night
export function blockOn(room: Pick<HousekeepingRoom, 'blocks'>, night: string) {
  return room.blocks?.find((block) => coversNight(block.startsOn, block.endsOn, night))
}

export type AvailabilityNight = { date: string; free: number; booked: number; blocked: number }
export type AvailabilityRow = { type: string; rooms: number; nights: AvailabilityNight[] }

/**
 * Rooms of each type still free on each night: rooms of the type, less blocked rooms, less bookings holding
 * that type (assigned or not). Rooms flagged out of order count as blocked on every night shown.
 */
export function availabilityByType(rooms: HousekeepingRoom[], reservations: Reservation[], nights: string[]): AvailabilityRow[] {
  const types = [...new Set(rooms.map((room) => room.type))].sort()
  return types.map((type) => {
    const typeRooms = rooms.filter((room) => room.type === type)
    const holding = reservations.filter((reservation) => HOLDING.includes(reservation.status)
      && (reservation.roomType || rooms.find((room) => room.number === reservation.room)?.type) === type)
    return {
      type,
      rooms: typeRooms.length,
      nights: nights.map((date) => {
        const blocked = typeRooms.filter((room) => room.outOfService || blockOn(room, date)).length
        const booked = holding.filter((reservation) => coversNight(reservation.checkIn, reservation.checkOut, date)).length
        return { date, blocked, booked, free: Math.max(0, typeRooms.length - blocked - booked) }
      }),
    }
  })
}

export type DiarySegment =
  | { kind: 'booking'; start: number; span: number; reservation: Reservation; continuesBefore: boolean; continuesAfter: boolean }
  | { kind: 'block'; start: number; span: number; block: RoomBlockEntry; continuesBefore: boolean; continuesAfter: boolean }

/** A room's line in the diary: its bookings and blocks, clipped to the nights shown, as column offsets. */
export function diarySegments(room: HousekeepingRoom, reservations: Reservation[], nights: string[]): DiarySegment[] {
  if (!nights.length) return []
  const first = nights[0]!
  const end = dayKeys(nights[nights.length - 1]!, 2)[1]!
  const place = (from: string, to: string) => {
    const start = Math.max(0, nights.findIndex((night) => night >= from))
    const last = nights.filter((night) => night < to).length - 1
    return { start, span: last - start + 1, continuesBefore: from < first, continuesAfter: to > end }
  }
  const bookings = reservations
    .filter((reservation) => reservation.room === room.number && [...HOLDING, 'Checked out'].includes(reservation.status) && reservation.checkIn < end && reservation.checkOut > first)
    .map((reservation) => ({ kind: 'booking' as const, reservation, ...place(reservation.checkIn, reservation.checkOut) }))
  const blocks = (room.blocks || [])
    .filter((block) => block.startsOn < end && block.endsOn > first)
    .map((block) => ({ kind: 'block' as const, block, ...place(block.startsOn, block.endsOn) }))
  return [...blocks, ...bookings].filter((segment) => segment.span > 0).sort((a, b) => a.start - b.start)
}

/** A floor's rooms on the two sides of the corridor: odd numbers on one side, even on the other, in order. */
export function corridorSides(rooms: HousekeepingRoom[]) {
  const sorted = [...rooms].sort((a, b) => a.number.localeCompare(b.number, undefined, { numeric: true }))
  const isOdd = (room: HousekeepingRoom) => Number(room.number.replace(/\D+/g, '').slice(-1)) % 2 === 1
  return { odd: sorted.filter(isOdd), even: sorted.filter((room) => !isOdd(room)) }
}

export type DiscrepancyKind = 'Skip' | 'Sleeper' | 'Booked into a blocked room'
export type RoomDiscrepancy = { room: HousekeepingRoom; kind: DiscrepancyKind; detail: string; reservation?: Reservation }

/**
 * Where the front office and housekeeping disagree about a room today:
 * a skip (the desk has a guest in house, housekeeping found the room vacant), a sleeper (housekeeping found
 * the room occupied, the desk has nobody in it), and a booking assigned to a room that is blocked out of order or service.
 */
export function roomDiscrepancies(rooms: HousekeepingRoom[], reservations: Reservation[], today: string): RoomDiscrepancy[] {
  const result: RoomDiscrepancy[] = []
  for (const room of rooms) {
    const stay = reservations.find((reservation) => reservation.status === 'In house' && reservation.room === room.number)
    const housekeepingOccupied = room.occupancy === 'Occupied'
    if (stay && !housekeepingOccupied) {
      result.push({ room, kind: 'Skip', reservation: stay, detail: `The desk has ${stay.guest} in house, but housekeeping reported the room vacant.` })
    } else if (!stay && housekeepingOccupied) {
      result.push({ room, kind: 'Sleeper', detail: 'Housekeeping reported the room occupied, but no guest is checked in.' })
    }
    const block = blockOn(room, today)
    const blocked = room.outOfService || (block && block.kind !== 'House use')
    const booked = blocked && reservations.find((reservation) => reservation.room === room.number && ['Pending', 'Confirmed', 'Clash'].includes(reservation.status)
      && reservation.checkIn <= today && reservation.checkOut > today)
    if (booked) {
      result.push({ room, kind: 'Booked into a blocked room', reservation: booked, detail: `${booked.guest} (${booked.id}) is due in a room that is ${block ? block.kind.toLowerCase() : 'out of order'}. Assign another room.` })
    }
  }
  return result.sort((a, b) => a.room.number.localeCompare(b.room.number, undefined, { numeric: true }))
}
