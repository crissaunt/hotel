<script setup lang="ts">
import { computed, ref } from 'vue'
import { Coffee, Moon, Printer, Sun } from '@lucide/vue'
import { reservations, type Reservation } from '@/features/front-office/stores/reservations'
import { businessDate, nextDate } from '@/features/front-office/stores/nightAudit'
import { mealPlanClass } from '@/features/front-office/stores/mealPlans'
import { formatHotelDate } from '@/utils/time'

type Meal = 'Breakfast' | 'Lunch' | 'Dinner'
const MEALS: Meal[] = ['Breakfast', 'Lunch', 'Dinner']

// The kitchen plans ahead, so the list opens on tomorrow.
const serviceDate = ref(nextDate(businessDate.value))

/**
 * Who eats a meal on a date, by hotel practice:
 * breakfast is served the morning after a night's stay (so on the departure morning, not the arrival morning);
 * lunch and dinner are served on stay days from arrival until the day before departure.
 */
function eatsOn(reservation: Reservation, meal: Meal, date: string) {
  if (!reservation.includedMeals?.includes(meal)) return false
  if (meal === 'Breakfast') return reservation.checkIn < date && reservation.checkOut >= date
  return reservation.checkIn <= date && reservation.checkOut > date
}
function covers(reservation: Reservation) {
  return Math.max(1, reservation.adults || 1) + (reservation.children || 0)
}

const mealGuests = computed(() => reservations.value
  .filter((reservation) => ['Confirmed', 'Pending', 'In house'].includes(reservation.status))
  .filter((reservation) => MEALS.some((meal) => eatsOn(reservation, meal, serviceDate.value)))
  .sort((a, b) => a.room.localeCompare(b.room) || a.guest.localeCompare(b.guest)))

const totals = computed(() => Object.fromEntries(MEALS.map((meal) => [meal, mealGuests.value
  .filter((reservation) => eatsOn(reservation, meal, serviceDate.value))
  .reduce((sum, reservation) => sum + covers(reservation), 0)])) as Record<Meal, number>)

const mealIcons = { Breakfast: Coffee, Lunch: Sun, Dinner: Moon }
function dateButtonClass(active: boolean) {
  return active ? 'border-[#cdb8e3] bg-[#f2ebf8] font-medium text-[#65428e]' : 'border-[#e3e5df] bg-white text-[#5f6b72] hover:bg-[#f8f8f6]'
}
function printList() {
  window.print()
}
</script>

<template>
  <section>
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
      <div>
        <h1 class="font-serif text-3xl font-medium leading-tight tracking-[-0.035em] text-[#30243e]">Meal plan guests</h1>
        <p class="mt-2 text-sm text-[#5f6b72]">Hotel guests whose room rate includes meals (BB, HB, FB). Use it to plan covers for the kitchen.</p>
      </div>
      <div class="flex flex-wrap items-center gap-2 print:hidden">
        <button class="inline-flex items-center gap-1.5 rounded-md border px-3 py-1.5 text-xs" :class="dateButtonClass(serviceDate === businessDate)" @click="serviceDate = businessDate">Today</button>
        <button class="inline-flex items-center gap-1.5 rounded-md border px-3 py-1.5 text-xs" :class="dateButtonClass(serviceDate === nextDate(businessDate))" @click="serviceDate = nextDate(businessDate)">Tomorrow</button>
        <label><span class="sr-only">Service date</span><input v-model="serviceDate" type="date" class="rounded-md border border-[#e3e5df] bg-white px-2 py-1.5 text-xs text-[#46565f]" /></label>
        <button class="inline-flex items-center gap-1.5 rounded-md border px-3 py-1.5 text-xs" :class="dateButtonClass(false)" @click="printList"><Printer :size="14" /> Print</button>
      </div>
    </div>

    <p class="mt-4 text-sm font-medium text-[#46565f]">Service date · {{ formatHotelDate(serviceDate) }}</p>
    <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-3">
      <article v-for="meal in MEALS" :key="meal" class="rounded-lg border border-[#e5e7e2] bg-white p-4">
        <p class="flex items-center gap-2 text-sm font-medium text-[#5f6b72]"><component :is="mealIcons[meal]" :size="16" /> {{ meal }}</p>
        <p class="mt-2 text-3xl font-semibold text-[#30243e]">{{ totals[meal] }}</p>
        <p class="text-xs text-[#6f7b80]">covers from meal plans</p>
      </article>
    </div>

    <div class="mt-5 overflow-x-auto rounded-lg border border-[#e5e7e2] bg-white">
      <table class="w-full min-w-[720px] border-collapse text-left text-sm">
        <thead><tr class="bg-[#fafbf9] text-xs text-[#5f6b72]"><th class="px-4 py-2.5 font-semibold">Room</th><th class="px-3 py-2.5 font-semibold">Guest</th><th class="px-3 py-2.5 font-semibold">Plan</th><th class="px-3 py-2.5 font-semibold">Guests</th><th v-for="meal in MEALS" :key="meal" class="px-3 py-2.5 text-center font-semibold">{{ meal }}</th><th class="px-4 py-2.5 font-semibold">Stay</th></tr></thead>
        <tbody>
          <tr v-for="reservation in mealGuests" :key="reservation.id" class="border-t border-[#eef0ec]">
            <td class="px-4 py-2.5 font-semibold text-[#35434b]">{{ reservation.room === 'Unassigned' ? '—' : reservation.room }}</td>
            <td class="px-3 py-2.5 text-[#46565f]">{{ reservation.guest }}<span class="block text-xs text-[#7d878b]">{{ reservation.id }} · {{ reservation.status }}</span></td>
            <td class="px-3 py-2.5"><b class="rounded px-1.5 py-0.5 text-xs" :class="mealPlanClass(reservation.mealPlan)">{{ reservation.mealPlan }}</b> <span class="text-xs text-[#5f6b72]">{{ reservation.mealPlanLabel }}</span></td>
            <td class="px-3 py-2.5 text-[#46565f]">{{ covers(reservation) }}</td>
            <td v-for="meal in MEALS" :key="meal" class="px-3 py-2.5 text-center" :class="eatsOn(reservation, meal, serviceDate) ? 'font-semibold text-[#2f6b45]' : 'text-[#c0c6c3]'">{{ eatsOn(reservation, meal, serviceDate) ? '✓' : '—' }}</td>
            <td class="px-4 py-2.5 text-xs text-[#5f6b72]">{{ formatHotelDate(reservation.checkIn) }} – {{ formatHotelDate(reservation.checkOut) }}</td>
          </tr>
          <tr v-if="mealGuests.length === 0"><td colspan="8" class="px-4 py-10 text-center text-sm text-[#6f7b80]">No meal plan guests for this date. Room-only guests are not listed.</td></tr>
        </tbody>
      </table>
    </div>
    <p class="mt-3 text-xs text-[#6f7b80]">Breakfast is counted the morning after each night’s stay, including the departure morning. Lunch and dinner are counted from arrival day until the day before departure.</p>
  </section>
</template>
