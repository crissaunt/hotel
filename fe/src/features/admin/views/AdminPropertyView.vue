<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { api } from '@/api/frontOffice'
import type { ApiProperty } from '@/api/types'

type Form = Omit<ApiProperty, 'business_date' | 'vat_rate'> & { vat_rate: string }

const form = reactive<Form>({
  name: '', currency: 'PHP', vat_rate: '0.12', cancellation_deadline_hours: 24,
  city_ledger_payment_days: 30, check_in_time: '14:00', check_out_time: '12:00',
})
const businessDate = ref('')
const loading = ref(true)
const saving = ref(false)
const message = ref('')
const error = ref('')

function fill(property: ApiProperty) {
  Object.assign(form, { ...property, vat_rate: String(Number(property.vat_rate)) })
  businessDate.value = property.business_date
}

onMounted(async () => {
  try {
    fill(await api.property())
  } catch {
    error.value = 'The property details could not be loaded. Refresh and try again.'
  } finally {
    loading.value = false
  }
})

async function save() {
  error.value = ''
  message.value = ''
  saving.value = true
  try {
    fill(await api.updateProperty({
      name: form.name.trim(),
      currency: form.currency.trim().toUpperCase(),
      vat_rate: String(Number(form.vat_rate)),
      cancellation_deadline_hours: Number(form.cancellation_deadline_hours),
      city_ledger_payment_days: Number(form.city_ledger_payment_days),
      check_in_time: form.check_in_time,
      check_out_time: form.check_out_time,
    }))
    message.value = 'Property details saved.'
  } catch {
    error.value = 'Could not save. Check the highlighted values and try again.'
  } finally {
    saving.value = false
  }
}

const inputClass = 'block h-[42px] w-full rounded-[6px] border border-[#d9d2de] bg-white px-[12px] text-sm text-[#1f1726] focus:border-[#35004b] focus:outline-none'
const labelClass = 'mb-[6px] block text-sm font-medium text-[#4a4155]'
</script>

<template>
  <section class="mx-auto max-w-[760px] p-6">
    <h1 class="font-serif text-2xl font-normal text-[#1f1726]">Property</h1>
    <p class="mt-1 text-sm text-[#6b6274]">The hotel's name, currency, tax and standard times. Business date moves only when night audit closes the day.</p>

    <p v-if="loading" class="mt-6 text-sm text-[#6b6274]">Loading…</p>

    <form v-else class="mt-6 grid gap-5 rounded-[10px] border border-[#ebe6ef] bg-white p-6 sm:grid-cols-2" @submit.prevent="save">
      <label class="block sm:col-span-2">
        <span :class="labelClass">Hotel name *</span>
        <input v-model="form.name" required maxlength="150" :class="inputClass" />
      </label>
      <label class="block">
        <span :class="labelClass">Currency (3 letters) *</span>
        <input v-model="form.currency" required maxlength="3" minlength="3" :class="inputClass" />
      </label>
      <label class="block">
        <span :class="labelClass">VAT rate (0.12 = 12%) *</span>
        <input v-model="form.vat_rate" required type="number" step="0.0001" min="0" max="1" :class="inputClass" />
      </label>
      <label class="block">
        <span :class="labelClass">Check-in time *</span>
        <input v-model="form.check_in_time" required type="time" :class="inputClass" />
      </label>
      <label class="block">
        <span :class="labelClass">Check-out time *</span>
        <input v-model="form.check_out_time" required type="time" :class="inputClass" />
      </label>
      <label class="block">
        <span :class="labelClass">Cancellation deadline (hours) *</span>
        <input v-model.number="form.cancellation_deadline_hours" required type="number" min="0" max="8760" :class="inputClass" />
      </label>
      <label class="block">
        <span :class="labelClass">City ledger payment days *</span>
        <input v-model.number="form.city_ledger_payment_days" required type="number" min="0" max="365" :class="inputClass" />
      </label>
      <p class="text-sm text-[#6b6274] sm:col-span-2">Current business date: <strong>{{ businessDate }}</strong></p>

      <div class="flex items-center gap-4 sm:col-span-2">
        <button type="submit" :disabled="saving" class="rounded-sm bg-[var(--plum)] px-[16px] py-[9px] text-sm font-semibold text-white hover:bg-[#4a0a66] disabled:opacity-60">{{ saving ? 'Saving…' : 'Save' }}</button>
        <p v-if="message" class="text-sm text-[#1d6e78]">{{ message }}</p>
        <p v-if="error" class="text-sm text-[#a8323a]">{{ error }}</p>
      </div>
    </form>
  </section>
</template>
