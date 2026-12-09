import { reactive } from 'vue'
import { api } from '@/api/frontOffice'

export type AdminRecord = Record<string, string>
export type RecordKey = 'rooms' | 'roomTypes' | 'amenities' | 'rateTypes' | 'roomRates' | 'rateInclusions' | 'preferences' | 'serviceCharges' | 'policies' | 'userRoles' | 'staffAccounts'
/** A form field. `optionsFrom` fills a select with the names of another admin list (room types, rate types). */
export type AdminField = { key: string; label: string; type?: 'text' | 'number' | 'date' | 'select' | 'multiselect' | 'email' | 'password'; options?: string[]; optionsFrom?: RecordKey; required?: boolean; placeholder?: string }
/** `columnLabels` names table columns that are shown but not edited (worked out by the server). */
export type AdminModule = { title: string; description: string; singular: string; canAdd?: boolean; canDelete?: boolean; fields: AdminField[]; columns: string[]; columnLabels?: Record<string, string>; searchKeys: string[]; /** Column whose repeated values show once per run of rows (rows arrive sorted by it). */ groupBy?: string; /** A related list the page opens in a modal from a button; `columns` picks what it shows (default: the list's own). */ showsList?: { key: RecordKey; label: string; columns?: string[] } }

export const adminModules: Record<RecordKey, AdminModule> = {
  rooms: {
    title: 'Rooms', singular: 'room', description: 'Manage physical room inventory and its operational availability.',
    fields: [
      { key: 'number', label: 'Room number', required: true }, { key: 'type', label: 'Room type', type: 'select', optionsFrom: 'roomTypes', required: true },
      { key: 'floor', label: 'Floor', type: 'number', required: true }, { key: 'service', label: 'Service', type: 'select', options: ['In service', 'Out of service'] }, { key: 'view', label: 'View / location' },
    ], columns: ['number', 'type', 'floor', 'code', 'status', 'view'], columnLabels: { code: 'Code', status: 'Status today' }, searchKeys: ['number', 'type', 'status', 'code', 'view'],
  },
  roomTypes: {
    title: 'Room types', singular: 'room type', description: 'Define sellable room categories, capacity, and standard features.',
    fields: [{ key: 'name', label: 'Room type name', required: true }, { key: 'code', label: 'Short code', required: true }, { key: 'occupancy', label: 'Max occupancy', type: 'number', required: true }, { key: 'bed', label: 'Bed setup' }, { key: 'status', label: 'Status', type: 'select', options: ['Active', 'Inactive'] }],
    columns: ['name', 'code', 'occupancy', 'bed', 'rooms', 'status'], columnLabels: { rooms: 'Rooms' }, searchKeys: ['name', 'code', 'bed', 'status'],
  },
  amenities: {
    title: 'Amenities', singular: 'amenity', description: 'Maintain the amenities available in rooms and guest areas.',
    fields: [{ key: 'name', label: 'Amenity', required: true }, { key: 'category', label: 'Category', type: 'select', options: ['In-room', 'Bathroom', 'Technology', 'Property'] }, { key: 'location', label: 'Applies to' }, { key: 'status', label: 'Status', type: 'select', options: ['Available', 'Seasonal', 'Unavailable'] }],
    columns: ['name', 'category', 'location', 'status'], searchKeys: ['name', 'category', 'location'],
  },
  rateTypes: {
    title: 'Rate types', singular: 'rate type', description: 'Set the commercial rules used by room rate plans.',
    fields: [{ key: 'name', label: 'Rate type', required: true }, { key: 'code', label: 'Code', required: true }, { key: 'payment', label: 'Payment terms', type: 'select', options: ['Pay at Hotel', 'Pay at Check-in', 'Pay at Check-out', 'Full Prepayment', '50% Deposit', '25% Deposit', 'First Night Deposit', 'Company Billing', 'No Payment Required'] }, { key: 'cancellation', label: 'Cancellation window' }, { key: 'status', label: 'Status', type: 'select', options: ['Active', 'Inactive'] }],
    columns: ['name', 'code', 'payment', 'cancellation', 'rates', 'status'], columnLabels: { rates: 'Room rates' }, searchKeys: ['name', 'code', 'payment', 'cancellation'],
  },
  roomRates: {
    title: 'Room rates', singular: 'room rate', description: 'Set nightly prices by room type, rate plan, and effective date.',
    fields: [{ key: 'roomType', label: 'Room type', type: 'select', optionsFrom: 'roomTypes', required: true }, { key: 'rateType', label: 'Rate type', type: 'select', optionsFrom: 'rateTypes', required: true }, { key: 'amount', label: 'Nightly rate', type: 'number', required: true }, { key: 'from', label: 'Valid from', type: 'date', placeholder: 'Open' }, { key: 'to', label: 'Valid until', type: 'date', placeholder: 'Open' }, { key: 'inclusions', label: 'Inclusions', type: 'multiselect', optionsFrom: 'rateInclusions' }, { key: 'status', label: 'Status', type: 'select', options: ['Active', 'Inactive'] }],
    columns: ['roomType', 'rateType', 'amount', 'from', 'to', 'inclusions', 'status'], searchKeys: ['roomType', 'rateType', 'from', 'to', 'inclusions'], groupBy: 'roomType', showsList: { key: 'roomRates', label: 'Rate types by room type', columns: ['rateType', 'amount', 'inclusions', 'status'] },
  },
  rateInclusions: {
    title: 'Rate inclusions', singular: 'rate inclusion', description: 'Benefits a room rate includes, such as breakfast, Wi-Fi or an airport transfer. Assign them on the room rates page.',
    fields: [{ key: 'name', label: 'Inclusion', required: true }, { key: 'code', label: 'Code', required: true }, { key: 'status', label: 'Status', type: 'select', options: ['Active', 'Inactive'] }],
    columns: ['name', 'code', 'rates', 'status'], searchKeys: ['name', 'code', 'status'],
  },
  preferences: {
    title: 'Guest preferences', singular: 'preference', description: 'Record guest requests to help personalize future stays.',
    fields: [{ key: 'guest', label: 'Guest name', required: true, placeholder: 'First and last name, as in Clients' }, { key: 'category', label: 'Category', type: 'select', options: ['Room setup', 'Dietary', 'Accessibility', 'Communication'] }, { key: 'preference', label: 'Preference', required: true }, { key: 'scope', label: 'Applies to', type: 'select', options: ['All stays', 'Next stay only'] }, { key: 'status', label: 'Status', type: 'select', options: ['Active', 'Archived'] }],
    columns: ['guest', 'category', 'preference', 'scope', 'status'], searchKeys: ['guest', 'category', 'preference', 'scope'],
  },
  serviceCharges: {
    title: 'Service charges', singular: 'service charge', description: 'Manage charge codes that can be posted to a guest folio.',
    fields: [{ key: 'name', label: 'Charge name', required: true }, { key: 'code', label: 'Code', required: true }, { key: 'department', label: 'Department', type: 'select', options: ['Front office', 'Restaurant', 'Spa', 'Other'] }, { key: 'amount', label: 'Default amount', type: 'number' }, { key: 'basis', label: 'Charged', type: 'select', options: ['One time', 'Per room / night', 'Per person / night', 'Included'] }, { key: 'status', label: 'Status', type: 'select', options: ['Active', 'Inactive'] }],
    columns: ['name', 'code', 'department', 'amount', 'basis', 'status'], searchKeys: ['name', 'code', 'department', 'basis', 'status'],
  },
  policies: {
    title: 'Policies', singular: 'policy', description: 'Keep front office guidance for arrivals, stays, and departures in one place.',
    fields: [{ key: 'name', label: 'Policy name', required: true }, { key: 'category', label: 'Category', type: 'select', options: ['Check-in', 'Check-out', 'Payment', 'Guest conduct', 'Other'] }, { key: 'summary', label: 'Summary', required: true }, { key: 'owner', label: 'Responsible team' }, { key: 'status', label: 'Status', type: 'select', options: ['Published', 'Draft', 'Archived'] }],
    columns: ['name', 'category', 'summary', 'owner', 'status'], searchKeys: ['name', 'category', 'summary', 'owner', 'status'],
  },
  userRoles: {
    title: 'User roles', singular: 'user role', canAdd: false, canDelete: false,
    description: 'The five staff roles, one for each portal, and what each one can do. You can rename a role, edit its description or switch it off; give people a role on the Staff accounts page.',
    fields: [
      { key: 'name', label: 'Role name', required: true },
      { key: 'level', label: 'Access level', type: 'select', options: ['Full access', 'Admin portal', 'Manager', 'Supervisor', 'Staff'], required: true },
      { key: 'scope', label: 'Description', required: true, placeholder: 'What this role is for' },
      { key: 'status', label: 'Status', type: 'select', options: ['Active', 'Inactive'] },
    ],
    columns: ['name', 'code', 'access', 'assigned', 'status'], columnLabels: { code: 'Code', access: 'Can do', assigned: 'Staff' }, searchKeys: ['name', 'code', 'access', 'scope', 'status'],
  },
  staffAccounts: {
    title: 'Staff accounts', singular: 'staff account', description: 'Create sign-in accounts for admins and staff, and give each one a role. Leave the password blank when editing to keep the current one.',
    fields: [
      { key: 'name', label: 'Full name', required: true }, { key: 'email', label: 'Email', type: 'email', required: true },
      { key: 'role', label: 'Role', type: 'select', optionsFrom: 'userRoles', required: true, placeholder: 'Choose a role' },
      { key: 'status', label: 'Status', type: 'select', options: ['Active', 'Inactive'] },
      { key: 'password', label: 'Password', type: 'password', placeholder: 'At least 8 characters' },
      { key: 'password_confirmation', label: 'Confirm password', type: 'password', placeholder: 'Type the password again' },
    ],
    columns: ['name', 'email', 'role', 'status', 'created'], columnLabels: { created: 'Created' }, searchKeys: ['name', 'email', 'role', 'status'],
  },
}

