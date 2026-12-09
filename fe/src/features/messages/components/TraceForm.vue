<script setup lang="ts">
import { ref } from 'vue'
import { apiErrorMessage } from '@/api/http'
import { DEPARTMENT_LABELS, traceApi, type DepartmentCode } from '@/api/traces'
import { loadTraces } from '@/features/messages/stores/traces'

/** Sends a message (trace) to a department, optionally about one booking. */
const props = defineProps<{ reservationId?: number }>()
const emit = defineEmits<{ sent: [] }>()

const department = ref<DepartmentCode>('housekeeping')
const message = ref('')
const dueDate = ref('')
const error = ref('')
const sending = ref(false)

async function send() {
  error.value = ''
  if (!message.value.trim()) {
    error.value = 'Write the message first.'
    return
  }
  sending.value = true
  try {
    await traceApi.create({ department: department.value, message: message.value.trim(), due_date: dueDate.value || null, reservation_id: props.reservationId ?? null })
    message.value = ''
    dueDate.value = ''
    await loadTraces().catch(() => undefined)
    emit('sent')
  } catch (failure) {
    error.value = apiErrorMessage(failure, 'The message could not be sent.')
  } finally {
    sending.value = false
  }
}
</script>

<template>
  <form class="grid gap-2 sm:grid-cols-[150px_1fr_130px_auto] sm:items-end" @submit.prevent="send">
    <label class="block text-sm font-semibold text-[#675e70]">To<select v-model="department" class="mt-[6px] block h-[40px] w-full border border-[#e6e0eb] rounded-sm bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none"><option v-for="(label, code) in DEPARTMENT_LABELS" :key="code" :value="code">{{ label }}</option></select></label>
    <label class="block text-sm font-semibold text-[#675e70]">Message<input v-model="message" maxlength="1000" class="mt-[6px] block h-[40px] w-full border border-[#e6e0eb] rounded-sm bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" placeholder="e.g. Baby cot in the room before 14:00" /></label>
    <label class="block text-sm font-semibold text-[#675e70]">Due (optional)<input v-model="dueDate" type="date" class="mt-[6px] block h-[40px] w-full border border-[#e6e0eb] rounded-sm bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none" /></label>
    <button type="submit" class="inline-flex min-h-[38px] items-center justify-center gap-[6px] border border-[#35004b] rounded-sm bg-[#35004b] px-[14px] text-sm font-semibold text-white hover:bg-[#4a0a66] in-data-shell:border-[#35004b] in-data-shell:bg-[#35004b] in-data-shell:text-white in-data-shell:hover:border-[#4a0a66] in-data-shell:hover:bg-[#4a0a66]" :disabled="sending">{{ sending ? 'Sending…' : 'Send' }}</button>
    <p v-if="error" role="alert" class="text-sm text-[#8f3b3b] sm:col-span-4">{{ error }}</p>
  </form>
</template>
