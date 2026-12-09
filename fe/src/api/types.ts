/** Shapes returned by the Laravel API (see be/app/Http/Resources). Money arrives as 2-decimal strings. */

export type ApiGuest = { id: number; title?: string | null; first_name: string; middle_name?: string | null; last_name: string; full_name: string; email: string | null; phone: string | null; nationality: string | null; address?: string | null }
/** A guest profile for the returning-guest check at the desk (GET guests/lookup). */
export type ApiGuestProfile = ApiGuest & {
  date_of_birth: string | null
  notes: string | null
  /** True when the phone or email given at the desk matches this profile. */
  contact_match: boolean
  preferences: { category: string; preference: string; scope: string }[]
  /** Completed (checked-out) stays. */
  visits: number
  /** Still owed on completed stays. */
  unpaid_balance: string
  vip_level?: string | null
  /** A restricted record: do not rent, credit hold or supervisor approval. */
  restriction?: { kind: string; reason: string | null } | null
  stays: { id: number; confirmation_number: string; status: string; check_in: string; check_out: string; nights: number; room_type: string | null; nightly_rate: string | null; balance: string }[]
}
export type ApiCompany = { id: number; name: string; registration_number: string | null; email: string | null; phone: string | null; billing_address: string | null; billing_contact: string | null; is_active: boolean
  account_type?: AccountType; iata_number?: string | null; commission_rate?: string | null; notes?: string | null; bookings?: number; last_stay?: string | null }
export const ACCOUNT_TYPES = ['Company', 'Travel agency'] as const
export type AccountType = (typeof ACCOUNT_TYPES)[number]

export const VIP_LEVELS = ['VIP', 'VVIP'] as const
export const ID_TYPES = ['Passport', 'National ID', 'Driver’s license', 'UMID', 'PRC ID', 'Company ID', 'Other'] as const
/** Do not rent blocks new bookings; the others warn the desk. */
export const RESTRICTIONS = ['Do not rent', 'Credit hold', 'Supervisor approval'] as const
export const PREFERENCE_CATEGORIES = ['Room', 'Bed and pillows', 'Food and drink', 'Allergy', 'Accessibility', 'Amenities', 'Communication', 'Other'] as const
export type ApiGuestPreference = { id: number; category: string; preference: string; scope: string; status: string }
export type ApiGuestRestriction = { kind: (typeof RESTRICTIONS)[number]; reason: string | null; by?: string | null; at: string | null }
/** A guest as the client directory shows and edits it (GET guests). */
export type ApiGuestRecord = ApiGuest & {
  landline: string | null; is_foreign: boolean; country_of_origin: string | null; passport_number: string | null; passport_issued_at: string | null; next_destination: string | null
  date_of_birth: string | null; notes: string | null; vip_level: (typeof VIP_LEVELS)[number] | null; vip_note: string | null
  id_type: string | null; id_number: string | null; id_expires_on: string | null; restriction: ApiGuestRestriction | null
  preferences?: ApiGuestPreference[]; visits?: number; bookings?: number; last_stay?: string | null; created_at: string | null
}
/** Profiles that look like the same person (GET guests/duplicates). */
export type ApiDuplicateGroup = { key: string; reasons: string[]; guests: { id: number; full_name: string; email: string | null; phone: string | null; nationality: string | null; date_of_birth: string | null; visits: number; last_stay: string | null; restriction: string | null; created_at: string | null }[] }

export type ApiFolioSummary = { window: 'A' | 'B'; payer: string | null; subtotal: string; tax: string; total: string; paid: string; balance: string; credit: string }
export type ApiFolioEntry = {
  id: number; folio_id: number; type: 'room' | 'charge' | 'fee' | 'discount'; status: 'Posted' | 'Voided' | 'Moved'
  description: string; category: string | null; reference: string | null; amount: string; original_amount: string | null
  entry_date: string; posted_at: string; void_reason: string | null; moved_to_entry_id: number | null; moved_from_entry_id: number | null
}
export type ApiPayment = {
  id: number; receipt_number: string | null; folio_id: number | null; invoice_id: number | null; till_session_id: number | null
  method: string; amount: string; reference: string | null; corporate_batch_reference: string | null; received_by?: string | null; received_at: string; status: string
}
export type ApiFolio = { id: number; reservation_id: number; window: 'A' | 'B'; payer: string | null; status: string; summary: ApiFolioSummary; entries?: ApiFolioEntry[]; payments?: ApiPayment[] }

