<script setup lang="ts">
import { computed, useTemplateRef } from 'vue'
import { LogIn, Plus, ShieldAlert } from '@lucide/vue'
import { can } from '@/features/auth/session'
import { businessDate } from '@/features/front-office/stores/nightAudit'
import { formatHotelDate } from '@/utils/time'
import DeskView from '@/features/front-office/views/DeskView.vue'
import AdminReservationsView from '@/features/admin/views/AdminReservationsView.vue'

// One page for the front desk: the desk's alerts and guest lookup, then every booking.
// Each part shows only when the user may use it. The page header carries the title, the business date
// and every action, in order of how often the desk uses them: the guest at the counter comes first.
const showDesk = computed(() => can('operate-front-desk'))
const showReservations = computed(() => can('view-reservations') || can('view-guests'))
const desk = useTemplateRef('desk')
const bookings = useTemplateRef('bookings')
const businessDateLabel = formatHotelDate(businessDate.value, { weekday: 'long', day: 'numeric', month: 'long' })
</script>

<template>
  <section class="front-desk text-[#22182a]">
    <header class="flex flex-wrap items-center gap-x-[24px] gap-y-[12px] border-b border-[#e6e0eb] pb-[14px]">
      <div class="mr-auto min-w-0">
        <h1 class="text-2xl leading-[1.2] font-bold tracking-[-0.015em] text-[#35004b]">Front desk</h1>
        <p class="mt-[2px] text-sm text-[#675e70]">Business date <span class="font-semibold text-[#22182a]">{{ businessDateLabel }}</span></p>
      </div>
      <div v-if="showDesk || showReservations" class="flex flex-wrap items-center gap-[8px]">
        <button v-if="showReservations" type="button" class="inline-flex h-[40px] items-center gap-[6px] rounded-sm px-[12px] text-sm font-medium whitespace-nowrap text-[#35004b] transition-colors hover:bg-[#f1e9f5]" aria-haspopup="dialog" @click="bookings?.openScreeningList()"><ShieldAlert :size="16" aria-hidden="true" /> Guest screening list</button>
        <button v-if="showDesk" type="button" class="inline-flex h-[40px] items-center justify-center gap-[8px] rounded-sm bg-[#35004b] max-sm:order-first max-sm:w-full px-[16px] text-sm font-semibold whitespace-nowrap text-white transition-colors hover:bg-[#4a0a66]" aria-haspopup="dialog" @click="desk?.openArrivalLookup()"><LogIn :size="16" aria-hidden="true" /> Guest arrival</button>
      </div>
    </header>
    <DeskView v-if="showDesk" ref="desk" embedded />
    <AdminReservationsView v-if="showReservations" ref="bookings" embedded class="mt-[20px]" />
    <p v-if="!showDesk && !showReservations" class="mt-[16px] text-sm text-[#675e70]">No front desk screens are open to your account.</p>
  </section>
</template>

<style scoped>
/* The page heading is the only h1: any h1 inside the embedded parts stays hidden. */
.front-desk :deep(section h1) {
  display: none;
}
</style>
