<script setup lang="ts">
import { computed, ref } from 'vue'
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router'
import { ArrowLeft, LogOut, BedDouble, Building2, CalendarDays, ChevronDown, CircleDollarSign, ClipboardList, ConciergeBell, Gift, Grid2X2, Menu, Shield, ShieldCheck, Sparkles, UsersRound, X } from '@lucide/vue'
import { formatHotelDate } from '@/utils/time'
import { currentUser, isAdmin, signOut } from '@/features/auth/session'

const route = useRoute()
const router = useRouter()

async function leavePortal() {
  await signOut()
  await router.replace({ name: 'login' })
}
const mobileOpen = ref(false)
const dateLabel = formatHotelDate(new Date().toISOString(), { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' })
const pageTitle = computed(() => String(route.meta.title || 'Admin portal'))

const navGroups = [
  { label: 'Front office setup', items: [
    { label: 'Rooms', to: '/admin/rooms', icon: BedDouble },
    { label: 'Room types', to: '/admin/room-types', icon: Grid2X2 },
    { label: 'Amenities', to: '/admin/amenities', icon: Sparkles },
    { label: 'Rate types', to: '/admin/rate-types', icon: ClipboardList },
    { label: 'Room rates', to: '/admin/room-rates', icon: CircleDollarSign },
    { label: 'Rate inclusions', to: '/admin/rate-inclusions', icon: Gift },
  ] },
  { label: 'Guest operations', items: [
    { label: 'Reservations', to: '/admin/reservations', icon: CalendarDays },
    { label: 'Guest preferences', to: '/admin/preferences', icon: UsersRound },
    { label: 'Service charges', to: '/admin/service-charges', icon: ConciergeBell },
    { label: 'Policies', to: '/admin/policies', icon: Shield },
    { label: 'Property', to: '/admin/property', icon: Building2 },
  ] },
  { label: 'Team', items: [
    { label: 'User roles', to: '/admin/user-roles', icon: ShieldCheck },
    { label: 'Staff accounts', to: '/admin/staff-accounts', icon: UsersRound },
  ] },
]
</script>

<template>
  <div class="min-h-screen bg-[#f8f8f5] text-[#303b40]">
    <div v-if="mobileOpen" class="fixed inset-0 z-40 bg-[#182126]/35 lg:hidden" @click="mobileOpen = false" />
    <aside class="bg-[#292131] fixed inset-y-0 left-0 z-50 flex w-65 flex-col text-white transition-transform lg:translate-x-0" :class="mobileOpen ? 'translate-x-0' : '-translate-x-full'">
      <RouterLink to="/admin/overview" class="flex h-19 items-center gap-3 border-b border-white/10 px-5">
        <span class="flex size-9 items-center justify-center rounded-md bg-[#d8c5e8] text-[#352644]"><span class="font-serif text-xl">a</span></span>
        <span><span class="block font-serif text-base leading-5">CTHM Hotel</span><span class="mt-1 block text-xs uppercase tracking-[.18em] text-white/45">Admin portal</span></span>
        <button class="ml-auto rounded p-1 text-white/60 lg:hidden" aria-label="Close admin menu" @click.prevent="mobileOpen = false"><X :size="17" /></button>
      </RouterLink>

      <nav class="flex-1 overflow-y-auto px-3 py-5" aria-label="Admin navigation">
        <RouterLink to="/admin/overview" class="flex min-h-[36px] items-center gap-[10px] rounded-[5px] p-[0_11px] text-xs font-medium transition-[background,color] duration-140 ease-[ease] [a+&]:mt-[2px] hover:bg-[rgb(255_255_255_/_6%)] hover:text-white mb-5" :class="route.path === '/admin/overview' ? 'bg-[rgb(255_255_255_/_11%)] text-white shadow-[inset_2px_0_#c4a9d8]' : 'text-[rgb(255_255_255_/_62%)]'" @click="mobileOpen = false">
          <Grid2X2 :size="16" /><span>Overview</span>
        </RouterLink>
        <section v-for="group in navGroups" :key="group.label" class="mb-5">
          <h2 class="px-3 pb-2 text-xs font-semibold uppercase tracking-[.16em] text-white/35">{{ group.label }}</h2>
          <RouterLink v-for="item in group.items" :key="item.to" :to="item.to" class="flex min-h-[36px] items-center gap-[10px] rounded-[5px] p-[0_11px] text-xs font-medium transition-[background,color] duration-140 ease-[ease] [a+&]:mt-[2px] hover:bg-[rgb(255_255_255_/_6%)] hover:text-white" :class="route.path === item.to ? 'bg-[rgb(255_255_255_/_11%)] text-white shadow-[inset_2px_0_#c4a9d8]' : 'text-[rgb(255_255_255_/_62%)]'" @click="mobileOpen = false">
            <component :is="item.icon" :size="15" :stroke-width="1.8" /><span>{{ item.label }}</span>
          </RouterLink>
        </section>
      </nav>

      <div class="border-t border-white/10 p-3">
        <!-- Admins stay in the admin portal: no link to the other portals, only Sign out. -->
        <template v-if="isAdmin">
          <p class="px-3 pb-1 text-xs text-white/70">{{ currentUser?.name }}</p>
          <button type="button" class="flex w-full items-center gap-2 rounded-md px-3 py-2.5 text-xs text-white/55 transition hover:bg-white/6 hover:text-white" @click="leavePortal"><LogOut :size="14" /> Sign out</button>
        </template>
        <RouterLink v-else to="/rooms" class="flex items-center gap-2 rounded-md px-3 py-2.5 text-xs text-white/55 transition hover:bg-white/6 hover:text-white"><ArrowLeft :size="14" /> Return to front desk</RouterLink>
      </div>
    </aside>

    <div class="min-h-screen lg:pl-65">
      <header class="sticky top-0 z-30 flex h-15.5 items-center justify-between border-b border-[#e7e9e4] bg-[#fffdfb]/95 px-4 backdrop-blur sm:px-7">
        <div class="flex min-w-0 items-center gap-3">
          <button class="-ml-2 rounded-md p-2 text-[#58666b] hover:bg-[#f0f1ed] lg:hidden" aria-label="Open admin menu" @click="mobileOpen = true"><Menu :size="18" /></button>
          <div class="flex min-w-0 items-center gap-2 text-xs text-[#8c9798]"><span class="hidden sm:inline">Administration</span><ChevronDown :size="12" class="hidden -rotate-90 sm:block" /><span class="truncate font-medium text-[#47565c]">{{ pageTitle }}</span></div>
        </div>
        <div class="flex items-center gap-3 text-xs text-[#788488]"><span class="hidden sm:block">{{ dateLabel }}</span><span class="flex size-7 items-center justify-center rounded-full bg-[#eee7f3] text-xs font-semibold text-[#654987]">AD</span></div>
      </header>
      <main class="mx-auto w-full max-w-355 px-4 py-6 sm:px-7 sm:py-8 xl:px-10"><RouterView /></main>
    </div>
  </div>
</template>
