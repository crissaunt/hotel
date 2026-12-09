<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import { ArrowUpRight, BedDouble, CalendarDays, CircleDollarSign, Grid2X2, ShieldCheck, Sparkles, UsersRound } from '@lucide/vue'
import { api } from '@/api/frontOffice'
import { apiErrorMessage } from '@/api/http'
import type { ApiAdminOverview } from '@/api/types'
import { formatHotelDate } from '@/utils/time'

// Every number on this page is counted by the server from the hotel database.
const overview = ref<ApiAdminOverview | null>(null)
const loadError = ref('')
async function load() {
  loadError.value = ''
  try {
    overview.value = await api.adminOverview()
  } catch (error) {
    loadError.value = apiErrorMessage(error, 'The overview could not be loaded.')
  }
}
onMounted(load)

const modules = [
  { title: 'Rooms', description: 'Inventory, floors, and readiness', count: (o: ApiAdminOverview) => o.rooms.total, unit: 'rooms', to: '/admin/rooms', icon: BedDouble },
  { title: 'Room types', description: 'Capacity, bed setup, and category', count: (o: ApiAdminOverview) => o.room_types, unit: 'types', to: '/admin/room-types', icon: Grid2X2 },
  { title: 'Amenities', description: 'Room and property features', count: (o: ApiAdminOverview) => o.amenities, unit: 'amenities', to: '/admin/amenities', icon: Sparkles },
  { title: 'Rates & plans', description: 'Rate types and nightly room prices', count: (o: ApiAdminOverview) => o.room_rates, unit: 'active rates', to: '/admin/room-rates', icon: CircleDollarSign },
  { title: 'Reservations', description: 'Bookings and stay status', count: (o: ApiAdminOverview) => o.reservations.total, unit: 'bookings', to: '/admin/reservations', icon: CalendarDays },
  { title: 'Guest preferences', description: 'Requests to personalize each stay', count: (o: ApiAdminOverview) => o.preferences, unit: 'active', to: '/admin/preferences', icon: UsersRound },
]
</script>

