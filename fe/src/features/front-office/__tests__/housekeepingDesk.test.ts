import { describe, expect, it, vi } from 'vitest'
import { arrivalReadiness, cleaningLoad, readinessBoard, statusCounts } from '@/features/front-office/housekeepingDesk'
import type { Reservation } from '@/features/front-office/stores/reservations'
import { loadMaintenanceRequests, maintenanceRequests, type HousekeepingRoom, type RoomStatusCode } from '@/features/housekeeping/stores/housekeeping'

vi.mock('@/api/housekeepingDesk', () => ({
  housekeepingDeskApi: {
    maintenance: {
      list: vi.fn(async () => [{
        id: 1, request_number: 'MR-000001', room_id: 5, room_number: '201', area_name: null, category: 'Plumbing', priority: 'High',
        status: 'Reported', blocks_room: true, description: 'Leak', reported_at: '2026-12-09T08:00:00+08:00', reported_by: 'Front desk', completed_at: null,
      }]),
    },
  },
}))

function stay(overrides: Partial<Reservation>): Reservation {
  return { id: 'RES-1', apiId: 1, guest: 'Anna Lee', room: '201', roomType: 'Deluxe', checkIn: '2026-12-09', checkOut: '2026-12-11', status: 'Confirmed', arrivalTime: '14:00', expectedArrivalTime: '14:00', ...overrides } as Reservation
}

function room(number: string, statusCode: RoomStatusCode | undefined, taskState: HousekeepingRoom['taskState'] = 'Clean'): HousekeepingRoom {
  return { number, floor: 2, type: 'Deluxe', occupancy: 'Vacant', taskState, updatedAt: '', statusCode }
}

describe('arrivalReadiness', () => {
  const arrival = stay({ room: '201' })

  it('treats an inspected room as ready and a clean, uninspected room as awaiting inspection', () => {
    expect(arrivalReadiness(arrival, room('201', 'VI'))).toBe('Ready')
    expect(arrivalReadiness(arrival, room('201', 'VC'))).toBe('Awaiting inspection')
  })

  it('reports a room still being cleaned, dirty, occupied or blocked', () => {
    expect(arrivalReadiness(arrival, room('201', 'VD', 'Cleaning'))).toBe('Being cleaned')
    expect(arrivalReadiness(arrival, room('201', 'VD'))).toBe('Dirty')
    expect(arrivalReadiness(arrival, room('201', 'PU', 'Pick up'))).toBe('Dirty')
    expect(arrivalReadiness(arrival, room('201', 'OD'))).toBe('Guest still in room')
    expect(arrivalReadiness(arrival, room('201', 'OC'))).toBe('Guest still in room')
    expect(arrivalReadiness(arrival, room('201', 'OI'))).toBe('Guest still in room')
    expect(arrivalReadiness(arrival, room('201', 'OOO'))).toBe('Out of order')
    expect(arrivalReadiness(arrival, room('201', 'OOS'))).toBe('Out of order')
  })

  it('reports an arrival with no room', () => {
    expect(arrivalReadiness(stay({ room: 'Unassigned' }), undefined)).toBe('No room assigned')
    expect(arrivalReadiness(arrival, undefined)).toBe('No room assigned')
  })
})

describe('readinessBoard', () => {
  it('lists rooms that are not ready first, and leaves out bookings that have checked out', () => {
    const early = stay({ id: 'RES-1', apiId: 1, guest: 'Early', room: '101', arrivalTime: '10:00', expectedArrivalTime: '10:00' })
    const late = stay({ id: 'RES-2', apiId: 2, guest: 'Late', room: '102', arrivalTime: '15:00', expectedArrivalTime: '15:00' })
    const gone = stay({ id: 'RES-3', apiId: 3, guest: 'Gone', room: '103', status: 'Checked out' })
    const rooms = [room('101', 'VI'), room('102', 'VD')]

    const board = readinessBoard([early, late, gone], rooms, '2026-12-09')

    expect(board.map((row) => row.reservation.guest)).toEqual(['Late', 'Early'])
    expect(board[0].readiness).toBe('Dirty')
    expect(board[1].readiness).toBe('Ready')
  })
})

describe('cleaningLoad', () => {
  it('splits in-house stays into departures and stayovers, and counts arrivals due today', () => {
    const leaving = stay({ id: 'RES-1', guest: 'Leaving', room: '101', status: 'In house', checkIn: '2026-12-07', checkOut: '2026-12-09' })
    const staying = stay({ id: 'RES-2', guest: 'Staying', room: '102', status: 'In house', checkIn: '2026-12-07', checkOut: '2026-12-10' })
    const arriving = stay({ id: 'RES-3', guest: 'Arriving', room: '103', status: 'Confirmed', checkIn: '2026-12-09', checkOut: '2026-12-11' })

    const load = cleaningLoad([leaving, staying, arriving], '2026-12-09')

    expect(load.departures.map((item) => item.guest)).toEqual(['Leaving'])
    expect(load.stayovers.map((item) => item.guest)).toEqual(['Staying'])
    expect(load.arrivals.map((item) => item.guest)).toEqual(['Arriving'])
  })
})

describe('statusCounts', () => {
  it('counts rooms per combined status code and reports zero for the rest', () => {
    const counts = statusCounts([room('101', 'VC'), room('102', 'VC'), room('103', 'OOS')])

    expect(counts.VC).toBe(2)
    expect(counts.OOS).toBe(1)
    expect(counts.VI).toBe(0)
    expect(counts.OD).toBe(0)
  })
})

describe('loadMaintenanceRequests', () => {
  it('maps the server requests into the shared list', async () => {
    await loadMaintenanceRequests()

    expect(maintenanceRequests.value[0]).toMatchObject({ id: 'MR-000001', apiId: 1, room: '201', status: 'Reported', blocksRoom: true, reportedBy: 'Front desk' })
  })
})
