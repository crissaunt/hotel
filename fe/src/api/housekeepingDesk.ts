import { http } from '@/api/http'

type Data<T> = { data: T }

/** Maintenance requests as the API returns them (see MaintenanceRequestController). */
export type MaintenancePriority = 'Low' | 'Normal' | 'High'
export type MaintenanceCategory = 'Electrical' | 'HVAC' | 'Plumbing' | 'Carpentry' | 'Appliance' | 'General'
export type MaintenanceStatus = 'Reported' | 'In Progress' | 'Completed'
export type ApiMaintenanceRequest = {
  id: number
  request_number: string
  room_id: number | null
  room_number: string | null
  area_name: string | null
  category: MaintenanceCategory
  priority: MaintenancePriority
  status: MaintenanceStatus
  blocks_room: boolean
  description: string
  reported_at: string | null
  reported_by: string | null
  completed_at: string | null
}
export type NewMaintenanceRequest = {
  room_id?: number
  area_name?: string
  category: MaintenanceCategory
  priority: MaintenancePriority
  description: string
  blocks_room: boolean
}

/** Lost and found items as the API returns them (see LostAndFoundController). */
export type LostFoundStatus = 'Stored' | 'Claimed' | 'Disposed'
export type LostFoundCategory = 'Electronics' | 'Clothing' | 'Documents' | 'Jewellery' | 'Other'
export type ApiLostAndFoundItem = {
  id: number
  item_number: string
  room_id: number | null
  room_number: string | null
  location: string
  storage_location: string
  category: LostFoundCategory
  quantity: number
  description: string
  found_on: string
  found_by_name: string
  status: LostFoundStatus
  claimed_by: string | null
  claim_note: string | null
  closed_at: string | null
}
export type NewLostAndFoundItem = {
  room_id?: number
  location: string
  storage_location: string
  category: LostFoundCategory
  quantity: number
  description: string
  found_on: string
  found_by_name: string
  found_by_id?: number
}

export const housekeepingDeskApi = {
  maintenance: {
    list: () => http.get<Data<ApiMaintenanceRequest[]>>('maintenance-requests').then((r) => r.data.data),
    create: (body: NewMaintenanceRequest) => http.post<Data<ApiMaintenanceRequest>>('maintenance-requests', body).then((r) => r.data.data),
    setStatus: (id: number, status: MaintenanceStatus) => http.patch<Data<ApiMaintenanceRequest>>(`maintenance-requests/${id}`, { status }).then((r) => r.data.data),
  },
  lostAndFound: {
    list: (params: { status?: LostFoundStatus; search?: string } = {}) => http.get<Data<ApiLostAndFoundItem[]>>('lost-and-found', { params }).then((r) => r.data.data),
    create: (body: NewLostAndFoundItem) => http.post<Data<ApiLostAndFoundItem>>('lost-and-found', body).then((r) => r.data.data),
    claim: (id: number, claimed_by: string, claim_note?: string) => http.post<Data<ApiLostAndFoundItem>>(`lost-and-found/${id}/claim`, { claimed_by, claim_note }).then((r) => r.data.data),
    dispose: (id: number, claim_note: string) => http.post<Data<ApiLostAndFoundItem>>(`lost-and-found/${id}/dispose`, { claim_note }).then((r) => r.data.data),
  },
}