<template>
  <section>
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
      <div><p class="text-sm leading-[1.4] font-medium text-[#675e70]">CTHM Hotel · Front office administration</p><h1 class="mt-2 font-serif text-3xl tracking-[-.035em] text-[#293740] sm:text-4xl">Admin portal</h1><p class="mt-2 max-w-[620px] text-xs leading-5 text-[#7b888c]">Configure the rooms, rates, guest records, and team workflows used by the front desk.</p></div>
      <span class="inline-flex items-center gap-2 self-start rounded-full border border-[#e9e4dc] bg-white px-3 py-1.5 text-xs font-medium text-[#7f898a] sm:self-auto"><span class="size-1.5 rounded-full bg-[#5c9a72]" /> Live data<template v-if="overview"> · business date {{ formatHotelDate(overview.business_date, { day: 'numeric', month: 'short', year: 'numeric' }) }}</template></span>
    </div>

    <p v-if="loadError" class="mt-5 rounded border border-[#f0d4d4] bg-[#fdf3f3] px-3 py-2 text-xs text-[#a25454]" role="alert">{{ loadError }} <button class="ml-2 underline" @click="load">Try again</button></p>

    <div class="mt-7 grid grid-cols-2 overflow-hidden rounded-md border border-[#e6e9e4] bg-white sm:grid-cols-4">
      <div class="flex min-h-[92px] flex-col justify-center gap-[4px] border-r border-r-[#e9ebe7] border-b border-b-[#e9ebe7] p-[14px_17px] [&_strong]:text-[#36464b] [&_strong]:font-[Georgia,_serif] [&_strong]:text-2xl [&_strong]:font-normal [&_strong]:leading-[1]"><span class="text-xs text-[#8b9695]">Total rooms</span><strong>{{ overview?.rooms.total ?? '—' }}</strong><span class="text-xs text-[#687c70]"><template v-if="overview">{{ overview.rooms.ready }} ready · {{ overview.rooms.occupied }} occupied · {{ overview.rooms.needs_cleaning }} to clean<template v-if="overview.rooms.out_of_order"> · {{ overview.rooms.out_of_order }} out of order</template></template></span></div>
      <div class="flex min-h-[92px] flex-col justify-center gap-[4px] border-r border-r-[#e9ebe7] border-b border-b-[#e9ebe7] p-[14px_17px] [&_strong]:text-[#36464b] [&_strong]:font-[Georgia,_serif] [&_strong]:text-2xl [&_strong]:font-normal [&_strong]:leading-[1]"><span class="text-xs text-[#8b9695]">Room types</span><strong>{{ overview?.room_types ?? '—' }}</strong><span class="text-xs text-[#8b9695]"><template v-if="overview">{{ overview.amenities }} amenities · {{ overview.rate_types }} rate types</template></span></div>
      <div class="flex min-h-[92px] flex-col justify-center gap-[4px] border-r border-r-[#e9ebe7] border-b border-b-[#e9ebe7] p-[14px_17px] [&_strong]:text-[#36464b] [&_strong]:font-[Georgia,_serif] [&_strong]:text-2xl [&_strong]:font-normal [&_strong]:leading-[1]"><span class="text-xs text-[#8b9695]">Active bookings</span><strong>{{ overview?.reservations.active ?? '—' }}</strong><span class="text-xs text-[#8b9695]"><template v-if="overview">{{ overview.reservations.in_house }} in house · {{ overview.reservations.arrivals_today }} arriving today · {{ overview.reservations.total }} on record</template></span></div>
      <div class="flex min-h-[92px] flex-col justify-center gap-[4px] border-r-[#e9ebe7] border-b border-b-[#e9ebe7] p-[14px_17px] [&_strong]:text-[#36464b] [&_strong]:font-[Georgia,_serif] [&_strong]:text-2xl [&_strong]:font-normal [&_strong]:leading-[1] border-r-0"><span class="text-xs text-[#8b9695]">User roles</span><strong>{{ overview?.user_roles ?? '—' }}</strong><span class="text-xs text-[#8b9695]"><template v-if="overview">{{ overview.staff }} staff accounts</template></span></div>
    </div>

    <div class="mt-8 flex items-end justify-between gap-3"><div><p class="text-sm leading-[1.4] font-medium text-[#675e70]">Workspace</p><h2 class="mt-1 text-sm font-semibold text-[#39484e]">Front office records</h2></div><span class="text-xs text-[#9aa3a2]">{{ modules.length }} key areas</span></div>
    <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
      <RouterLink v-for="module in modules" :key="module.title" :to="module.to" class="block min-h-[126px] border border-[#e6e9e4] rounded-[6px] bg-white p-[15px] transition-[border-color,box-shadow,transform,translate] duration-140 ease-[ease] hover:-translate-y-px hover:border-[#d7c8e2] hover:shadow-[0_5px_16px_rgb(40_32_48_/_5%)] group">
        <div class="flex items-start justify-between"><span class="flex size-9 items-center justify-center rounded-md bg-[#f3eef7] text-[#73568e]"><component :is="module.icon" :size="16" /></span><ArrowUpRight :size="15" class="text-[#a6afad] transition group-hover:-translate-y-0.5 group-hover:translate-x-0.5 group-hover:text-[#73568e]" /></div>
        <div class="mt-4 flex items-end justify-between gap-3"><div><h3 class="text-xs font-semibold text-[#3c4a50]">{{ module.title }}</h3><p class="mt-1 text-xs text-[#929c9d]">{{ module.description }}</p></div><span class="shrink-0 text-xs text-[#73817e]">{{ overview ? `${module.count(overview)} ${module.unit}` : '…' }}</span></div>
      </RouterLink>
    </div>

    <div class="mt-6 grid grid-cols-1 gap-3 lg:grid-cols-3">
      <RouterLink to="/admin/reservations" class="flex min-h-[63px] items-center gap-[11px] border border-[#e6e9e4] rounded-[5px] bg-[#fdfdfb] p-[10px_12px] transition-[border-color,background] duration-140 ease-[ease] hover:border-[#d8c8e3] hover:bg-white"><span class="flex size-8 items-center justify-center rounded bg-white text-[#7b6790]"><CalendarDays :size="15" /></span><span class="min-w-0 flex-1"><strong class="block text-xs font-semibold text-[#47565b]">Reservation management</strong><span class="mt-1 block text-xs text-[#879293]">Review booking details and stay status.</span></span><ArrowUpRight :size="14" class="text-[#9ca6a4]" /></RouterLink>
      <RouterLink to="/admin/service-charges" class="flex min-h-[63px] items-center gap-[11px] border border-[#e6e9e4] rounded-[5px] bg-[#fdfdfb] p-[10px_12px] transition-[border-color,background] duration-140 ease-[ease] hover:border-[#d8c8e3] hover:bg-white"><span class="flex size-8 items-center justify-center rounded bg-white text-[#7b6790]"><CircleDollarSign :size="15" /></span><span class="min-w-0 flex-1"><strong class="block text-xs font-semibold text-[#47565b]">Charges & policies</strong><span class="mt-1 block text-xs text-[#879293]">{{ overview ? `${overview.service_charges} charge codes · ${overview.policies} published policies` : 'Keep front desk service options and guidance current.' }}</span></span><ArrowUpRight :size="14" class="text-[#9ca6a4]" /></RouterLink>
      <RouterLink to="/admin/user-roles" class="flex min-h-[63px] items-center gap-[11px] border border-[#e6e9e4] rounded-[5px] bg-[#fdfdfb] p-[10px_12px] transition-[border-color,background] duration-140 ease-[ease] hover:border-[#d8c8e3] hover:bg-white"><span class="flex size-8 items-center justify-center rounded bg-white text-[#7b6790]"><ShieldCheck :size="15" /></span><span class="min-w-0 flex-1"><strong class="block text-xs font-semibold text-[#47565b]">User roles</strong><span class="mt-1 block text-xs text-[#879293]">Manage access levels for front office staff.</span></span><ArrowUpRight :size="14" class="text-[#9ca6a4]" /></RouterLink>
    </div>
  </section>
</template>
