import { ref } from 'vue'

/**
 * Bell desk (bellhops and porters, part of Front Office uniformed services). Like Restaurant and Housekeeping work,
 * this data lives in the app only:
 * nothing here is saved to the database, so it resets when the page reloads. Arrivals, departures and room numbers
 * come from the real reservations; the tasks and luggage log below are demo records.
 */

export type BellTaskKind = 'Arrival' | 'Departure' | 'Room move' | 'Delivery' | 'Other'
export type BellTaskStatus = 'Pending' | 'In progress' | 'Done'
export type BellTask = {
  id: string
  kind: BellTaskKind
  /** Room the bell staff goes to. For a room move, the new room. */
  room: string
  /** For a room move: the room the bags come from. */
  fromRoom?: string
  guest: string
  bags?: number
  note?: string
  assignedTo: string
  status: BellTaskStatus
  createdAt: string
  doneAt?: string
  /** Confirmation number of the booking the task is for, when there is one. */
  reservationId?: string
}

export type LuggageStatus = 'Stored' | 'Released'
export type LuggageTicket = {
  /** Claim ticket number, written on the tag and given to the guest. */
  ticket: string
  guest: string
  /** The guest's room, if they have one (bags held before check-in usually have none yet). */
  room?: string
  bags: number
  location: string
  storedAt: string
  storedBy: string
  status: LuggageStatus
  releasedAt?: string
  releasedBy?: string
  note?: string
}

export const bellStaffMembers = ref([
  { id: 'BELL-01', name: 'Marco Reyes', shift: 'Morning', status: 'On duty' },
  { id: 'BELL-02', name: 'Joel Bautista', shift: 'Morning', status: 'On duty' },
  { id: 'BELL-03', name: 'Kofi Owusu', shift: 'Evening', status: 'Off duty' },
])

export const luggageLocations = ['Bell room shelf A', 'Bell room shelf B', 'Bell room cage', 'Front desk back office']

function minutesAgo(minutes: number) {
  return new Date(Date.now() - minutes * 60000).toISOString()
}

export const bellTasks = ref<BellTask[]>([
  { id: 'BT-0003', kind: 'Delivery', room: '105', guest: 'Kenji Sato', note: 'Parcel left at the front desk', assignedTo: 'Joel Bautista', status: 'In progress', createdAt: minutesAgo(12) },
  { id: 'BT-0002', kind: 'Departure', room: '103', guest: 'Maria Santos', bags: 2, note: 'Taxi booked for 11:30', assignedTo: 'Marco Reyes', status: 'Pending', createdAt: minutesAgo(25) },
  { id: 'BT-0001', kind: 'Arrival', room: '101', guest: 'Kwame Mensah', bags: 3, assignedTo: 'Marco Reyes', status: 'Done', createdAt: minutesAgo(140), doneAt: minutesAgo(120) },
])

export const luggageTickets = ref<LuggageTicket[]>([
  { ticket: 'LG-1002', guest: 'Ben Cruz', bags: 2, location: 'Bell room shelf A', storedAt: minutesAgo(90), storedBy: 'Marco Reyes', status: 'Stored', note: 'Early arrival, room not ready' },
  { ticket: 'LG-1001', guest: 'Anna Lee', room: '102', bags: 1, location: 'Bell room cage', storedAt: minutesAgo(300), storedBy: 'Joel Bautista', status: 'Released', releasedAt: minutesAgo(200), releasedBy: 'Joel Bautista' },
])

let taskCounter = 3
let ticketCounter = 1002

export function addBellTask(task: Omit<BellTask, 'id' | 'status' | 'createdAt' | 'assignedTo'> & { assignedTo?: string }): BellTask {
  taskCounter += 1
  const created: BellTask = {
    ...task,
    id: `BT-${String(taskCounter).padStart(4, '0')}`,
    assignedTo: task.assignedTo || 'Unassigned',
    status: 'Pending',
    createdAt: new Date().toISOString(),
  }
  bellTasks.value.unshift(created)
  return created
}

export function advanceBellTask(task: BellTask) {
  if (task.status === 'Pending') task.status = 'In progress'
  else if (task.status === 'In progress') {
    task.status = 'Done'
    task.doneAt = new Date().toISOString()
  }
}

/** True when an open (not done) task of this kind already exists for the booking, so the same job is not created twice. */
export function hasOpenTask(kind: BellTaskKind, reservationId: string) {
  return bellTasks.value.some((task) => task.kind === kind && task.reservationId === reservationId && task.status !== 'Done')
}

export function storeLuggage(entry: Omit<LuggageTicket, 'ticket' | 'storedAt' | 'status'>): LuggageTicket {
  ticketCounter += 1
  const ticket: LuggageTicket = { ...entry, ticket: `LG-${ticketCounter}`, storedAt: new Date().toISOString(), status: 'Stored' }
  luggageTickets.value.unshift(ticket)
  return ticket
}

export function releaseLuggage(ticket: LuggageTicket, releasedBy: string) {
  ticket.status = 'Released'
  ticket.releasedAt = new Date().toISOString()
  ticket.releasedBy = releasedBy
}
