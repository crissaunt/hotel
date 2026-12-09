<script setup lang="ts">
import { computed, ref } from 'vue'
import { Check, Plus, X } from '@lucide/vue'
import { currentUser } from '@/features/auth/session'
import { reservations } from '@/features/front-office/stores/reservations'
import { luggageLocations, luggageTickets, releaseLuggage, storeLuggage, type LuggageStatus, type LuggageTicket } from '@/features/front-office/stores/bell'
import { formatHotelTime } from '@/utils/time'

type Filter = LuggageStatus | 'All'
const filters: Filter[] = ['Stored', 'Released', 'All']
const activeFilter = ref<Filter>('Stored')
const search = ref('')
const notice = ref('')
const staffName = computed(() => currentUser.value?.name || 'Bell staff')

const shown = computed(() => {
  const query = search.value.trim().toLowerCase()
  return luggageTickets.value
    .filter((item) => activeFilter.value === 'All' || item.status === activeFilter.value)
    .filter((item) => !query || [item.ticket, item.guest, item.room || ''].some((value) => value.toLowerCase().includes(query)))
})
const countFor = (filter: Filter) => luggageTickets.value.filter((item) => filter === 'All' || item.status === filter).length
const bagsHeld = computed(() => luggageTickets.value.filter((item) => item.status === 'Stored').reduce((sum, item) => sum + item.bags, 0))

function time(value?: string) {
  return value ? formatHotelTime(value, { hour: '2-digit', minute: '2-digit' }) : ''
}
function flash(message: string) {
  notice.value = message
  window.setTimeout(() => { notice.value = '' }, 4500)
}

// Storing bags: guests from today's bookings and in-house stays are suggested.
const guestSuggestions = computed(() => reservations.value
  .filter((item) => ['Pending', 'Confirmed', 'In house'].includes(item.status))
  .map((item) => ({ guest: item.guest, room: item.status === 'In house' ? item.room : '' })))
const showForm = ref(false)
const formError = ref('')
const form = ref({ guest: '', room: '', bags: '1', location: luggageLocations[0]!, note: '' })
function openForm() {
  form.value = { guest: '', room: '', bags: '1', location: luggageLocations[0]!, note: '' }
  formError.value = ''
  showForm.value = true
}
function fillRoom() {
  const match = guestSuggestions.value.find((item) => item.guest === form.value.guest)
  if (match && !form.value.room) form.value.room = match.room
}
function save() {
  const bags = Number(form.value.bags)
  if (!form.value.guest.trim() || !(bags > 0)) {
    formError.value = 'Enter the guest and how many bags.'
    return
  }
  const ticket = storeLuggage({
    guest: form.value.guest.trim(),
    room: form.value.room.trim() || undefined,
    bags,
    location: form.value.location,
    storedBy: staffName.value,
    note: form.value.note.trim() || undefined,
  })
  showForm.value = false
  activeFilter.value = 'Stored'
  flash(`Ticket ${ticket.ticket}: write it on the tag and give the stub to ${ticket.guest}.`)
}
function release(item: LuggageTicket) {
  releaseLuggage(item, staffName.value)
  flash(`${item.bags} ${item.bags === 1 ? 'bag' : 'bags'} on ticket ${item.ticket} released to ${item.guest}.`)
}

const field = 'mt-1 block h-[40px] w-full rounded-sm border border-[#e6e0eb] bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none'
</script>

