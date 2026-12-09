import { describe, expect, test } from 'vitest'
import type { Reservation } from '../stores/reservations'
import { groupArrivals } from '../arrivalList'

function stay(overrides: Partial<Reservation>): Reservation {
  return { id: 'RES-0', billingPerson: 'Guest', billingType: 'Guest', status: 'Confirmed', purpose: 'Leisure', room: 'Unassigned', checkIn: '2026-12-08', arrivalTime: '14:00', checkOut: '2026-12-10', guest: 'Guest', rate: 2000, otherCharges: 0, ...overrides }
}
const summary = (groups: ReturnType<typeof groupArrivals>) => groups.map((g) => ({ reference: g.reference, stays: g.stays.length }))

describe('groupArrivals', () => {
  test('groups only the members arriving that day', () => {
    const reservations = [
      stay({ id: 'RES-1', guest: 'Ann', groupReference: 'ACME' }),
      stay({ id: 'RES-2', guest: 'Ben', groupReference: 'ACME' }),
      stay({ id: 'RES-3', guest: 'Cy', groupReference: 'ACME', checkIn: '2026-12-09' }),
      stay({ id: 'RES-4', guest: 'Dee' }),
    ]
    expect(summary(groupArrivals(reservations, '2026-12-08'))).toEqual([{ reference: 'ACME', stays: 2 }, { reference: null, stays: 1 }])
    expect(summary(groupArrivals(reservations, '2026-12-09'))).toEqual([{ reference: 'ACME', stays: 1 }])
  })
  test('leaves out cancelled and in-house stays', () => {
    const reservations = [
      stay({ id: 'RES-1', status: 'Cancelled' }),
      stay({ id: 'RES-2', status: 'In house' }),
      stay({ id: 'RES-3', status: 'Pending' }),
    ]
    expect(summary(groupArrivals(reservations, '2026-12-08'))).toEqual([{ reference: null, stays: 1 }])
  })
  test('orders each group by arrival time, then guest', () => {
    const reservations = [
      stay({ id: 'RES-1', guest: 'Ben', groupReference: 'ACME', arrivalTime: '16:00' }),
      stay({ id: 'RES-2', guest: 'Ann', groupReference: 'ACME', arrivalTime: '16:00' }),
      stay({ id: 'RES-3', guest: 'Cy', groupReference: 'ACME', arrivalTime: '09:00' }),
    ]
    expect(groupArrivals(reservations, '2026-12-08')[0].stays.map((r) => r.guest)).toEqual(['Cy', 'Ann', 'Ben'])
  })
})
