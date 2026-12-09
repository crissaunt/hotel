import { describe, expect, test } from 'vitest'
import type { Reservation } from '../stores/reservations'
import { arrivalsDue, departuresDue, isEarlyDeparture, isPreRegistered, preRegistrationList, remainingNights, roomMoveKind, undeliveredMessages, wakeUpCallsOn } from '../deskBoard'

const today = '2026-12-09'
function stay(overrides: Partial<Reservation>): Reservation {
  return { id: 'RES-0', billingPerson: 'Guest', billingType: 'Guest', status: 'Confirmed', purpose: 'Leisure', room: 'Unassigned', checkIn: today, arrivalTime: '14:00', checkOut: '2026-12-11', guest: 'Guest', rate: 2000, otherCharges: 0, ...overrides }
}
const ids = (list: Reservation[]) => list.map((reservation) => reservation.id)

describe('arrivalsDue', () => {
  test('keeps today’s arrivals and late arrivals, by expected time', () => {
    const list = [
      stay({ id: 'today-late', arrivalTime: '18:00' }),
      stay({ id: 'late-arrival', checkIn: '2026-12-08', arrivalTime: '15:00' }),
      stay({ id: 'tomorrow', checkIn: '2026-12-10' }),
      stay({ id: 'over', checkIn: '2026-12-07', checkOut: today }),
      stay({ id: 'in-house', status: 'In house' }),
      stay({ id: 'cancelled', status: 'Cancelled' }),
    ]
    expect(ids(arrivalsDue(list, today))).toEqual(['late-arrival', 'today-late'])
  })
})

describe('preRegistrationList', () => {
  test('lists pending and confirmed bookings arriving that day', () => {
    const list = [stay({ id: 'a', checkIn: '2026-12-10' }), stay({ id: 'b', checkIn: '2026-12-10', status: 'Waitlisted' }), stay({ id: 'c' })]
    expect(ids(preRegistrationList(list, '2026-12-10'))).toEqual(['a'])
  })
  test('is done once a room is on the booking and the card is ready', () => {
    expect(isPreRegistered(stay({ room: '204', preArrival: { registrationPrepared: true } }))).toBe(true)
    expect(isPreRegistered(stay({ room: 'Unassigned', preArrival: { registrationPrepared: true } }))).toBe(false)
    expect(isPreRegistered(stay({ room: '204' }))).toBe(false)
  })
})

describe('departuresDue', () => {
  test('lists overdue guests first, then late check-outs by time', () => {
    const list = [
      stay({ id: 'late-15', status: 'In house', checkOut: today, lateCheckoutTime: '15:00', room: '101' }),
      stay({ id: 'standard', status: 'In house', checkOut: today, room: '102' }),
      stay({ id: 'overdue', status: 'In house', checkOut: '2026-12-08', room: '103' }),
      stay({ id: 'staying', status: 'In house', checkOut: '2026-12-12' }),
    ]
    expect(ids(departuresDue(list, today))).toEqual(['overdue', 'standard', 'late-15'])
  })
  test('a departure before the booked date is early', () => {
    expect(isEarlyDeparture(stay({ status: 'In house', checkOut: '2026-12-12' }), today)).toBe(true)
    expect(isEarlyDeparture(stay({ status: 'In house', checkOut: today }), today)).toBe(false)
  })
})

describe('wakeUpCallsOn', () => {
  test('lists the day’s calls still to make first, by time', () => {
    const list = [
      stay({ id: 'a', status: 'In house', wakeUpCalls: [{ id: 1, date: today, time: '07:00', note: '', status: 'Completed' }, { id: 2, date: '2026-12-10', time: '06:00', note: '', status: 'Scheduled' }] }),
      stay({ id: 'b', status: 'In house', wakeUpCalls: [{ id: 3, date: today, time: '08:30', note: 'Taxi', status: 'Scheduled' }, { id: 4, date: today, time: '06:15', note: '', status: 'Scheduled' }] }),
      stay({ id: 'c', status: 'Checked out', wakeUpCalls: [{ id: 5, date: today, time: '05:00', note: '', status: 'Scheduled' }] }),
    ]
    expect(wakeUpCallsOn(list, today).map((call) => call.id)).toEqual([4, 3, 1])
  })
})

describe('undeliveredMessages', () => {
  test('keeps undelivered messages for in-house guests, oldest first', () => {
    const list = [
      stay({ id: 'a', status: 'In house', guestMessages: [{ id: 1, from: 'Ana', message: 'x', takenAt: '2026-12-09T10:00:00Z' }, { id: 2, from: 'Ben', message: 'y', takenAt: '2026-12-09T08:00:00Z', deliveredAt: '2026-12-09T09:00:00Z' }] }),
      stay({ id: 'b', status: 'In house', guestMessages: [{ id: 3, from: 'Cy', message: 'z', takenAt: '2026-12-09T09:00:00Z' }] }),
      stay({ id: 'c', status: 'Checked out', guestMessages: [{ id: 4, from: 'Dee', message: 'w', takenAt: '2026-12-09T07:00:00Z' }] }),
    ]
    expect(undeliveredMessages(list).map((entry) => entry.message.id)).toEqual([3, 1])
  })
})

describe('roomMoveKind', () => {
  test('compares the room types and their rates', () => {
    expect(roomMoveKind('Deluxe', 3000, 'Deluxe', 3000)).toBe('Same type')
    expect(roomMoveKind('Standard', 2000, 'Deluxe', 3000)).toBe('Upgrade')
    expect(roomMoveKind('Suite', 5000, 'Deluxe', 3000)).toBe('Downgrade')
    expect(roomMoveKind('Twin', 2500, 'Double', 2500)).toBe('Room type change')
  })
})

describe('remainingNights', () => {
  test('runs from today to the night before departure', () => {
    expect(remainingNights(today, '2026-12-12')).toEqual(['2026-12-09', '2026-12-10', '2026-12-11'])
    expect(remainingNights(today, today)).toEqual([])
  })
})
