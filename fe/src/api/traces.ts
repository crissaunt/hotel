import { http } from '@/api/http'

/** Departments that receive messages (traces). Codes match the API's App\Enums\Department. */
export type DepartmentCode = 'front_office' | 'housekeeping' | 'restaurant' | 'cashier' | 'management'
export const DEPARTMENT_LABELS: Record<DepartmentCode, string> = {
  front_office: 'Front office',
  housekeeping: 'Housekeeping',
  restaurant: 'Restaurant & bar',
  cashier: 'Cashier / accounts',
  management: 'Management',
}
export type TraceStatus = 'Open' | 'Done'
export type ApiTrace = {
  id: number
  reservation_id: number | null
  confirmation_number: string | null
  guest: string | null
  room: string | null
  department: DepartmentCode
  message: string
  due_date: string | null
  status: TraceStatus
  created_by: string | null
  created_at: string | null
  resolved_by: string | null
  resolved_at: string | null
}
export type NewTrace = { department: DepartmentCode; message: string; due_date?: string | null; reservation_id?: number | null }

type Data<T> = { data: T }

export const traceApi = {
  list: (params: { status?: TraceStatus; department?: DepartmentCode; reservation_id?: number } = {}) =>
    http.get<Data<ApiTrace[]>>('traces', { params }).then((r) => r.data.data),
  create: (data: NewTrace) => http.post<Data<ApiTrace>>('traces', data).then((r) => r.data.data),
  setStatus: (id: number, status: TraceStatus) => http.patch<Data<ApiTrace>>(`traces/${id}`, { status }).then((r) => r.data.data),
}
