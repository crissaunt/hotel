import { ref } from 'vue'
import { reservations } from '@/features/front-office/stores/reservations'
import { hotelTimeKey } from '@/utils/time'
import { housekeepingDeskApi, type ApiMaintenanceRequest } from '@/api/housekeepingDesk'

export type HousekeepingTaskState = 'Clean' | 'Dirty' | 'Cleaning' | 'Inspection' | 'Pick up'
export type GuestServiceRequest = 'DND' | 'MUR'
export type HousekeepingOccupancy = 'Occupied' | 'Vacant'
export type HousekeepingRoom = {
  /** Database id, used in API calls. */
  id?: number
  number: string
  floor: number
  building?: string | null
  view?: string | null
  notes?: string | null
  type: string
  occupancy: HousekeepingOccupancy
  taskState: HousekeepingTaskState
  outOfService?: boolean
  updatedAt: string
  alert?: boolean
  /** Combined status code worked out by the server. */
  statusCode?: RoomStatusCode
  /** Guest request on an occupied room: Do not disturb or Make up room. */
  serviceRequest?: GuestServiceRequest
  blocks?: { id: number; kind: 'House use' | 'Out of order' | 'Out of service'; startsOn: string; endsOn: string; reason: string }[]
}
export type HousekeepingWorkTask = {
  id: string
  room: string
  job: string
  category: 'Cleaning' | 'Maintenance' | 'Cleaning areas'
  status: 'Pending' | 'In Progress' | 'Completed'
  assigned: string
  priority: 'Low' | 'Medium' | 'High'
  duration: number
}
export type MaintenanceRequestStatus = 'Reported' | 'In Progress' | 'Completed'
export type MaintenanceRequest = {
  id: string
  room: string
  category: 'Electrical' | 'HVAC' | 'Plumbing' | 'Carpentry' | 'Appliance' | 'General'
  priority: 'Low' | 'Normal' | 'High'
  status: MaintenanceRequestStatus
  description: string
  assigned: string
  reportedAt: string
  /** Database id, used in API calls. */
  apiId?: number
  /** True when the request takes the room out of service until it is fixed. */
  blocksRoom?: boolean
  reportedBy?: string
}
export type MaintenanceCostEntry = {
  id: string
  requestId: string
  room: string
  category: MaintenanceRequest['category']
  description: string
  amount: number
  costCentre: 'Maintenance'
  date: string
  recordedAt: string
  technician: string
}
export type HousekeepingInspection = { id: string; room: string; score: number; inspector: string; inspectedAt: string; note: string }

function currentTime() {
  return hotelTimeKey()
}

/** The 60 rooms, loaded from the API by loadFrontOffice(). Change them through api.updateRoom, then reload. */
export const housekeepingRooms = ref<HousekeepingRoom[]>([])
export const housekeepingInspections = ref<HousekeepingInspection[]>([])
export const housekeepingPublicSpaces = ref([
  { name: 'Lobby', taskState: 'Clean' as HousekeepingTaskState, updatedAt: currentTime() },
  { name: 'Restaurant', taskState: 'Clean' as HousekeepingTaskState, updatedAt: currentTime() },
  { name: 'Bar', taskState: 'Clean' as HousekeepingTaskState, updatedAt: currentTime() },
  { name: 'Pool deck', taskState: 'Dirty' as HousekeepingTaskState, updatedAt: currentTime() },
  { name: 'Public restrooms', taskState: 'Cleaning' as HousekeepingTaskState, updatedAt: currentTime() },
  { name: 'Main corridors', taskState: 'Clean' as HousekeepingTaskState, updatedAt: currentTime() },
  { name: 'Meeting rooms', taskState: 'Clean' as HousekeepingTaskState, updatedAt: currentTime() },
  { name: 'Fitness center', taskState: 'Clean' as HousekeepingTaskState, updatedAt: currentTime() },
  { name: 'Elevators', taskState: 'Clean' as HousekeepingTaskState, updatedAt: currentTime() },
])
export const housekeepingWorkTasks = ref<HousekeepingWorkTask[]>([
  { id: 'HK100008', room: 'Lobby', job: 'Public area cleaning', category: 'Cleaning areas', status: 'Pending', assigned: 'Kofi Mensah', priority: 'Medium', duration: 40 },
  { id: 'HK100007', room: '204', job: 'Air conditioning check', category: 'Maintenance', status: 'Pending', assigned: 'Adwoa Manu', priority: 'High', duration: 30 },
  { id: 'HK100006', room: '102', job: 'Cleaning', category: 'Cleaning', status: 'In Progress', assigned: 'Salamatu Iddrisu', priority: 'Medium', duration: 25 },
  { id: 'HK100005', room: '105', job: 'Deep clean', category: 'Cleaning', status: 'Pending', assigned: 'Salamatu Iddrisu', priority: 'High', duration: 60 },
  { id: 'HK100004', room: '201', job: 'Turndown', category: 'Cleaning', status: 'Pending', assigned: 'Ama Serwaa', priority: 'Medium', duration: 20 },
  { id: 'HK100003', room: '104', job: 'Inspection', category: 'Cleaning', status: 'Pending', assigned: 'Adwoa Manu', priority: 'High', duration: 15 },
  { id: 'HK100002', room: '103', job: 'Cleaning', category: 'Cleaning', status: 'Pending', assigned: 'Ama Serwaa', priority: 'Medium', duration: 25 },
  { id: 'HK100001', room: '101', job: 'Cleaning', category: 'Cleaning', status: 'Completed', assigned: 'Ama Serwaa', priority: 'Medium', duration: 25 },
])

