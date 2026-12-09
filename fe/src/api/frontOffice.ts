import { http } from '@/api/http'
import type {
  ApiAdminOverview, ApiAvailability, ApiDuplicateGroup, ApiGuestRecord,
  ApiAuditRun, ApiBatchNoShowResult, ApiChecklist, ApiCompany, ApiFlash, ApiFolio, ApiGuest, ApiGuestProfile, ApiInvoice, ApiLedgerRow, ApiNightAuditSummary, ApiPettyExpense, ApiProperty,
  ApiPublicRoomType, ApiReservation, ApiRoom, ApiRoomType, ApiTill, ApiTillReport, ApiUser,
} from '@/api/types'

type Data<T> = { data: T }

/** An extra or charge the admin portal manages: how its amount scales with the stay. */
export type ApiServiceCharge = { id: number; name: string; code: string; basis: 'One time' | 'Per room / night' | 'Per person / night' | 'Included'; amount: string | null }

/** Every endpoint the front office screens call, in one place. */
export const api = {
  // Session
  login: (email: string, password: string) => http.post<{ token: string; user: ApiUser }>('auth/login', { email, password, device_name: 'front-office-web' }).then((r) => r.data),
  me: () => http.get<{ user: ApiUser }>('auth/me').then((r) => r.data.user),
  logout: () => http.post('auth/logout'),

  // Property, rooms, availability
  property: () => http.get<Data<ApiProperty>>('property').then((r) => r.data.data),
  updateProperty: (body: Omit<ApiProperty, 'business_date'>) => http.patch<Data<ApiProperty>>('property', body).then((r) => r.data.data),
  roomTypes: () => http.get<Data<ApiRoomType[]>>('room-types').then((r) => r.data.data),
  serviceCharges: () => http.get<Data<ApiServiceCharge[]>>('service-charges').then((r) => r.data.data),
  availability: (checkIn: string, checkOut: string) => http.get<Data<ApiAvailability[]>>('availability', { params: { check_in: checkIn, check_out: checkOut } }).then((r) => r.data.data),
  rooms: () => http.get<Data<ApiRoom[]>>('rooms').then((r) => r.data.data),
  updateRoom: (roomId: number, data: Partial<{ housekeeping_status: string; housekeeping_occupancy: string; is_out_of_service: boolean; notes: string; service_request: 'DND' | 'MUR' | null }>) =>
    http.patch<Data<ApiRoom>>(`rooms/${roomId}`, data).then((r) => r.data.data),
  createRoomBlock: (roomId: number, data: { kind: 'House use' | 'Out of order' | 'Out of service'; starts_on: string; ends_on: string; reason: string }) =>
    http.post<{ data: { id: number; room_id: number; kind: string; starts_on: string; ends_on: string; reason: string }; affected_reservations: string[] }>(`rooms/${roomId}/blocks`, data).then((r) => r.data),
  releaseRoomBlock: (blockId: number) => http.post(`room-blocks/${blockId}/release`),

  // Guests and companies
  guests: (search = '') => http.get<Data<ApiGuest[]>>('guests', { params: { search } }).then((r) => r.data.data),
  lookupGuests: (params: { name?: string; contact?: string; guest_id?: number }) => http.get<Data<ApiGuestProfile[]>>('guests/lookup', { params }).then((r) => r.data.data),
  createGuest: (data: Partial<ApiGuest>) => http.post<Data<ApiGuest>>('guests', data).then((r) => r.data.data),
  companies: () => http.get<Data<ApiCompany[]>>('companies').then((r) => r.data.data),
  // Client directory: guest and company profiles
  guestDirectory: () => http.get<Data<ApiGuestRecord[]>>('guests', { params: { per_page: 500 } }).then((r) => r.data.data),
  updateGuest: (id: number, data: Record<string, unknown>) => http.patch<Data<ApiGuestRecord>>(`guests/${id}`, data).then((r) => r.data.data),
  addGuestPreference: (id: number, data: { category: string; preference: string; scope?: string }) => http.post(`guests/${id}/preferences`, data),
  removeGuestPreference: (preferenceId: number) => http.delete(`guest-preferences/${preferenceId}`),
  restrictGuest: (id: number, restriction: string, reason: string) => http.post<Data<ApiGuestRecord>>(`guests/${id}/restriction`, { restriction, reason }).then((r) => r.data.data),
  liftGuestRestriction: (id: number) => http.delete<Data<ApiGuestRecord>>(`guests/${id}/restriction`).then((r) => r.data.data),
  guestDuplicates: () => http.get<Data<ApiDuplicateGroup[]>>('guests/duplicates').then((r) => r.data.data),
  mergeGuests: (keepId: number, duplicateId: number) => http.post<Data<ApiGuestRecord>>(`guests/${keepId}/merge`, { duplicate_id: duplicateId }).then((r) => r.data.data),
  companyDirectory: () => http.get<Data<ApiCompany[]>>('companies', { params: { include_inactive: 1 } }).then((r) => r.data.data),
  updateCompany: (id: number, data: Partial<ApiCompany>) => http.patch<Data<ApiCompany>>(`companies/${id}`, data).then((r) => r.data.data),
  createCompany: (data: Partial<ApiCompany>) => http.post<Data<ApiCompany>>('companies', data).then((r) => r.data.data),

  // Reservations
  reservations: () => http.get<Data<ApiReservation[]>>('reservations', { params: { include_folios: 1, per_page: 500 } }).then((r) => r.data.data),
  reservation: (id: number) => http.get<Data<ApiReservation>>(`reservations/${id}`).then((r) => r.data.data),
  createReservation: (data: Record<string, unknown>) => http.post<Data<ApiReservation>>('reservations', data).then((r) => r.data.data),
  updateReservation: (id: number, data: Record<string, unknown>) => http.patch<Data<ApiReservation>>(`reservations/${id}`, data).then((r) => r.data.data),
  decideReservationForChart: (id: number, decision: 'Accept' | 'Waitlist' | 'Refuse') => http.post<Data<ApiReservation>>(`reservations/${id}/chart-decision`, { decision }).then((r) => r.data.data),
  cancelReservation: (id: number, reason?: string) => http.post<Data<ApiReservation> & { policy_fee: string }>(`reservations/${id}/cancel`, { reason }).then((r) => r.data),
  markNoShow: (id: number) => http.post<Data<ApiReservation> & { policy_fee: string }>(`reservations/${id}/no-show`).then((r) => r.data),
  /** Brings back a cancelled or no-show booking, or confirms a waitlisted one, when a room is free. */
  reinstateReservation: (id: number) => http.post<Data<ApiReservation>>(`reservations/${id}/reinstate`).then((r) => r.data.data),
  assignRoom: (id: number, roomId: number, upgradeReason?: string) => http.post(`reservations/${id}/assign-room`, { room_id: roomId, upgrade_reason: upgradeReason || null }),
  autoAssignRoom: (id: number) => http.post(`reservations/${id}/auto-assign-room`),
  unassignRoom: (id: number) => http.delete(`reservations/${id}/assign-room`),
  setNightlyRates: (id: number, nights: { date: string; amount: number }[]) => http.put(`reservations/${id}/nightly-rates`, { nights }),
  setRouting: (id: number, routing: Record<string, 'A' | 'B'>) => http.put(`reservations/${id}/routing`, { routing }),

  // Front desk
  checkIn: (id: number, data: Record<string, unknown>) => http.post(`reservations/${id}/check-in`, data),
  checkOut: (id: number, notes?: string) => http.post(`reservations/${id}/check-out`, { notes }),
  extendStay: (id: number, nights = 1) => http.post(`reservations/${id}/extend`, { nights }),
  /** Moves an in-house departure: later extends the stay, earlier shortens it. */
  changeDeparture: (id: number, checkOut: string) => http.post(`reservations/${id}/departure`, { check_out: checkOut }),
  /** Arranges a late check-out (null time withdraws it); any fee is posted to the folio. */
  arrangeLateCheckout: (id: number, time: string | null, fee?: number) => http.post(`reservations/${id}/late-checkout`, { time, fee: fee || null }),
  takeGuestMessage: (id: number, data: { from_name: string; from_contact?: string | null; message: string }) => http.post(`reservations/${id}/guest-messages`, data),
  deliverGuestMessage: (messageId: number) => http.post(`guest-messages/${messageId}/deliver`),
  transferRoom: (id: number, roomId: number, reason: string) => http.post(`reservations/${id}/room-transfer`, { room_id: roomId, reason }),
  applyDiscount: (id: number, amount: number, reason: string) => http.post(`reservations/${id}/discount`, { amount, reason }),
  removeDiscount: (id: number) => http.delete(`reservations/${id}/discount`),
  scheduleWakeUpCall: (id: number, date: string, time: string, note?: string) => http.post(`reservations/${id}/wake-up-calls`, { date, time, note }),
  updateWakeUpCall: (callId: number, status: 'Scheduled' | 'Completed' | 'Cancelled') => http.patch(`wake-up-calls/${callId}`, { status }),

  // Folios
  folios: (reservationId: number) => http.get<Data<ApiFolio[]>>(`reservations/${reservationId}/folios`).then((r) => r.data.data),
  postCharge: (reservationId: number, data: { description: string; amount: number; category?: string; window?: 'A' | 'B'; reference?: string; outlet?: string }) =>
    http.post(`reservations/${reservationId}/charges`, data),
  /** Payment for a stay by window; before check-in it is a deposit. */
  payReservation: (reservationId: number, data: { window?: 'A' | 'B'; method: string; amount: number; reference?: string }) => http.post(`reservations/${reservationId}/payments`, data),
  pay: (folioId: number, method: string, amount: number, reference?: string) => http.post(`folios/${folioId}/payments`, { method, amount, reference }),
  voidEntry: (entryId: number, reason: string) => http.post(`folio-entries/${entryId}/void`, { reason }),
  /** Pays money back out of a window; the reason is kept on the payment line. */
  refundFolio: (folioId: number, method: string, amount: number, reason: string) => http.post(`folios/${folioId}/refunds`, { method, amount, reference: reason }),
  moveEntry: (entryId: number, folioId: number, reason: string, amount?: number) => http.post(`folio-entries/${entryId}/move`, { folio_id: folioId, reason, amount }),

  // Cashiering
  tills: () => http.get<Data<ApiTill[]>>('tills').then((r) => r.data.data),
  tillReport: (tillId: number) => http.get<ApiTillReport>(`tills/${tillId}`).then((r) => r.data),
  ensureTillOpen: () => http.post<Data<ApiTill>>('tills/ensure-open').then((r) => r.data.data),
  openTill: (data: { name: string; shift: string; opening_amount: number; opening_notes?: string }) => http.post<Data<ApiTill>>('tills', data).then((r) => r.data.data),
  closeTill: (tillId: number, counted: number, varianceNote?: string) => http.post<Data<ApiTill>>(`tills/${tillId}/close`, { counted_amount: counted, variance_note: varianceNote }).then((r) => r.data.data),
  pettyExpenses: () => http.get<Data<ApiPettyExpense[]>>('petty-expenses').then((r) => r.data.data),
  recordPettyExpense: (data: Record<string, unknown>) => http.post('petty-expenses', data),
  voidPettyExpense: (id: number, reason: string) => http.post(`petty-expenses/${id}/void`, { reason }),

  // City ledger
  cityLedger: () => http.get<Data<ApiLedgerRow[]>>('city-ledger').then((r) => r.data.data),
  companyLedger: (companyId: number) => http.get<{ company: { id: number; name: string }; invoices: ApiInvoice[]; outstanding: string }>(`city-ledger/${companyId}`).then((r) => r.data),
  payCompany: (companyId: number, method: string, amount: number, reference?: string) => http.post(`city-ledger/${companyId}/payments`, { method, amount, reference }),
  markStatementSent: (invoiceId: number) => http.post(`invoices/${invoiceId}/statement-sent`),

  // Night audit and reports
  auditChecklist: () => http.get<ApiChecklist>('night-audit/checklist').then((r) => r.data),
  auditSummary: () => http.get<Data<ApiNightAuditSummary>>('night-audit/summary').then((r) => r.data.data),
  processNoShows: (reservationIds?: number[]) => http.post<Data<ApiBatchNoShowResult[]>>('night-audit/no-shows', reservationIds?.length ? { reservation_ids: reservationIds } : {}).then((r) => r.data.data),
  runAudit: () => http.post<Data<ApiAuditRun>>('night-audit/run').then((r) => r.data.data),
  auditRuns: () => http.get<Data<ApiAuditRun[]>>('night-audit/runs').then((r) => r.data.data),
  flashReport: (date?: string) => http.get<Data<ApiFlash>>('reports/flash', { params: { date } }).then((r) => r.data.data),

  // Public booking website (no login)
  publicAvailability: (checkIn: string, checkOut: string) => http.get<Data<ApiPublicRoomType[]>>('public/availability', { params: { check_in: checkIn, check_out: checkOut } }).then((r) => r.data.data),
  publicBook: (data: Record<string, unknown>) => http.post<Data<{ confirmation_number: string; room_type: string; check_in: string; check_out: string; nightly_rate: string; meal_plan?: string; meal_plan_label?: string; included_meals?: string[]; guest: string; email: string }>>('public/reservations', data).then((r) => r.data.data),

  // Admin portal: set-up lists (rooms, room types, rates, amenities, charge codes, policies, roles) and the overview.
  adminOverview: () => http.get<Data<ApiAdminOverview>>('admin/overview').then((r) => r.data.data),
  adminCatalog: (key: string) => http.get<Data<Record<string, unknown>[]>>(`admin/catalogs/${key}`).then((r) => r.data.data),
  createAdminRecord: (key: string, data: Record<string, unknown>) => http.post(`admin/catalogs/${key}`, data),
  updateAdminRecord: (key: string, id: number, data: Record<string, unknown>) => http.patch(`admin/catalogs/${key}/${id}`, data),
  deleteAdminRecord: (key: string, id: number) => http.delete(`admin/catalogs/${key}/${id}`),
}