export type ApiReservation = {
  id: number
  confirmation_number: string
  status: 'Pending' | 'Waitlisted' | 'Refused' | 'Confirmed' | 'In house' | 'Checked out' | 'Cancelled' | 'No show'
  guest?: ApiGuest
  company?: ApiCompany | null
  billing_type: 'Guest' | 'Company' | 'Third party'
  billing_name: string | null
  check_in: string
  check_out: string
  nights: number
  arrival_time: string | null
  adults: number | null
  children: number | null
  nightly_rate: string
  payment_terms?: string | null
  payment_status?: 'Unpaid' | 'Partially paid' | 'Paid'
  estimated_total?: string | null
  deposit_required?: string | null
  rate_plan_name?: string | null
  meal_plan?: MealPlanCode
  meal_plan_label?: string
  included_meals?: string[]
  is_tax_exempt: boolean
  tax_exemption_reference: string | null
  payment_guarantee: 'Deposit received' | 'Card pre-authorized' | 'Company account' | 'Not required' | null
  guarantee_reference: string | null
  balance_on_account_approved: boolean
  has_company_window: boolean
  routing: Record<string, 'A' | 'B'>
  room?: { room_type_id: number; room_type: string | null; room_id: number | null; number: string | null; assignment_method: { value: string; label: string }; nightly_rates: { date: string; amount: string }[] | null }
  is_vip: boolean
  preferred_floor: number | null
  preferred_building: string | null
  assignment: { kind: string; recommended: { value: string; label: string } }
  purpose: string | null
  booking_source: string | null
  booking_date: string | null
  internal_notes: string | null
  special_requests: string | null
  pre_arrival?: { room_blocked: boolean; registration_prepared: boolean }
  check_in_record?: { checked_in_at: string; identity_type: string | null; identity_reference: string | null; identity_verified: boolean; key_issued: boolean } | null
  checked_out_at?: string | null
  room_transfers?: { from_room: string | null; to_room: string | null; date: string | null; reason: string | null }[]
  wake_up_calls?: { id: number; date: string; time: string; note: string | null; status: 'Scheduled' | 'Completed' | 'Cancelled' }[]
  /** An agreed departure time later than the hotel's standard check-out, HH:MM. */
  late_checkout_time?: string | null
  guest_messages?: ApiGuestMessage[]
  cancelled_at: string | null
  cancellation_reason: string | null
  folios?: ApiFolio[]
  /** The individual reservation card (Fig. 2.1). */
  guest_type?: GuestType | null
  booker?: { name: string | null; phone: string | null }
  flight?: { number: string | null; origin: string | null }
  upgrade?: { from: string; charged: boolean } | null
  group_reference?: string | null
  transport?: { mode: TransportMode | null; details: string | null; flight_number: string | null; flight_origin: string | null }
  guaranteed_by?: 'Company' | 'Individual' | null
  guarantee_account_number?: string | null
  discount?: { type: 'Fixed' | 'Percentage' | null; value: string | null; amount: string | null; reason: string | null } | null
  entered_by?: string | null
  approved_by?: string | null
  approved_at?: string | null
  changes?: ApiReservationChange[]
}
export const GUEST_TYPES = ['FIT', 'Corporate account', 'Airline crew', 'Sariling Atin', 'Travel agency account', 'Balikbayan'] as const
export type GuestType = (typeof GUEST_TYPES)[number]
/** How the guest gets to the hotel; Flight takes a flight number and origin, the others take details. */
export const TRANSPORT_MODES = ['Flight', 'Bus', 'Ferry', 'Own car', 'Hotel pickup', 'Other'] as const
export type TransportMode = (typeof TRANSPORT_MODES)[number]
/** Rooms of one type still unsold for every night of a stay, and which rooms are free. */
export type ApiAvailability = { room_type_id: number; room_type: string; unsold: number; free_rooms: string[] }

