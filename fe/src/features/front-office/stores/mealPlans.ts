import type { MealPlanCode } from '@/api/types'

/** Board basis codes used across the hotel industry (OpenTravel meal plan list). */
export const mealPlanLabels: Record<MealPlanCode, string> = {
  RO: 'Room only',
  BB: 'Bed & breakfast',
  HB: 'Half board',
  FB: 'Full board',
  AI: 'All-inclusive',
}

export function mealPlanClass(code: MealPlanCode | undefined) {
  return {
    RO: 'bg-[#f1f3ef] text-[#5f6d74]',
    BB: 'bg-[#fff1d6] text-[#7a5d16]',
    HB: 'bg-[#e4f1fb] text-[#2f5f8a]',
    FB: 'bg-[#e3f4e9] text-[#2f6b45]',
    AI: 'bg-[#efe3fb] text-[#64408a]',
  }[code || 'RO']
}

/** "Breakfast + Dinner", or "No meals" for room only. */
export function mealsText(meals: string[] | undefined) {
  return meals?.length ? meals.join(' + ') : 'No meals'
}