<template>
  <section class="text-[#22182a]">
    <header class="flex flex-wrap items-end justify-between gap-[12px]">
      <div>
        <p class="text-sm font-medium text-[#675e70]">Front Office Operations <span class="px-1 text-[#c3bcc9]">/</span> Luggage storage</p>
        <h1 class="mt-1 text-3xl font-bold tracking-[-0.02em] text-[#35004b]">Luggage storage</h1>
        <p class="mt-1 text-sm text-[#675e70]">Bags held before check-in or after checkout. Ask for the claim stub before releasing bags. <strong class="text-[#22182a]">{{ bagsHeld }}</strong> {{ bagsHeld === 1 ? 'bag' : 'bags' }} held now.</p>
      </div>
      <button class="inline-flex min-h-[38px] items-center gap-[6px] rounded-sm bg-[#35004b] px-[14px] text-sm font-semibold text-white hover:bg-[#4a0a66]" @click="openForm"><Plus :size="16" /> Store bags</button>
    </header>

    <div v-if="notice" role="status" class="mt-[16px] flex items-center gap-[8px] rounded-sm bg-[#e6f3ec] p-[10px_14px] text-sm text-[#17603f]"><Check :size="16" />{{ notice }}</div>

    <div class="mt-[20px] flex flex-wrap items-center gap-[10px]">
      <div class="flex flex-wrap gap-[6px]" role="group" aria-label="Filter tickets">
        <button v-for="filter in filters" :key="filter" class="inline-flex items-center gap-[7px] rounded-[999px] border bg-white p-[5px_12px] text-sm" :class="activeFilter === filter ? 'border-[#35004b] bg-[#f1e9f5] font-semibold text-[#35004b]' : 'border-[#e6e0eb] hover:border-[#cbbfd6]'" :aria-pressed="activeFilter === filter" @click="activeFilter = filter">{{ filter }} <span class="tabular-nums text-[#8a8093]">{{ countFor(filter) }}</span></button>
      </div>
      <label class="ml-auto flex w-[min(300px,100%)] items-center rounded-sm border border-[#e6e0eb] bg-white px-[12px] py-[7px] focus-within:border-[#35004b]"><span class="sr-only">Search tickets</span><input v-model="search" class="w-full bg-transparent text-sm outline-none" placeholder="Ticket, guest or room" /></label>
    </div>

    <div class="mt-[16px] overflow-x-auto rounded-sm border border-[#e6e0eb] bg-white">
      <table class="w-full min-w-[820px] border-collapse text-left text-sm">
        <thead class="bg-[#f7f5f9] text-sm text-[#675e70]">
          <tr><th class="p-[10px_14px] font-semibold">Ticket</th><th class="p-[10px_14px] font-semibold">Guest</th><th class="p-[10px_14px] font-semibold">Bags</th><th class="p-[10px_14px] font-semibold">Where</th><th class="p-[10px_14px] font-semibold">Stored</th><th class="p-[10px_14px] font-semibold">Released</th><th class="p-[10px_14px]"><span class="sr-only">Action</span></th></tr>
        </thead>
        <tbody>
          <tr v-for="item in shown" :key="item.ticket" class="border-t border-[#e6e0eb] align-top">
            <td class="p-[10px_14px] font-bold tabular-nums">{{ item.ticket }}</td>
            <td class="p-[10px_14px]"><span class="font-semibold">{{ item.guest }}</span><span class="block text-xs text-[#8a8093]">{{ item.room ? `Room ${item.room}` : 'No room yet' }}</span><span v-if="item.note" class="block text-sm text-[#675e70]">{{ item.note }}</span></td>
            <td class="p-[10px_14px] tabular-nums">{{ item.bags }}</td>
            <td class="p-[10px_14px]">{{ item.location }}</td>
            <td class="p-[10px_14px] text-[#675e70]">{{ time(item.storedAt) }}<span class="block text-xs">{{ item.storedBy }}</span></td>
            <td class="p-[10px_14px] text-[#675e70]"><template v-if="item.status === 'Released'">{{ time(item.releasedAt) }}<span class="block text-xs">{{ item.releasedBy }}</span></template><template v-else>—</template></td>
            <td class="p-[10px_14px] text-right"><button v-if="item.status === 'Stored'" class="inline-flex min-h-[32px] items-center rounded-sm border border-[#35004b] px-[12px] text-sm font-semibold text-[#35004b] hover:bg-[#f1e9f5]" @click="release(item)">Release</button></td>
          </tr>
          <tr v-if="!shown.length"><td colspan="7" class="p-[40px_16px] text-center text-[#675e70]">No tickets here.</td></tr>
        </tbody>
      </table>
    </div>
    <p class="mt-[10px] text-xs text-[#8a8093]">The luggage log is kept in this browser only and resets when the page reloads.</p>

    <div v-if="showForm" class="fixed inset-0 z-[60] flex items-center justify-center bg-[rgb(34_24_42_/_32%)] p-[16px]" @click.self="showForm = false">
      <section class="w-[min(100%,480px)] rounded-sm border border-[#e6e0eb] bg-white p-[22px] shadow-[0_18px_55px_rgb(34_24_42/18%)]" role="dialog" aria-modal="true" aria-labelledby="store-bags-title">
        <header class="flex items-start justify-between"><h2 id="store-bags-title" class="text-xl font-bold text-[#35004b]">Store bags</h2><button class="rounded-sm p-[6px] text-[#675e70] hover:bg-[#f7f5f9]" aria-label="Close" @click="showForm = false"><X :size="18" /></button></header>
        <div class="mt-[14px] grid gap-[12px] sm:grid-cols-2">
          <label class="block text-sm font-semibold text-[#675e70] sm:col-span-2">Guest<input v-model="form.guest" :class="field" list="luggage-guests" @change="fillRoom" /><datalist id="luggage-guests"><option v-for="(item, index) in guestSuggestions" :key="index" :value="item.guest" /></datalist></label>
          <label class="block text-sm font-semibold text-[#675e70]">Room (if any)<input v-model="form.room" :class="field" /></label>
          <label class="block text-sm font-semibold text-[#675e70]">Bags<input v-model="form.bags" type="number" min="1" :class="field" /></label>
          <label class="block text-sm font-semibold text-[#675e70] sm:col-span-2">Where<select v-model="form.location" :class="field"><option v-for="location in luggageLocations" :key="location">{{ location }}</option></select></label>
          <label class="block text-sm font-semibold text-[#675e70] sm:col-span-2">Note<input v-model="form.note" :class="field" placeholder="e.g. Golf bag, collecting at 18:00" /></label>
        </div>
        <p v-if="formError" role="alert" class="mt-[12px] text-sm text-[#8f1d31]">{{ formError }}</p>
        <footer class="mt-[18px] flex justify-end gap-[8px]"><button class="min-h-[38px] rounded-sm border border-[#e6e0eb] px-[14px] text-sm hover:bg-[#f7f5f9]" @click="showForm = false">Cancel</button><button class="min-h-[38px] rounded-sm bg-[#35004b] px-[14px] text-sm font-semibold text-white hover:bg-[#4a0a66]" @click="save">Store and issue ticket</button></footer>
      </section>
    </div>
  </section>
</template>