/** A message taken at the desk for an in-house guest. */
export type ApiGuestMessage = { id: number; from_name: string; from_contact: string | null; message: string; taken_by: string | null; taken_at: string; delivered_at: string | null }

export type ApiReservationChange = { type: 'Change of arrival date' | 'Extension' | 'Change of rate' | 'Change of room' | 'Cancellation' | 'Others'; detail: string; noted_by: string | null; noted_at: string }

export type ApiRoom = {
  id: number; number: string; floor: number; building: string | null; view?: string | null; notes?: string | null; blocks?: { id: number; kind: string; starts_on: string; ends_on: string; reason: string }[]; room_type?: { id: number; name: string; code: string }
  housekeeping_status: 'Clean' | 'Dirty' | 'Cleaning' | 'Inspection' | 'Pick up'; housekeeping_occupancy: 'Vacant' | 'Occupied'; is_out_of_service: boolean
  status_code?: { code: 'VI' | 'VC' | 'VD' | 'PU' | 'OI' | 'OC' | 'OD' | 'OOS' | 'OOO'; label: string }
  service_request?: { code: 'DND' | 'MUR'; label: string } | null
}
export type MealPlanCode = 'RO' | 'BB' | 'HB' | 'FB' | 'AI'
/** A rate plan on sale for a room type: its board basis (meal plan), the meals included, and the nightly price. */
export type ApiRatePlanOption = { code: string; name: string; meal_plan: MealPlanCode; meal_plan_label: string; included_meals: string[]; description: string | null; payment_terms?: string; rate: string; total_with_tax?: string }
export type ApiRoomType = { id: number; name: string; code: string; max_occupancy: number | null; bed_setup: string | null; description: string | null; rooms_count: number; rate: string | null; rate_plans?: ApiRatePlanOption[] }

export type ApiProperty = { name: string; currency: string; vat_rate: string; business_date: string; cancellation_deadline_hours: number; city_ledger_payment_days: number; check_in_time: string; check_out_time: string }

export type ApiTill = {
  id: number; name: string; shift: 'Morning' | 'Afternoon' | 'Night' | null; business_date: string; status: 'Open' | 'Closed'
  opened_by?: string | null; opened_at: string; opening_amount: string; closing_amount: string | null
  expected_amount?: string | null; variance?: string | null; variance_note: string | null; closed_by?: string | null; closed_at: string | null
}
export type ApiTillReport = { data: ApiTill; payments: ApiPayment[]; petty_expenses: ApiPettyExpense[]; taken: string; expected_cash: string | null }
export type ApiPettyExpense = {
  id: number; reference: string | null; till_session_id: number | null; category: string; description: string; payee: string
  method: string; amount: string; expense_date: string; status: 'Recorded' | 'Voided'; void_reason: string | null; cashier?: string | null; recorded_at: string
}

