<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { apiErrorMessage } from '@/api/http'
import { DEPARTMENT_LABELS, type DepartmentCode, type TraceStatus } from '@/api/traces'
import { loadTraces, traces } from '@/features/messages/stores/traces'
import TraceForm from '@/features/messages/components/TraceForm.vue'
import TraceList from '@/features/messages/components/TraceList.vue'

/** Messages (traces) between departments. The API only returns the ones this user may see. */
const tab = ref<TraceStatus>('Open')
const department = ref<DepartmentCode | ''>('')
const loadError = ref('')
const loading = ref(traces.value.length === 0)
const items = computed(() => traces.value.filter((trace) => trace.status === tab.value && (!department.value || trace.department === department.value)))
const counts = computed(() => ({ Open: traces.value.filter((t) => t.status === 'Open').length, Done: traces.value.filter((t) => t.status === 'Done').length }))

onMounted(async () => {
  try {
    await loadTraces()
  } catch (failure) {
    loadError.value = apiErrorMessage(failure, 'Messages could not be loaded.')
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <div class="ledger space-y-7">
    <header>
      <h1 class="display text-3xl leading-tight font-semibold text-[var(--plum)]">Messages</h1>
      <p class="mt-1.5 max-w-[60ch] text-sm text-[var(--muted)]">Guest requirements passed between departments. The receiving department marks each one done.</p>
    </header>

    <section class="space-y-3">
      <h2 class="section-title">New message</h2>
      <div class="panel p-5"><TraceForm /></div>
    </section>

    <section class="space-y-4">
      <div class="flex flex-wrap items-end justify-between gap-3 border-b border-[var(--rule)]">
        <div role="tablist" aria-label="Message status" class="flex gap-1">
          <button v-for="status in (['Open', 'Done'] as const)" :key="status" role="tab" :aria-selected="tab === status" class="tab" :class="tab === status ? 'tab-on' : ''" @click="tab = status">
            {{ status }}<span class="tab-count">{{ counts[status] }}</span>
          </button>
        </div>
        <label class="mb-2 flex items-center gap-2 text-sm text-[var(--muted)]">
          Department
          <select v-model="department" class="select">
            <option value="">All</option>
            <option v-for="(label, code) in DEPARTMENT_LABELS" :key="code" :value="code">{{ label }}</option>
          </select>
        </label>
      </div>
      <p v-if="loadError" role="alert" class="text-sm text-[#9c4343]">{{ loadError }}</p>
      <div v-if="loading" role="status" aria-label="Loading messages">
        <div v-for="width in ['62%', '48%', '70%', '40%', '56%']" :key="width" class="flex flex-col gap-[7px] py-3 [&+&]:border-t [&+&]:border-[#eef0ec]" aria-hidden="true">
          <span class="sk h-[13px]" :style="{ width }" /><span class="sk h-[10px] w-[30%] opacity-70" />
        </div>
      </div>
      <TraceList v-else :items="items" show-booking />
    </section>
  </div>
</template>

<style scoped>
.ledger {
  --ink: #1e1826;
  --muted: #6e6578;
  --rule: #e6e1ea;
  --plum: #35004b;
  --plum-wash: #f3eef7;
  font-family: 'Instrument Sans', system-ui, sans-serif;
  color: var(--ink);
  font-size: 14px;
}
.display { font-family: 'Newsreader', Georgia, serif; font-variant-numeric: lining-nums tabular-nums; }
.section-title { font-size: 15px; font-weight: 600; color: var(--ink); }
.hint { font-size: 12px; color: var(--muted); }
.panel { border: 1px solid var(--rule); border-radius: 10px; background: #fff; }
.input, .select {
  height: 36px; padding: 0 10px; border: 1px solid var(--rule); border-radius: 6px;
  background: #fff; color: var(--ink); font-family: inherit; font-size: 14px;
}
.select:focus { outline: none; border-color: var(--plum); box-shadow: 0 0 0 3px var(--plum-wash); }
.tab {
  height: 40px; padding: 0 12px; display: inline-flex; align-items: center; gap: 8px;
  border-bottom: 2px solid transparent; color: var(--muted); font-weight: 500; background: none; cursor: pointer;
}
.tab:hover { color: var(--ink); }
.tab-on { color: var(--plum); border-bottom-color: var(--plum); font-weight: 600; }
.tab-count { font-size: 12px; color: var(--muted); font-variant-numeric: tabular-nums; }
.tab-on .tab-count { color: var(--plum); }
</style>
