<script setup lang="ts">
import { computed } from 'vue'

/** Whether the stay is guaranteed, and if so how. Yes needs a "how"; No clears every guarantee field. */
type GuaranteeHow = 'Deposit received' | 'Card pre-authorized' | 'Company account'

const props = defineProps<{
  idPrefix: string
  guarantee: GuaranteeHow | 'Not required'
  guaranteedBy: '' | 'Company' | 'Individual'
  accountNumber: string
  reference: string
  inputClass: string
}>()

const emit = defineEmits<{
  'update:guarantee': [value: GuaranteeHow | 'Not required']
  'update:guaranteedBy': [value: '' | 'Company' | 'Individual']
  'update:accountNumber': [value: string]
  'update:reference': [value: string]
}>()

const guaranteed = computed(() => props.guarantee !== 'Not required')

function chooseYes() {
  if (!guaranteed.value) emit('update:guarantee', 'Deposit received')
}

function chooseNo() {
  emit('update:guarantee', 'Not required')
  emit('update:guaranteedBy', '')
  emit('update:accountNumber', '')
  emit('update:reference', '')
}
</script>

<template>
  <fieldset class="block min-w-0 sm:col-span-2">
    <legend class="mb-[6px] block text-sm font-semibold text-[#675e70]">Guaranteed</legend>
    <div class="flex gap-5 text-sm text-[#22182a]">
      <label class="flex items-center gap-2"><input :id="`${idPrefix}-yes`" type="radio" :name="`${idPrefix}-guaranteed`" :checked="guaranteed" @change="chooseYes" /> Yes</label>
      <label class="flex items-center gap-2"><input :id="`${idPrefix}-no`" type="radio" :name="`${idPrefix}-guaranteed`" :checked="!guaranteed" @change="chooseNo" /> No</label>
    </div>
  </fieldset>
  <template v-if="guaranteed">
    <label class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">How is it guaranteed?</span>
      <select :id="`${idPrefix}-how`" :value="guarantee" :class="inputClass" @change="emit('update:guarantee', ($event.target as HTMLSelectElement).value as GuaranteeHow)">
        <option value="Deposit received">Deposit received</option>
        <option value="Card pre-authorized">Card pre-authorized</option>
        <option value="Company account">Company account</option>
      </select>
    </label>
    <label class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Guaranteed by</span>
      <select :id="`${idPrefix}-by`" :value="guaranteedBy" :class="inputClass" @change="emit('update:guaranteedBy', ($event.target as HTMLSelectElement).value as '' | 'Company' | 'Individual')">
        <option value="">Not set</option>
        <option>Company</option>
        <option>Individual</option>
      </select>
    </label>
    <label class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Account number</span>
      <input :id="`${idPrefix}-account`" :value="accountNumber" :class="inputClass" @input="emit('update:accountNumber', ($event.target as HTMLInputElement).value)" />
    </label>
    <label class="block min-w-0"><span class="mb-[6px] block text-sm font-semibold text-[#675e70]">Reference</span>
      <input :id="`${idPrefix}-reference`" :value="reference" :class="inputClass" @input="emit('update:reference', ($event.target as HTMLInputElement).value)" />
    </label>
  </template>
</template>
