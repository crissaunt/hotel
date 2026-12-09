/** A room type the desk can offer instead of the one requested when it is full. */
export type RoomAlternative = { type: string; available: number; rate: number; difference: number; isUpgrade: boolean }

/**
 * Types with enough free rooms for the whole booking, excluding the requested type.
 * Upgrades come first, smallest extra cost first; then the other types, nearest price first.
 */
export function roomAlternatives(requested: string, needed: number, availability: Record<string, number>, rates: Record<string, number>): RoomAlternative[] {
  const requestedRate = rates[requested] ?? 0
  return Object.entries(availability)
    .flatMap(([type, available]): RoomAlternative[] => {
      const rate = rates[type]
      if (type === requested || available < needed || rate === undefined) return []
      return [{ type, available, rate, difference: rate - requestedRate, isUpgrade: rate > requestedRate }]
    })
    .sort((a, b) => {
      if (a.isUpgrade !== b.isUpgrade) return a.isUpgrade ? -1 : 1
      return a.isUpgrade ? a.difference - b.difference : b.rate - a.rate
    })
}
