import { describe, expect, it } from 'vitest'
import { guestClientKey } from '@/features/front-office/stores/clients'

describe('guestClientKey', () => {
  it('keys a linked guest record by its id, not its name', () => {
    expect(guestClientKey('GU-7', 'Ama Serwaa')).toBe('guest:GU-7')
    expect(guestClientKey('GU-7', 'Ama Serwaa')).toBe(guestClientKey('GU-7', 'ama  serwaa'))
  })

  it('keeps two people with the same name apart when they have different records', () => {
    expect(guestClientKey('GU-1', 'John Smith')).not.toBe(guestClientKey('GU-2', 'John Smith'))
  })

  it('falls back to a normalised name when no record is linked', () => {
    expect(guestClientKey(undefined, ' Kofi Mensah ')).toBe('guest:name:kofi mensah')
    expect(guestClientKey('', 'Kofi Mensah')).toBe('guest:name:kofi mensah')
  })
})
