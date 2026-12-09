<script setup lang="ts">
import { ref } from 'vue'
import { apiErrorMessage } from '@/api/http'
import { DEPARTMENT_LABELS, traceApi, type ApiTrace } from '@/api/traces'
import { loadTraces } from '@/features/messages/stores/traces'
import { businessDate } from '@/features/front-office/stores/nightAudit'
import { formatHotelDate } from '@/utils/time'

/** A list of messages with a Mark done / Reopen button on each. */
defineProps<{ items: ApiTrace[]; showBooking?: boolean }>()
const emit = defineEmits<{ changed: [] }>()
const error = ref('')

function overdue(trace: ApiTrace) {
  return trace.status === 'Open' && Boolean(trace.due_date) && String(trace.due_date) < businessDate.value
}
async function toggle(trace: ApiTrace) {
  error.value = ''
  try {
    await traceApi.setStatus(trace.id, trace.status === 'Open' ? 'Done' : 'Open')
    await loadTraces()
    emit('changed')
  } catch (failure) {
    const status = (failure as { response?: { status?: number } }).response?.status
    error.value = status === 403 ? 'Only the receiving department can close this message.' : apiErrorMessage(failure, 'The message could not be updated.')
  }
}
</script>

<template>
  <div>
    <p v-if="error" role="alert" class="mb-2 rounded-sm bg-[#fbe3e3] px-3 py-2 text-sm text-[#8f3b3b]">{{ error }}</p>
    <p v-if="!items.length" class="py-6 text-center text-sm text-[#929c9d]">No messages.</p>
    <ul v-else class="divide-y divide-[#eef0ec]">
      <li v-for="trace in items" :key="trace.id" class="flex flex-wrap items-start justify-between gap-3 py-2.5">
        <div class="min-w-0 flex-1">
          <p class="text-sm text-[#3f4d53]" :class="trace.status === 'Done' ? 'line-through opacity-60' : ''">{{ trace.message }}</p>
          <p class="mt-0.5 text-xs text-[#87939a]">
            To {{ DEPARTMENT_LABELS[trace.department] }}
            <template v-if="showBooking && trace.confirmation_number"> · {{ trace.confirmation_number }}<template v-if="trace.guest"> · {{ trace.guest }}</template><template v-if="trace.room"> · Room {{ trace.room }}</template></template>
            <span v-if="trace.due_date" :class="overdue(trace) ? 'font-semibold text-[#b2423f]' : ''"> · Due {{ formatHotelDate(trace.due_date, { day: 'numeric', month: 'short' }) }}</span>
            · From {{ trace.created_by || '—' }}
            <template v-if="trace.status === 'Done'"> · Done by {{ trace.resolved_by || '—' }}</template>
          </p>
        </div>
        <button class="inline-flex items-center justify-center gap-[6px] border border-[#e6e0eb] rounded-sm bg-white px-[14px] font-medium text-[#22182a] hover:bg-[#f7f5f9] !min-h-[26px] !text-xs" @click="toggle(trace)">{{ trace.status === 'Open' ? 'Mark done' : 'Reopen' }}</button>
      </li>
    </ul>
  </div>
</template>