/** The records behind each admin page, as stored in the database. Each record carries its database `id`. */
export const adminRecords = reactive<Record<RecordKey, AdminRecord[]>>({
  rooms: [], roomTypes: [], amenities: [], rateTypes: [], roomRates: [], rateInclusions: [], preferences: [], serviceCharges: [], policies: [], userRoles: [], staffAccounts: [],
})

// The server sends numbers and nulls; the portal's tables and forms work with text.
function asRecord(row: Record<string, unknown>): AdminRecord {
  return Object.fromEntries(Object.entries(row).map(([key, value]) => [key, value === null || value === undefined ? '' : String(value)]))
}

export async function loadAdminRecords(key: RecordKey) {
  adminRecords[key] = (await api.adminCatalog(key)).map(asRecord)
}

/** Adds (no `id`) or updates a record, then reloads the list so derived columns (status, counts) are fresh. */
export async function saveAdminRecord(key: RecordKey, record: AdminRecord) {
  const fields = Object.fromEntries(adminModules[key].fields.map((field) => [field.key, record[field.key] === '' ? null : record[field.key]]))
  if (record.id) await api.updateAdminRecord(key, Number(record.id), fields)
  else await api.createAdminRecord(key, fields)
  await loadAdminRecords(key)
}

export async function deleteAdminRecord(key: RecordKey, record: AdminRecord) {
  await api.deleteAdminRecord(key, Number(record.id))
  await loadAdminRecords(key)
}
