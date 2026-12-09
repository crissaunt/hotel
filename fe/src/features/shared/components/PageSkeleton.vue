<script setup lang="ts">
import { computed } from 'vue'
import SkeletonTable from '@/features/shared/components/SkeletonTable.vue'

/**
 * A placeholder shaped like the page that is loading, so staff see where things will be
 * instead of a blank screen. Picked by route path; unknown pages get a plain header and table.
 */
const props = defineProps<{ path: string }>()

type Layout = 'rooms' | 'reservations' | 'calendar' | 'desk' | 'transfer' | 'charges' | 'invoices' | 'cashiering' | 'clients' | 'reports' | 'night-audit' | 'messages' | 'page'
const LAYOUTS: Record<string, { layout: Layout; label: string }> = {
  '/rooms': { layout: 'rooms', label: 'rooms' },
  '/calendar': { layout: 'calendar', label: 'the room calendar' },
  '/front-desk': { layout: 'desk', label: 'the front desk' },
  '/room-transfers': { layout: 'transfer', label: 'room transfers' },
  '/charges': { layout: 'charges', label: 'service charges' },
  '/invoices': { layout: 'invoices', label: 'invoices and payments' },
  '/cashiering': { layout: 'cashiering', label: 'cashiering' },
  '/clients': { layout: 'clients', label: 'clients' },
  '/reports': { layout: 'reports', label: 'reports' },
  '/night-audit': { layout: 'night-audit', label: 'night audit' },
  '/messages': { layout: 'messages', label: 'messages' },
  '/housekeeping/messages': { layout: 'messages', label: 'messages' },
  '/restaurant/messages': { layout: 'messages', label: 'messages' },
}
const current = computed(() => LAYOUTS[props.path.replace(/\/$/, '')] ?? { layout: 'page' as Layout, label: 'this page' })
const layout = computed(() => current.value.layout)

// Fixed, varied widths so placeholders read as names and figures rather than identical bars.
const chipWidths = [92, 78, 104, 70, 88, 96, 74, 84]
const tileWidths = ['54%', '68%', '46%', '60%', '50%', '64%']
const stepWidths = ['46%', '58%', '38%', '52%', '42%', '56%', '48%']
// Calendar: a few stays laid across the month grid (start column, length in days).
const stays: [start: number, days: number][] = [[2, 4], [8, 3], [1, 6], [11, 3], [4, 5], [9, 4], [3, 2], [6, 7]]
</script>

