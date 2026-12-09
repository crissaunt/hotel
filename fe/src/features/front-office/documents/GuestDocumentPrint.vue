<script setup lang="ts">
import { currentUser } from '@/features/auth/session'
import { formatHotelDate } from '@/utils/time'
import type { GuestDocument } from './guestDocuments'

defineProps<{ document: GuestDocument | null }>()
</script>

<template>
  <!-- Hidden on screen; style.css makes it the only thing on the page when printing. -->
  <article v-if="document" class="hidden print:visible! print:[&_*]:visible! print:absolute print:inset-0 print:block! print:w-full print:p-[42px] print:bg-white print:text-[#111] print:text-xs">
    <header class="flex justify-between gap-[24px] border-b-[2px] border-b-[#111] pb-[12px] [&_h1]:text-xl [&_h1]:font-bold [&_p]:text-sm [&_p]:uppercase [&_p]:tracking-[.08em]">
      <div><h1>{{ document.hotelName }}</h1><p>{{ document.title }}</p></div>
      <div class="text-right text-xs"><p><b>No.</b> {{ document.number }}</p><p><b>Issued</b> {{ formatHotelDate(document.issuedOn, { day: 'numeric', month: 'long', year: 'numeric' }) }}</p></div>
    </header>
    <p class="m-[18px_0_10px]">To: <b>{{ document.addressee }}</b></p>
    <table class="w-full border-collapse [&_th]:border [&_th]:border-[#999] [&_th]:p-[6px_9px] [&_th]:text-left [&_th]:align-top [&_td]:border [&_td]:border-[#999] [&_td]:p-[6px_9px] [&_td]:text-left [&_td]:align-top [&_th]:w-[34%] [&_th]:bg-[#f3f3f3] [&_th]:font-semibold">
      <tbody><tr v-for="line in document.lines" :key="line.label"><th>{{ line.label }}</th><td>{{ line.value }}</td></tr></tbody>
    </table>
    <p v-for="note in document.notes" :key="note" class="mt-[10px] text-xs">{{ note }}</p>
    <section v-if="document.amendments" class="mt-[18px]">
      <h2 class="mb-[6px] text-sm font-bold uppercase tracking-[.06em]">Changes / amendments</h2>
      <table class="w-full border-collapse [&_th]:border [&_th]:border-[#999] [&_th]:bg-[#f3f3f3] [&_th]:p-[6px_9px] [&_th]:text-left [&_td]:border [&_td]:border-[#999] [&_td]:p-[6px_9px] [&_td]:align-top">
        <thead><tr><th>Change</th><th>Details</th><th>Noted by</th><th>Date</th></tr></thead>
        <tbody>
          <tr v-for="(change, index) in document.amendments" :key="index"><td>{{ change.type }}</td><td>{{ change.detail }}</td><td>{{ change.notedBy }}</td><td>{{ change.date }}</td></tr>
          <tr v-if="!document.amendments.length"><td colspan="4">No changes recorded.</td></tr>
        </tbody>
      </table>
    </section>
    <footer class="flex justify-between gap-[24px] mt-[46px] text-xs"><span>Prepared by: {{ currentUser?.name || '____________________' }}</span><span>Guest / authorized signature: ____________________</span></footer>
  </article>
</template>
