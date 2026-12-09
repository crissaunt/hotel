import { describe, expect, test } from 'vitest'
import { roomAlternatives } from '../roomAlternatives'

const rates = { Deluxe: 2500, Suite: 4000, Standard: 2000, Twin: 1500 }

describe('roomAlternatives', () => {
  test('lists free types, upgrades first by smallest difference, then the rest', () => {
    const availability = { Deluxe: 0, Suite: 2, Standard: 3, Twin: 0 }
    expect(roomAlternatives('Deluxe', 1, availability, rates)).toEqual([
      { type: 'Suite', available: 2, rate: 4000, difference: 1500, isUpgrade: true },
      { type: 'Standard', available: 3, rate: 2000, difference: -500, isUpgrade: false },
    ])
  })
  test('only types with enough rooms for the whole booking', () => {
    const availability = { Deluxe: 0, Suite: 2, Standard: 3, Twin: 0 }
    expect(roomAlternatives('Deluxe', 3, availability, rates).map((alt) => alt.type)).toEqual(['Standard'])
  })
  test('never lists the requested type itself', () => {
    expect(roomAlternatives('Deluxe', 1, { Deluxe: 5 }, rates)).toEqual([])
  })
})