<template>
  <div role="status" aria-live="polite" :aria-label="`Loading ${current.label}`" class="text-[#22182a]">
    <span class="sr-only">Loading {{ current.label }}…</span>

    <div aria-hidden="true">
      <!-- Page title, with the controls most pages keep at the right. -->
      <header class="flex flex-wrap items-end justify-between gap-[16px]">
        <div class="min-w-0">
          <span class="sk h-[30px] w-[min(240px,70vw)]" />
          <span v-if="layout !== 'rooms' && layout !== 'reservations' && layout !== 'calendar'" class="sk mt-[12px] h-[13px] w-[min(420px,80vw)] opacity-70" />
        </div>
        <div class="flex flex-wrap items-center gap-[8px]">
          <template v-if="layout === 'rooms' || layout === 'calendar'">
            <span class="sk h-[36px] w-[190px]" />
            <span class="sk h-[30px] w-[86px] opacity-70" />
            <span v-if="layout === 'rooms'" class="sk h-[36px] w-[150px]" />
          </template>
          <template v-else-if="layout === 'reports'"><span v-for="n in 4" :key="n" class="sk h-[34px] w-[92px]" /></template>
          <span v-else-if="layout === 'night-audit'" class="sk h-[34px] w-[200px]" />
          <span v-else-if="layout === 'cashiering'" class="sk h-[14px] w-[240px] opacity-70" />
          <span v-else-if="layout === 'transfer'" class="sk h-[36px] w-[140px] rounded-full!" />
          <span v-else-if="layout !== 'messages' && layout !== 'page'" class="sk h-[38px] w-[160px] bg-[#e2d6ea]!" />
        </div>
      </header>

      <!-- Rooms: house status bar, status chips, search, then the rack by floor. -->
      <template v-if="layout === 'rooms'">
        <span class="sk mt-[22px] h-[14px] w-full" />
        <div class="mt-[12px] flex flex-wrap gap-[6px]"><span v-for="(w, i) in chipWidths" :key="i" class="sk h-[28px] rounded-full!" :style="{ width: `${w}px` }" /></div>
        <div class="mt-[20px] flex flex-wrap gap-[10px]"><span class="sk h-[38px] w-[min(380px,100%)]" /><span class="sk h-[38px] w-[160px]" /></div>
        <section v-for="floor in 3" :key="floor" class="mt-[26px]">
          <span class="sk h-[15px] w-[140px]" />
          <div class="mt-[12px] grid grid-cols-[repeat(auto-fill,minmax(128px,1fr))] gap-[8px]">
            <div v-for="tile in 9" :key="tile" class="flex h-[86px] flex-col justify-between rounded-sm border border-[#e6e0eb] p-[10px]">
              <span class="sk h-[18px] w-[44px]" />
              <span class="sk h-[11px] opacity-70" :style="{ width: tileWidths[(floor + tile) % tileWidths.length] }" />
            </div>
          </div>
        </section>
      </template>

      <!-- Reservations: stage chips and search, then bookings grouped by stage. -->
      <template v-else-if="layout === 'reservations'">
        <div class="mt-[22px] flex flex-wrap items-center justify-between gap-[12px]">
          <div class="flex flex-wrap gap-[6px]"><span v-for="(w, i) in chipWidths.slice(0, 6)" :key="i" class="sk h-[28px] rounded-full!" :style="{ width: `${w}px` }" /></div>
          <span class="sk h-[38px] w-[min(320px,100%)]" />
        </div>
        <section v-for="group in 2" :key="group" class="mt-[26px]">
          <div class="flex items-baseline gap-[8px] border-b border-[#e6e0eb] pb-[10px]"><span class="sk h-[15px] w-[110px]" /><span class="sk h-[12px] w-[22px] opacity-70" /></div>
          <ul class="mt-[10px] overflow-hidden rounded-[4px] border border-[#e6e0eb]">
            <li v-for="row in group === 1 ? 4 : 3" :key="row" class="grid grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)_minmax(0,.6fr)_minmax(0,.75fr)_minmax(0,.75fr)] gap-[16px] px-[16px] py-[14px] max-lg:grid-cols-2 [&+&]:border-t [&+&]:border-[#eee9f1]">
              <div class="flex flex-col gap-[7px]"><span class="sk h-[14px]" :style="{ width: tileWidths[row % 6] }" /><span class="sk h-[11px] w-[34%] opacity-70" /></div>
              <div class="flex flex-col gap-[7px]"><span class="sk h-[13px] w-[78%]" /><span class="sk h-[11px] w-[52%] opacity-70" /></div>
              <div class="flex flex-col gap-[7px] max-lg:hidden"><span class="sk h-[18px] w-[44px]" /><span class="sk h-[11px] w-[70%] opacity-70" /></div>
              <div class="flex flex-col gap-[7px] max-lg:hidden"><span class="sk h-[13px] w-[64%]" /><span class="sk h-[11px] w-[48%] opacity-70" /></div>
              <span class="sk h-[24px] w-[96px] max-lg:hidden" />
            </li>
          </ul>
        </section>
      </template>

      <!-- Calendar: filters, then rooms down the side and the month across. -->
      <template v-else-if="layout === 'calendar'">
        <div class="mt-[22px] flex flex-wrap items-center justify-between gap-[12px]">
          <div class="flex flex-wrap gap-[6px]"><span v-for="(w, i) in chipWidths.slice(0, 3)" :key="i" class="sk h-[28px] rounded-full!" :style="{ width: `${w}px` }" /></div>
          <div class="flex flex-wrap gap-[8px]"><span class="sk h-[38px] w-[240px]" /><span class="sk h-[38px] w-[130px]" /><span class="sk h-[38px] w-[130px]" /></div>
        </div>
        <div class="mt-[20px] overflow-hidden rounded-sm border border-[#e6e0eb]">
          <div class="grid grid-cols-[150px_repeat(14,minmax(28px,1fr))] border-b border-[#e6e0eb]">
            <span class="sk m-[12px] h-[12px] w-[44px]" />
            <div v-for="day in 14" :key="day" class="flex flex-col items-center gap-[4px] py-[8px]"><span class="sk h-[9px] w-[18px] opacity-70" /><span class="sk h-[12px] w-[16px]" /></div>
          </div>
          <div v-for="(stay, row) in stays" :key="row" class="grid h-[46px] grid-cols-[150px_repeat(14,minmax(28px,1fr))] items-center border-t border-[#eee9f1] first:border-t-0">
            <div class="flex h-full flex-col justify-center gap-[5px] border-r border-[#e6e0eb] px-[14px]"><span class="sk h-[14px] w-[40px]" /><span class="sk h-[10px] w-[70px] opacity-70" /></div>
            <span class="sk mx-[3px] h-[30px] bg-[#e4d8ec]!" :style="{ gridColumn: `${stay[0] + 1} / span ${stay[1]}` }" />
          </div>
        </div>
      </template>

      <!-- Desk: arrivals and departures side by side, then in-house guests. -->
      <template v-else-if="layout === 'desk'">
        <div class="mt-[22px] grid gap-[16px] xl:grid-cols-2">
          <section v-for="panel in 4" :key="panel" class="rounded-sm border border-[#e6e0eb] p-[16px_18px]">
            <div class="flex items-center gap-[10px]"><span class="sk size-[18px] rounded-full!" /><span class="sk h-[16px] w-[120px]" /><span class="sk ml-auto h-[22px] w-[34px]" /></div>
            <div class="mt-[12px]"><SkeletonTable :rows="panel <= 2 ? 4 : 3" :cols="4" /></div>
          </section>
        </div>
      </template>

      <!-- Room transfer: one card per in-house guest. -->
      <template v-else-if="layout === 'transfer'">
        <div class="mt-[24px] grid gap-[12px] md:grid-cols-2">
          <div v-for="card in 4" :key="card" class="flex items-center gap-[14px] rounded-md border border-[#e6e0eb] p-[16px]">
            <span class="sk size-[46px] shrink-0" />
            <div class="flex min-w-0 flex-1 flex-col gap-[8px]"><span class="sk h-[14px]" :style="{ width: tileWidths[card] }" /><span class="sk h-[11px] w-[40%] opacity-70" /></div>
            <span class="sk h-[34px] w-[96px]" />
          </div>
        </div>
      </template>

      <!-- Pages with summary figures over a table. -->
      <template v-else-if="layout === 'charges' || layout === 'clients'">
        <div class="mt-[24px] grid grid-cols-2 gap-[12px] lg:grid-cols-4">
          <div v-for="stat in 4" :key="stat" class="flex min-h-[96px] flex-col justify-center gap-[10px] rounded-sm border border-[#e6e0eb] px-[16px]"><span class="sk h-[11px] w-[55%] opacity-70" /><span class="sk h-[24px] w-[42%]" /></div>
        </div>
        <section class="mt-[20px] overflow-hidden rounded-sm border border-[#e6e0eb]">
          <div class="flex flex-wrap items-center justify-between gap-[12px] border-b border-[#e6e0eb] px-[16px] py-[12px]">
            <div class="flex gap-[14px]"><span v-for="tab in 3" :key="tab" class="sk h-[14px] w-[72px]" /></div>
            <span class="sk h-[36px] w-[min(260px,100%)]" />
          </div>
          <SkeletonTable :rows="7" :cols="6" :bordered="false" />
        </section>
      </template>

      <!-- Pages built around tabs, filters and one long table. -->
      <template v-else-if="layout === 'invoices' || layout === 'cashiering' || layout === 'reports'">
        <section class="mt-[24px] overflow-hidden rounded-sm border border-[#e6e0eb]">
          <div class="flex flex-wrap items-center justify-between gap-[12px] border-b border-[#e6e0eb] px-[16px] py-[13px]">
            <div class="flex gap-[18px]"><span v-for="tab in (layout === 'cashiering' ? 2 : layout === 'reports' ? 5 : 4)" :key="tab" class="sk h-[14px]" :style="{ width: `${chipWidths[tab]}px` }" /></div>
            <span v-if="layout === 'cashiering'" class="sk h-[34px] w-[110px]" />
          </div>
          <div class="flex flex-wrap items-end gap-[10px] border-b border-[#e6e0eb] px-[16px] py-[14px]">
            <template v-if="layout === 'reports'">
              <div v-for="field in 3" :key="field" class="flex flex-col gap-[7px]"><span class="sk h-[10px] w-[60px] opacity-70" /><span class="sk h-[36px] w-[190px]" /></div>
            </template>
            <template v-else>
              <span class="sk h-[38px] w-[min(280px,100%)]" />
              <span v-for="field in 3" :key="field" class="sk h-[38px] w-[140px]" />
            </template>
          </div>
          <div v-if="layout === 'reports'" class="grid grid-cols-2 gap-[12px] border-b border-[#e6e0eb] p-[16px] lg:grid-cols-4">
            <div v-for="stat in 4" :key="stat" class="flex flex-col gap-[10px]"><span class="sk h-[11px] w-[50%] opacity-70" /><span class="sk h-[22px] w-[60%]" /></div>
          </div>
          <SkeletonTable :rows="8" :cols="layout === 'invoices' ? 7 : 6" :bordered="false" />
        </section>
      </template>

      <!-- Night audit: the close checklist, one row per step. -->
      <template v-else-if="layout === 'night-audit'">
        <section class="mt-[24px] overflow-hidden rounded-[10px] border border-[#e6e0eb]">
          <div class="flex flex-wrap items-center justify-between gap-[12px] border-b border-[#e6e0eb] px-[20px] py-[16px]">
            <div class="flex flex-col gap-[8px]"><span class="sk h-[15px] w-[220px]" /><span class="sk h-[11px] w-[280px] opacity-70" /></div>
            <span class="sk h-[6px] w-[144px] rounded-full!" />
          </div>
          <div v-for="(w, step) in stepWidths" :key="step" class="flex items-center gap-[16px] px-[20px] py-[16px] [&+&]:border-t [&+&]:border-[#eee9f1]">
            <span class="sk size-[28px] shrink-0 rounded-full!" />
            <span class="sk h-[14px]" :style="{ width: w }" />
            <span class="sk ml-auto h-[22px] w-[74px]" />
          </div>
        </section>
      </template>

      <!-- Messages: the new message form, then the list. -->
      <template v-else-if="layout === 'messages'">
        <span class="sk mt-[28px] h-[15px] w-[120px]" />
        <div class="mt-[12px] grid gap-[12px] rounded-[10px] border border-[#e6e0eb] p-[20px] sm:grid-cols-3">
          <div v-for="field in 3" :key="field" class="flex flex-col gap-[7px]"><span class="sk h-[10px] w-[70px] opacity-70" /><span class="sk h-[36px]" /></div>
          <span class="sk h-[72px] sm:col-span-3" />
          <span class="sk h-[36px] w-[130px] bg-[#e2d6ea]!" />
        </div>
        <div class="mt-[28px] flex items-end justify-between gap-[12px] border-b border-[#e6e0eb] pb-[10px]"><div class="flex gap-[18px]"><span class="sk h-[14px] w-[56px]" /><span class="sk h-[14px] w-[56px]" /></div><span class="sk h-[34px] w-[170px]" /></div>
        <div v-for="(w, row) in stepWidths.slice(0, 5)" :key="row" class="flex flex-col gap-[7px] py-[12px] [&+&]:border-t [&+&]:border-[#eee9f1]"><span class="sk h-[13px]" :style="{ width: w }" /><span class="sk h-[10px] w-[30%] opacity-70" /></div>
      </template>

      <template v-else>
        <div class="mt-[24px]"><SkeletonTable :rows="8" :cols="5" /></div>
      </template>
    </div>
  </div>
</template>
