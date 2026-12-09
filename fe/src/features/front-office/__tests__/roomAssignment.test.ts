import { describe, expect, it } from 'vitest'
import { assignmentRule } from '../roomAssignment'

describe('assignmentRule', () => {
  it.each([
    [{ bookingKind: 'Walk-in', checkIn: '2026-11-23', businessDate: '2026-11-23', isVip: false }, 'Walk-in', 'Automatic', ['Automatic', 'Manual']],
    [{ bookingKind: 'Reservation', checkIn: '2026-11-23', businessDate: '2026-11-23', isVip: false }, 'Same-day arrival', 'Automatic', ['Automatic', 'Manual', 'Later']],
    [{ bookingKind: 'Reservation', checkIn: '2026-11-30', businessDate: '2026-11-23', isVip: false }, 'Advance reservation', 'Later', ['Later']],
    [{ bookingKind: 'Group booking', checkIn: '2026-11-23', businessDate: '2026-11-23', isVip: false }, 'Group reservation', 'Automatic', ['Automatic', 'Manual', 'Later']],
    [{ bookingKind: 'Reservation', checkIn: '2026-11-30', businessDate: '2026-11-23', isVip: true }, 'VIP reservation', 'Manual', ['Later']],
  ])('assignmentRule %#', (input, kind, recommended, allowedNow) => {
    expect(assignmentRule(input as never)).toEqual({ kind, recommended, allowedNow })
  })

  it('VIP outranks walk-in', () => {
    expect(assignmentRule({ bookingKind: 'Walk-in', checkIn: '2026-11-23', businessDate: '2026-11-23', isVip: true })).toMatchObject({ kind: 'VIP reservation', recommended: 'Manual', allowedNow: ['Automatic', 'Manual'] })
  })
})
