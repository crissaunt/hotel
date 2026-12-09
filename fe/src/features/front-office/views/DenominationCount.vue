<script setup lang="ts">
import { computed } from 'vue'
import { peso } from '@/utils/money'
import { DENOMINATIONS, countTotal, type DenominationCounts } from '@/features/front-office/stores/cashbox'

/** Counts cash note by note: quantity of each denomination, with a running total. */
const counts = defineModel<DenominationCounts>({ required: true })
defineProps<{ expected?: number }>()
const total = computed(() => countTotal(counts.value))
</script>

<template>
  <div class="ledger">
    <div class="grid grid-cols-3 gap-x-4 gap-y-2">
      <label v-for="value in DENOMINATIONS" :key="value" class="flex items-center gap-2 text-sm">
        <span class="w-[52px] text-right tabular-nums text-[var(--muted)]">₱{{ value }}</span>
        <span class="text-[var(--muted)]">×</span>
        <input v-model.number="counts[value]" class="input h-[34px] w-[64px] px-2 tabular-nums" type="number" min="0" step="1" :aria-label="`Number of ₱${value}`" />
      </label>
    </div>
    <p class="mt-3 flex items-baseline justify-between border-t border-[var(--rule)] pt-3 text-sm">
      <span class="text-[var(--muted)]">Total counted</span>
      <span class="display text-xl font-semibold">{{ peso(total) }}</span>
    </p>
    <p v-if="expected !== undefined && Math.abs(total - expected) > 0.005" class="mt-1 text-right text-xs" :class="total < expected ? 'text-[#9c4343]' : 'text-[#8a6234]'">{{ total < expected ? 'Short' : 'Over' }} by {{ peso(Math.abs(total - expected)) }} against the {{ peso(expected) }} float</p>
  </div>
</template>

<style scoped src="./cashiering.css"></style>
