import type { ApiGuestProfile } from '@/api/types'

/** A rate the desk may offer for a returning guest, taken from their latest checked-out stay in the same room type. */
export type PreviousRateSuggestion = { rate: number; checkIn: string; checkOut: string; confirmationNumber: string }

/**
 * Only profiles matched by phone or email count (a name alone can be a different guest), and only checked-out
 * stays with a rate. The most recent check-out wins. Staff still decide whether to apply it.
 */
export function previousRateSuggestion(profiles: ApiGuestProfile[], roomType: string): PreviousRateSuggestion | null {
  const latest = profiles
    .filter((profile) => profile.contact_match)
    .flatMap((profile) => profile.stays)
    .filter((stay) => stay.status === 'Checked out' && stay.room_type === roomType && stay.nightly_rate !== null)
    .sort((a, b) => b.check_out.localeCompare(a.check_out))[0]
  if (!latest || latest.nightly_rate === null) return null
  return { rate: Number(latest.nightly_rate), checkIn: latest.check_in, checkOut: latest.check_out, confirmationNumber: latest.confirmation_number }
}
