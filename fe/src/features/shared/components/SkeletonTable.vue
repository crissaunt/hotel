<script setup lang="ts">
/** Placeholder rows for a table while its data loads. Widths vary row to row so it reads as text, not stripes. */
withDefaults(defineProps<{ rows?: number; cols?: number; header?: boolean; bordered?: boolean }>(), {
  rows: 6,
  cols: 5,
  header: true,
  bordered: true,
})
const widths = ['72%', '48%', '60%', '36%', '54%', '80%', '44%']
const width = (row: number, col: number) => widths[(row * 3 + col) % widths.length]
</script>

<template>
  <div class="overflow-hidden" :class="bordered ? 'rounded-sm border border-[#e6e0eb]' : ''" aria-hidden="true">
    <div v-if="header" class="grid gap-[12px] border-b border-[#e6e0eb] bg-[#f7f5f9] px-[14px] py-[11px]" :style="{ gridTemplateColumns: `1.6fr repeat(${cols - 1}, 1fr)` }">
      <span v-for="col in cols" :key="`h-${col}`" class="sk h-[11px] w-[55%] bg-[#e4dcea]!" />
    </div>
    <div v-for="row in rows" :key="row" class="grid items-center gap-[12px] px-[14px] py-[14px] [&+&]:border-t [&+&]:border-[#eee9f1]" :style="{ gridTemplateColumns: `1.6fr repeat(${cols - 1}, 1fr)` }">
      <div class="flex flex-col gap-[7px]">
        <span class="sk h-[13px]" :style="{ width: width(row, 0) }" />
        <span class="sk h-[10px] w-[38%] opacity-70" />
      </div>
      <span v-for="col in cols - 1" :key="col" class="sk h-[12px]" :style="{ width: width(row, col) }" />
    </div>
  </div>
</template>