export type ApiChecklistStep = { key: 'room_status' | 'arrivals' | 'departures' | 'tills' | 'folios'; title: string; blocking: boolean; done: boolean; items: Record<string, unknown>[] }
export type ApiChecklist = { business_date: string; today?: string; ahead_of_today?: boolean; can_close: boolean; steps: ApiChecklistStep[] }
export type ApiAuditRun = {
  id: number; business_date: string; next_business_date: string; room_charges: string; other_charges: string; policy_fees: string; tax_amount: string; payments: string; currency?: string
  checklist: { step: string; result: string }[] | null; no_shows?: { reservation_id: number; confirmation_number: string; guest_name: string }[]; completed_by?: string | null; completed_at: string
}
export type ApiBatchNoShowResult = { reservation_id: number; confirmation_number: string; guest: string; policy_fee: string }
export type ApiNightAuditSummary = {
  business_date: string
  currency: string
  vat_rate: number
  previous_close_at: string | null
  revenue: {
    posted_room_charges: string
    pending_room_charges: string
    pending_room_count: number
    total_room_charges: string
    other_charges: string
    charges_by_category: Record<string, string>
    discounts: string
    policy_fees: string
    existing_tax: string
    pending_room_tax: string
    projected_tax: string
    projected_total_charges: string
    payments_received: string
    net_for_day: string
  }
  pending_room_nights: {
    reservation_id: number
    confirmation_number: string
    guest: string
    room: string
    check_out: string
    amount: string
    estimated_tax: string
    tax_exempt: boolean
  }[]
  no_shows: {
    reservation_id: number
    confirmation_number: string
    guest: string
    guaranteed: boolean
    fee_posted: string
  }[]
  cashier: {
    tills: {
      id: number
      business_date: string
      name: string
      shift: string | null
      status: 'Open' | 'Closed'
      opened_by: string | null
      opened_at: string
      closed_by: string | null
      closed_at: string | null
      opening_amount: string
      closing_amount: string | null
      expected_amount: string | null
      variance: string | null
      variance_note: string | null
      payment_count: number
      takings: string
      petty_outflow: string
    }[]
    payments_by_method: { method: string; count: number; total: string }[]
    transactions: {
      id: number
      receipt_number: string | null
      method: string
      amount: string
      received_at: string
      cashier: string | null
      till_session_id: number | null
      till_name: string | null
      confirmation_number: string | null
      guest: string | null
      window: string | null
    }[]
    payments_total: string
    petty_expenses: {
      id: number
      reference: string | null
      category: string
      description: string
      payee: string
      method: string
      amount: string
      cashier: string | null
      till_name: string | null
      recorded_at: string
    }[]
    petty_expenses_total: string
  }
  folios: {
    guest_ledger: string
    in_house_company_ledger: string
    city_ledger: string
    items: {
      reservation_id: number
      confirmation_number: string
      guest: string
      room: string
      check_out: string
      billing_type: string
      guarantee: string | null
      guaranteed: boolean
      window_a_balance: string
      window_b_balance: string
      total_balance: string
      credit: string
    }[]
  }
}

export type ApiLedgerRow = { company_id: number; company: string; open_invoices: number; overdue_invoices: number; aging: Record<'0-30' | '31-60' | '61-90' | '90+', string>; outstanding: string }
export type ApiInvoice = {
  id: number; invoice_number: string; reservation_id: number | null; bill_to_name: string; status: 'Open' | 'Paid' | 'Void'; issue_date: string | null; due_date: string | null
  is_overdue: boolean; aging_bucket: string | null; total_amount: string; amount_paid: string; balance: string; statement_sent_at: string | null
}
export type ApiFlashPeriod = {
  from: string; to: string; rooms_available: number; rooms_occupied: number; occupancy_percent: number; room_revenue: string; adr: string; revpar: string
  revenue_by_category: Record<string, string>; policy_fees: string; no_shows: number; cancellations: number; departures: number
}
export type ApiFlash = { date: string; day: ApiFlashPeriod; month_to_date: ApiFlashPeriod; guest_ledger: string; city_ledger: string }
/** A permission name from the server's role map (App\\Security\\Permissions), e.g. 'take-payments'. */
export type Permission =
  | 'view-rooms' | 'view-reservations' | 'view-guests' | 'view-folios' | 'view-reports'
  | 'manage-reservations' | 'manage-guests' | 'restrict-guests' | 'operate-front-desk' | 'update-room-status' | 'post-charges' | 'take-payments' | 'take-deposits'
  | 'adjust-folios' | 'manage-city-ledger' | 'run-night-audit'
  | 'use-housekeeping' | 'use-restaurant' | 'use-events' | 'manage-settings' | 'use-traces'
  | 'report-maintenance' | 'manage-maintenance' | 'manage-lost-and-found'
export type ApiUser = { id: number; name: string; email: string; roles: string[]; permissions: Permission[] }
export type ApiPublicRoomType = { room_type_id: number; room_type: string; description: string | null; bed_setup: string | null; max_occupancy: number | null; available: number; nightly_rate: string; nights: number; total_with_tax: string; rate_plans?: ApiRatePlanOption[] }

/** Admin portal front page: set-up counts and how the hotel stands today. */
export type ApiAdminOverview = {
  business_date: string
  rooms: { total: number; ready: number; occupied: number; needs_cleaning: number; out_of_order: number }
  room_types: number
  amenities: number
  rate_types: number
  room_rates: number
  reservations: { total: number; active: number; in_house: number; arrivals_today: number }
  guests: number
  preferences: number
  service_charges: number
  policies: number
  user_roles: number
  staff: number
}
