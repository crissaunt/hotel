import { describe, expect, test } from 'vitest'
import type { Reservation } from '../stores/reservations'
import type { HousekeepingRoom } from '@/features/housekeeping/stores/housekeeping'
import { availabilityByType, corridorSides, dayKeys, diarySegments, roomDiscrepancies } from '../roomBoard'

const today = '2026-12-09'
function room(number: string, overrides: Partial<HousekeepingRoom> = {}): HousekeepingRoom {
  return { id: Number(number), number, floor: Number(number[0]), type: 'Deluxe', occupancy: 'Vacant', taskState: 'Clean', updatedAt: '', ...overrides }
}
function stay(overrides: Partial<Reservation>): Reservation {
  return { id: 'RES-0', billingPerson: 'Guest', billingType: 'Guest', status: 'Confirmed', purpose: 'Leisure', room: 'Unassigned', roomType: 'Deluxe', checkIn: today, arrivalTime: '14:00', checkOut: '2026-12-11', guest: 'Guest', rate: 2000, otherCharges: 0, ...overrides }
}

describe('dayKeys', () => {
  test('counts days across a month end', () => {
    expect(dayKeys('2026-12-30', 4)).toEqual(['2026-12-30', '2026-12-31', '2027-01-01', '2027-01-02'])
  })
})

describe('availabilityByType', () => {
  test('takes blocked rooms and bookings (assigned or not) off each night', () => {
    const rooms = [room('101'), room('102', { blocks: [{ id: 1, kind: 'Out of order', startsOn: '2026-12-10', endsOn: '2026-12-11', reason: 'Leak' }] }), room('103'), room('201', { type: 'Suite' })]
    const reservations = [
      stay({ id: 'a', room: '101', checkIn: today, checkOut: '2026-12-11' }),
      stay({ id: 'b', checkIn: '2026-12-10', checkOut: '2026-12-11' }),
      stay({ id: 'waitlisted', status: 'Waitlisted' }),
      stay({ id: 'suite', roomType: 'Suite', status: 'In house' }),
    ]
    const [deluxe, suite] = availabilityByType(rooms, reservations, dayKeys(today, 2))
    expect(deluxe!.nights.map((night) => night.free)).toEqual([2, 0])
    expect(deluxe!.nights[1]).toMatchObject({ booked: 2, blocked: 1 })
    expect(suite!.nights.map((night) => night.free)).toEqual([0, 0])
  })
})

describe('diarySegments', () => {
  test('clips bookings and blocks to the nights shown', () => {
    const diaryRoom = room('101', { blocks: [{ id: 1, kind: 'House use', startsOn: '2026-12-12', endsOn: '2026-12-20', reason: 'Staff' }] })
    const reservations = [stay({ id: 'a', room: '101', checkIn: '2026-12-07', checkOut: '2026-12-10' }), stay({ id: 'other-room', room: '102' })]
    const segments = diarySegments(diaryRoom, reservations, dayKeys(today, 5))
    expect(segments.map(({ kind, start, span, continuesBefore, continuesAfter }) => ({ kind, start, span, continuesBefore, continuesAfter }))).toEqual([
      { kind: 'booking', start: 0, span: 1, continuesBefore: true, continuesAfter: false },
      { kind: 'block', start: 3, span: 2, continuesBefore: false, continuesAfter: true },
    ])
  })
})

describe('corridorSides', () => {
  test('puts odd and even room numbers on opposite sides, in order', () => {
    const sides = corridorSides([room('104'), room('101'), room('103'), room('102')])
    expect(sides.odd.map((item) => item.number)).toEqual(['101', '103'])
    expect(sides.even.map((item) => item.number)).toEqual(['102', '104'])
  })
})

describe('roomDiscrepancies', () => {
  test('finds skips, sleepers and bookings in blocked rooms', () => {
    const rooms = [room('101'), room('102', { occupancy: 'Occupied' }), room('103', { occupancy: 'Occupied' }), room('104', { outOfService: true })]
    const reservations = [
      stay({ id: 'skip', status: 'In house', room: '101', guest: 'Ana' }),
      stay({ id: 'fine', status: 'In house', room: '103' }),
      stay({ id: 'blocked', room: '104', guest: 'Ben' }),
    ]
    expect(roomDiscrepancies(rooms, reservations, today).map((item) => [item.room.number, item.kind])).toEqual([
      ['101', 'Skip'],
      ['102', 'Sleeper'],
      ['104', 'Booked into a blocked room'],
    ])
  })
})
