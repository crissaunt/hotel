import { ref, watch } from 'vue'

export type HousekeepingStaffMember = { id: string; name: string; role: string; status: 'Active' | 'Off duty' }
export type HousekeepingRoomAssignment = { id: string; staffName: string; rooms: string[]; label: string }

export const housekeepingStaffMembers = ref<HousekeepingStaffMember[]>([
  { id: 'HKST-001', name: 'Ama Serwaa', role: 'Room attendant', status: 'Active' },
  { id: 'HKST-002', name: 'Yaw Boateng', role: 'Room attendant', status: 'Active' },
  { id: 'HKST-003', name: 'Salamatu Iddrisu', role: 'Room attendant', status: 'Active' },
  { id: 'HKST-004', name: 'Adwoa Manu', role: 'Housekeeping supervisor', status: 'Active' },
  { id: 'HKST-005', name: 'Kofi Mensah', role: 'Public area attendant', status: 'Active' },
])

const initialRoomAssignments: HousekeepingRoomAssignment[] = [
  { id: 'RSA-001', staffName: 'Ama Serwaa', rooms: ['101', '102', '103', '104', '105', '201', '202', '203'], label: 'Lower floors' },
  { id: 'RSA-002', staffName: 'Yaw Boateng', rooms: ['204', '205', '301', '302', '303', '304', '305'], label: 'Upper floors' },
]

function normalizeAssignments(saved: unknown): HousekeepingRoomAssignment[] | null {
  if (!Array.isArray(saved)) return null
  const owners = new Map<string, HousekeepingRoomAssignment>()
  const assignedRooms = new Set<string>()
  for (const item of saved) {
    if (!item || typeof item !== 'object') continue
    const value = item as Partial<HousekeepingRoomAssignment>
    if (typeof value.staffName !== 'string' || !Array.isArray(value.rooms) || typeof value.label !== 'string') continue
    const rooms = value.rooms.filter((room): room is string => typeof room === 'string' && !assignedRooms.has(room))
    if (!rooms.length) continue
    const key = `${value.staffName.trim().toLowerCase()}|${value.label.trim().toLowerCase()}`
    const assignment = owners.get(key) || {
      id: typeof value.id === 'string' ? value.id : `RSA-${Date.now().toString(36).toUpperCase()}`,
      staffName: value.staffName,
      rooms: [],
      label: value.label,
    }
    assignment.rooms.push(...rooms)
    assignment.rooms.forEach((room) => assignedRooms.add(room))
    owners.set(key, assignment)
  }
  return [...owners.values()]
}

function loadRoomAssignments(): HousekeepingRoomAssignment[] {
  try {
    const current = localStorage.getItem('housekeeping-room-assignments')
    if (current) return normalizeAssignments(JSON.parse(current)) ?? initialRoomAssignments

    // Migrate saved room coverage from the old shift-based format, keeping one responsible attendant per room.
    const previous = localStorage.getItem('housekeeping-room-shift-assignments')
    if (previous) {
      const migrated = normalizeAssignments(JSON.parse(previous)) ?? initialRoomAssignments
      localStorage.setItem('housekeeping-room-assignments', JSON.stringify(migrated))
      localStorage.removeItem('housekeeping-room-shift-assignments')
      return migrated
    }
  } catch {
    // Keep the sample coverage if browser storage is unavailable or invalid.
  }
  return initialRoomAssignments
}

export const housekeepingRoomAssignments = ref<HousekeepingRoomAssignment[]>(loadRoomAssignments())

watch(housekeepingRoomAssignments, (assignments) => {
  try {
    localStorage.setItem('housekeeping-room-assignments', JSON.stringify(assignments))
  } catch {
    // Assignments remain available for the current session if storage is unavailable.
  }
}, { deep: true })
