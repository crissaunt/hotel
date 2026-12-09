import { describe, expect, test } from 'vitest'
import type { ApiGuestProfile } from '@/api/types'
import { previousRateSuggestion } from '../previousRate'

type Stay = ApiGuestProfile['stays'][number]

function stay(overrides: Partial<Stay> = {}): Stay {
  return { id: 1, confirmation_number: 'RES-1', status: 'Checked out', check_in: '2026-03-01', check_out: '2026-03-02', nights: 1, room_type: 'Deluxe', nightly_rate: '2400.00', balance: '0.00', ...overrides }
}
function profile(stays: Stay[], contactMatch = true): ApiGuestProfile {
  return { id: 7, first_name: 'Ana', last_name: 'Cruz', full_name: 'Ana Cruz', email: null, phone: '0917 000 1111', nationality: null, date_of_birth: null, notes: null, contact_match: contactMatch, preferences: [], visits: 2, unpaid_balance: '0.00', stays }
}

describe('previousRateSuggestion', () => {
  test('picks the most recent checked-out stay of the same room type', () => {
    const result = previousRateSuggestion([profile([
      stay({ check_out: '2026-03-02', nightly_rate: '2400.00' }),
      stay({ id: 2, confirmation_number: 'RES-2', check_in: '2026-08-08', check_out: '2026-08-10', nightly_rate: '2600.00' }),
    ])], 'Deluxe')
    expect(result?.rate).toBe(2600)
    expect(result?.confirmationNumber).toBe('RES-2')
  })
  test('ignores cancelled, no-show and other room types', () => {
    expect(previousRateSuggestion([profile([
      stay({ status: 'Cancelled' }), stay({ id: 2, status: 'No show' }), stay({ id: 3, room_type: 'Suite' }),
    ])], 'Deluxe')).toBeNull()
  })
  test('ignores a name-only match', () => {
    expect(previousRateSuggestion([profile([stay()], false)], 'Deluxe')).toBeNull()
  })
  test('ignores stays with no nightly rate', () => {
    expect(previousRateSuggestion([profile([stay({ nightly_rate: null })])], 'Deluxe')).toBeNull()
  })
})
