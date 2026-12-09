export type AssignmentChoice = 'Automatic' | 'Manual' | 'Later'

export type AssignmentRuleInput = {
  bookingKind: 'Reservation' | 'Walk-in' | 'Group booking'
  checkIn: string
  businessDate: string
  isVip: boolean
}

/** Mirrors the backend AssignmentRecommendation. Precedence: VIP, Walk-in, Group, Same-day, Advance. */
export function assignmentRule(input: AssignmentRuleInput): { kind: string; recommended: AssignmentChoice; allowedNow: AssignmentChoice[] } {
  const sameDay = input.checkIn === input.businessDate
  let kind: string
  let recommended: AssignmentChoice
  if (input.isVip) { kind = 'VIP reservation'; recommended = 'Manual' }
  else if (input.bookingKind === 'Walk-in') { kind = 'Walk-in'; recommended = 'Automatic' }
  else if (input.bookingKind === 'Group booking') { kind = 'Group reservation'; recommended = 'Automatic' }
  else if (sameDay) { kind = 'Same-day arrival'; recommended = 'Automatic' }
  else { kind = 'Advance reservation'; recommended = 'Later' }

  const allowedNow: AssignmentChoice[] = input.bookingKind === 'Walk-in'
    ? ['Automatic', 'Manual']
    : sameDay ? ['Automatic', 'Manual', 'Later'] : ['Later']
  return { kind, recommended, allowedNow }
}