// Starts empty: the old sample jobs (e.g. a leak in room 102) made rooms look out of service
// while the server knew nothing about them. Load these from the API once it exposes maintenance jobs.
export const maintenanceRequests = ref<MaintenanceRequest[]>([])
export const maintenanceCostCentre = ref<MaintenanceCostEntry[]>([
  { id: 'MC-0001', requestId: 'MNT-003', room: 'Public area', category: 'Electrical', description: 'Replaced two corridor bulbs', amount: 120, costCentre: 'Maintenance', date: '2026-10-31', recordedAt: '2026-10-31T16:00:00.000Z', technician: 'Unassigned' },
])

/**
 * Combined room status, the way a real property management system shows it:
 * occupancy from the front desk (is a guest checked in?) plus condition from housekeeping (is it clean?).
 */
export type RoomStatusCode = 'VI' | 'VC' | 'VD' | 'PU' | 'OI' | 'OC' | 'OD' | 'OOO' | 'OOS'
export const roomStatusCodes: { code: RoomStatusCode; label: string; meaning: string }[] = [
  { code: 'VI', label: 'Vacant inspected', meaning: 'Empty, cleaned, and inspected. Best room to give' },
  { code: 'VC', label: 'Vacant clean', meaning: 'Ready to sell and assign' },
  { code: 'VD', label: 'Vacant dirty', meaning: 'Empty, needs cleaning before sale' },
  { code: 'PU', label: 'Pick up', meaning: 'Needs minor cleaning or final touch-ups before sale' },
  { code: 'OI', label: 'Occupied inspected', meaning: 'Guest in house, room serviced and inspected' },
  { code: 'OC', label: 'Occupied clean', meaning: 'Guest in house, room serviced' },
  { code: 'OD', label: 'Occupied dirty', meaning: 'Guest in house, needs service' },
  { code: 'OOS', label: 'Out of service', meaning: 'Open maintenance job; still counts in inventory' },
  { code: 'OOO', label: 'Out of order', meaning: 'Removed from inventory; cannot be sold' },
]
export const guestServiceRequests: { code: GuestServiceRequest; label: string; meaning: string }[] = [
  { code: 'DND', label: 'Do not disturb', meaning: 'Guest asks for no disturbance. Housekeeping skips the room' },
  { code: 'MUR', label: 'Make up room', meaning: 'Guest asks housekeeping to service the room' },
]
export function guestServiceRequestClass(code: GuestServiceRequest) {
  return { DND: 'bg-[#fbe3e3] text-[#8f3b3b]', MUR: 'bg-[#e4f1fb] text-[#2f5f8a]' }[code]
}
export function roomStatusCode(roomNumber: string): RoomStatusCode {
  const room = housekeepingRooms.value.find((item) => item.number === roomNumber)
  if (room?.statusCode) return room.statusCode
  if (room?.outOfService) return 'OOO'
  if (maintenanceRequests.value.some((request) => request.room === roomNumber && request.status !== 'Completed')) return 'OOS'
  const occupied = reservations.value.some((reservation) => reservation.status === 'In house' && reservation.room === roomNumber)
  const clean = room?.taskState === 'Clean'
  return `${occupied ? 'O' : 'V'}${clean ? 'C' : 'D'}` as RoomStatusCode
}
export function roomStatusCodeClass(code: RoomStatusCode) {
  return {
    VI: 'bg-[#d4efdd] text-[#245c3a]',
    VC: 'bg-[#e3f4e9] text-[#2f6b45]',
    PU: 'bg-[#fdf1d9] text-[#7a5d16]',
    OI: 'bg-[#dbe7fa] text-[#2c4d82]',
    VD: 'bg-[#fff1cc] text-[#7a5d16]',
    OC: 'bg-[#e4edfb] text-[#35588f]',
    OD: 'bg-[#efe3fb] text-[#64408a]',
    OOS: 'bg-[#fde8dc] text-[#94502c]',
    OOO: 'bg-[#f5dede] text-[#943b3b]',
  }[code]
}

/** A request from the API, in the shape the Housekeeping and Rooms pages use. */
export function mapMaintenanceRequest(item: ApiMaintenanceRequest): MaintenanceRequest {
  return {
    id: item.request_number,
    apiId: item.id,
    room: item.room_number ?? item.area_name ?? '',
    category: item.category,
    priority: item.priority,
    status: item.status,
    description: item.description,
    assigned: '',
    reportedAt: item.reported_at ?? '',
    blocksRoom: item.blocks_room,
    reportedBy: item.reported_by ?? undefined,
  }
}

/** Replaces the shared list with the requests the server holds. */
export async function loadMaintenanceRequests() {
  maintenanceRequests.value = (await housekeepingDeskApi.maintenance.list()).map(mapMaintenanceRequest)
}
