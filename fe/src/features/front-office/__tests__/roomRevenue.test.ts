import { describe, expect, it } from 'vitest'
import { roomRevenue } from '../stores/folio'
import type { Reservation } from '../stores/reservations'

const stay = (overrides: Record<string, unknown> = {}) => ({
  checkIn: '2026-11-28',
  checkOut: '2026-11-30',
  rate: 100,
  nightlyRates: [],
  ...overrides,
}) as unknown as Reservation

describe('roomRevenue', () => {
  it('uses the rate for every night when no room lines are posted yet', () => {
    expect(roomRevenue(stay({ roomCharges: [] }))).toBe(200)
  })

  it('uses the posted amount for a night audited and the rate for the rest', () => {
    const roomCharges = [{ id: '1', type: 'room', amount: 150, status: 'Posted', date: '2026-11-28T00:00:00.000000Z', description: 'Room' }]
    expect(roomRevenue(stay({ roomCharges }))).toBe(250)
  })

  it('ignores voided room lines', () => {
    const roomCharges = [{ id: '1', type: 'room', amount: 150, status: 'Voided', date: '2026-11-28', description: 'Room' }]
    expect(roomRevenue(stay({ roomCharges }))).toBe(200)
  })

  it('falls back to the rate when there is no folio at all', () => {
    expect(roomRevenue(stay())).toBe(200)
  })
})
