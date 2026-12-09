<script setup lang="ts">
import { computed, onMounted } from 'vue'
import { loadTraces, traces } from '@/features/messages/stores/traces'
import TraceForm from './TraceForm.vue'
import TraceList from './TraceList.vue'

/** Messages to other departments about one booking (TESDA PC 4.1 / 4.2). */
const props = defineProps<{ reservationId: number }>()
const items = computed(() => traces.value.filter((trace) => trace.reservation_id === props.reservationId))
onMounted(() => { void loadTraces().catch(() => undefined) })
</script>

<template>
  <section class="rounded-sm border border-[#e8e0ef] bg-[#fcf9ff] p-3">
    <h3 class="text-sm font-semibold text-[#513774]">Messages to departments</h3>
    <p class="mt-0.5 text-xs text-[#8b8394]">Tell housekeeping, the restaurant or the cashier what this guest needs, and check it's done before arrival.</p>
    <div class="mt-2"><TraceList :items="items" /></div>
    <div class="mt-2 border-t border-[#eee5f5] pt-2"><TraceForm :reservation-id="reservationId" /></div>
  </section>
</template>
