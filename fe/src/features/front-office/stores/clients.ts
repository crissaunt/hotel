import { ref } from 'vue'

export type ClientKind = 'Guest' | 'Company'
export type ClientProfile = {
  id: string
  kind: ClientKind
  name: string
  email: string
  phone: string
  nationality: string
  companyRegistration?: string
  notes: string
  createdAt: string
}

export const clientProfiles = ref<ClientProfile[]>([])

/**
 * Directory key for a guest. A linked guest record (GU-<id>) is identified by its id, so two people with the
 * same name stay apart and one person booked under two spellings merges. Names are used only when no record is linked.
 */
export function guestClientKey(guestId: string | undefined, name: string) {
  return guestId ? `guest:${guestId}` : `guest:name:${name.trim().toLowerCase()}`
}
