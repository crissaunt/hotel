<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { Check, Plus, Search, Trash2, X } from '@lucide/vue'
import { adminModules, adminRecords, deleteAdminRecord, loadAdminRecords, saveAdminRecord, type AdminField, type AdminRecord, type RecordKey } from '@/features/admin/adminData'
import { apiErrorMessage } from '@/api/http'
import { formatHotelDate } from '@/utils/time'

const route = useRoute()
const recordKey = computed(() => String(route.meta.recordKey || 'rooms') as RecordKey)
const moduleInfo = computed(() => adminModules[recordKey.value])
const records = computed(() => adminRecords[recordKey.value] || [])
const search = ref('')
const statusFilter = ref('All records')
const modalOpen = ref(false)
const editingIndex = ref<number | null>(null)
const form = ref<AdminRecord>({})
const notice = ref('')
const formError = ref('')

const statuses = computed(() => ['All records', ...new Set(records.value.map((record) => record.status).filter((status): status is string => Boolean(status)))])
const filteredRecords = computed(() => records.value.map((record, index) => ({ record, index })).filter(({ record }) => {
  const query = search.value.trim().toLowerCase()
  const matchesSearch = !query || moduleInfo.value.searchKeys.some((key) => (record[key] || '').toLowerCase().includes(query))
  const matchesStatus = statusFilter.value === 'All records' || record.status === statusFilter.value
  return matchesSearch && matchesStatus
}))

const loading = ref(false)
const loadError = ref('')
const saving = ref(false)
const deleteTarget = ref<AdminRecord | null>(null)

// Lists that other forms pick from (room types for rooms and rates, rate types for rates) are loaded with the page.
async function load() {
  loading.value = true
  loadError.value = ''
  const lookups = [...new Set(moduleInfo.value.fields.map((field) => field.optionsFrom).filter((key): key is RecordKey => Boolean(key)))]
  try {
    await Promise.all([recordKey.value, ...lookups].map((key) => loadAdminRecords(key)))
  } catch (error) {
    loadError.value = apiErrorMessage(error, 'The list could not be loaded.')
  } finally {
    loading.value = false
  }
}
watch(recordKey, () => { search.value = ''; statusFilter.value = 'All records'; modalOpen.value = false; notice.value = ''; void load() }, { immediate: true })

function optionsFor(field: AdminField) {
  if (field.optionsFrom) return adminRecords[field.optionsFrom].map((record) => record.name || '').filter(Boolean)
  return field.options || []
}

// Multi-select fields store their picks as comma-separated codes, e.g. "CBF, WIFI", and show each option's name.
const openMultiField = ref('')
watch(modalOpen, () => { openMultiField.value = '' })
function multiOptionsFor(field: AdminField) {
  if (!field.optionsFrom) return []
  return adminRecords[field.optionsFrom]
    .filter((record) => record.code)
    .map((record) => ({ value: String(record.code), label: String(record.name || record.code) }))
}
// A grouped column is blank on every row after the first in its run, so each room type reads once.
function isRepeatedGroup(rowIndex: number, key: string) {
  const groupKey = moduleInfo.value.groupBy
  if (!groupKey || key !== groupKey || rowIndex === 0) return false
  return filteredRecords.value[rowIndex - 1]?.record[groupKey] === filteredRecords.value[rowIndex]?.record[groupKey]
}
function selectedValues(key: string) {
  return String(form.value[key] || '').split(',').map((code) => code.trim().toUpperCase()).filter(Boolean)
}
function toggleValue(key: string, value: string, checked: boolean) {
  const others = selectedValues(key).filter((code) => code !== value)
  form.value[key] = (checked ? [...others, value] : others).join(', ')
}
function selectedLabel(field: AdminField) {
  const chosen = multiOptionsFor(field).filter((option) => selectedValues(field.key).includes(option.value)).map((option) => option.label)
  return chosen.length ? chosen.join(', ') : `Select ${field.label.toLowerCase()}`
}
function columnLabel(key: string) {
  return moduleInfo.value.columnLabels?.[key] || moduleInfo.value.fields.find((field) => field.key === key)?.label || key
}

function openCreate() {
  notice.value = ''
  formError.value = ''
  editingIndex.value = null
  form.value = Object.fromEntries(moduleInfo.value.fields.map((field) => [field.key, field.type === 'select' && !field.placeholder ? optionsFor(field)[0] || '' : '']))
  modalOpen.value = true
}
function openEdit(index: number) {
  notice.value = ''
  formError.value = ''
  editingIndex.value = index
  form.value = { ...records.value[index] }
  modalOpen.value = true
}
async function saveRecord() {
  const missing = moduleInfo.value.fields.find((field) => field.required && !String(form.value[field.key] ?? '').trim())
  if (missing) { formError.value = `${missing.label} is required.`; return }
  const adding = editingIndex.value === null
  saving.value = true
  try {
    await saveAdminRecord(recordKey.value, { ...form.value })
  } catch (error) {
    formError.value = apiErrorMessage(error, `The ${moduleInfo.value.singular} could not be saved.`)
    return
  } finally {
    saving.value = false
  }
  notice.value = `${moduleInfo.value.singular[0]!.toUpperCase()}${moduleInfo.value.singular.slice(1)} ${adding ? 'added' : 'updated'}.`
  formError.value = ''
  modalOpen.value = false
  editingIndex.value = null
}
async function confirmRemove() {
  const record = deleteTarget.value
  if (!record) return
  try {
    await deleteAdminRecord(recordKey.value, record)
    notice.value = `${moduleInfo.value.singular[0]!.toUpperCase()}${moduleInfo.value.singular.slice(1)} deleted.`
  } catch (error) {
    loadError.value = apiErrorMessage(error, `The ${moduleInfo.value.singular} could not be deleted.`)
  }
  deleteTarget.value = null
}
function statusTone(status: string) {
  const value = status.toLowerCase()
  if (['ready', 'active', 'confirmed', 'on duty', 'published', 'available'].includes(value)) return 'bg-[#eaf4ec] text-[#537b5c]'
  if (['occupied', 'in house', 'pending', 'draft', 'needs cleaning', 'seasonal'].includes(value)) return 'bg-[#faf2df] text-[#997b3d]'
  if (['inactive', 'cancelled', 'off duty', 'archived', 'out of service', 'leave'].includes(value)) return 'bg-[#f0f1ef] text-[#87918f]'
  return 'bg-[#f0edf4] text-[#766286]'
}
function cellValue(key: string, value: string) {
  if (key === 'amount') return `₱${Number(value || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`
  if (['arrival', 'departure', 'from', 'to'].includes(key) && value) return formatHotelDate(String(value), { day: 'numeric', month: 'short', year: 'numeric' })
  return value || '—'
}
</script>

<template>
  <section>
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
      <div><p class="text-sm leading-[1.4] font-medium text-[#675e70]">Admin portal · Front office</p><h1 class="mt-2 font-serif text-3xl tracking-[-.035em] text-[#293740] sm:text-4xl">{{ moduleInfo.title }}</h1><p class="mt-2 max-w-[600px] text-xs leading-5 text-[#7b888c]">{{ moduleInfo.description }}</p></div>
      <button class="inline-flex min-h-[34px] items-center justify-center gap-[7px] border border-[#6f5288] rounded-[4px] bg-[#71558a] p-[0_12px] text-white text-xs font-semibold transition-[background] duration-140 ease-[ease] hover:bg-[#5d4375] in-data-shell:border-[#35004b] in-data-shell:bg-[#35004b] in-data-shell:text-white in-data-shell:hover:border-[#4a0a66] in-data-shell:hover:bg-[#4a0a66] self-start sm:self-auto" v-if="moduleInfo.canAdd !== false" @click="openCreate"><Plus :size="14" /> Add {{ moduleInfo.singular }}</button>
    </div>

    <p v-if="notice" class="mt-5 flex items-center gap-2 rounded border border-[#dce9df] bg-[#f4faf5] px-3 py-2 text-xs text-[#587a61]"><Check :size="13" /> {{ notice }}<button class="ml-auto p-1 text-[#82968a] hover:text-[#42694f]" aria-label="Dismiss message" @click="notice = ''"><X :size="13" /></button></p>

    <p v-if="loadError" class="mt-5 flex items-center gap-2 rounded border border-[#f0d4d4] bg-[#fdf3f3] px-3 py-2 text-xs text-[#a25454]" role="alert">{{ loadError }}<button class="ml-auto p-1" aria-label="Dismiss message" @click="loadError = ''"><X :size="13" /></button></p>

    <div class="mt-6 overflow-hidden rounded-md border border-[#e6e9e4] bg-white">
      <div class="flex flex-col gap-3 border-b border-[#eceee9] px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5">
        <div><h2 class="text-xs font-semibold text-[#435159]">{{ moduleInfo.title }} list</h2><p class="mt-0.5 text-xs text-[#929c9d]">{{ filteredRecords.length }} of {{ records.length }} records</p></div>
        <div class="flex flex-col gap-2 xs:flex-row">
          <label class="flex min-h-[31px] min-w-[205px] items-center gap-[7px] border border-[#e5e8e3] rounded-[4px] p-[0_8px] text-[#919c9a] [&_input]:w-full [&_input]:border-0 [&_input]:bg-transparent [&_input]:outline-0 [&_input]:text-[#46545a] [&_input]:text-xs [&_input::placeholder]:text-[#a0a9a7]"><Search :size="13" /><input v-model="search" :aria-label="`Search ${moduleInfo.title.toLowerCase()}`" :placeholder="`Search ${moduleInfo.title.toLowerCase()}`" /></label>
          <select v-model="statusFilter" class="min-h-[31px] min-w-[115px] border border-[#e5e8e3] rounded-[4px] bg-white p-[0_8px] text-[#6d7a7d] text-xs" aria-label="Filter by status"><option v-for="status in statuses" :key="status">{{ status }}</option></select>
        </div>
      </div>

      <div class="overflow-x-auto">
        <table class="w-full min-w-[700px] border-collapse text-left">
          <thead><tr class="bg-[#fafbf9] text-xs uppercase tracking-[.08em] text-[#8f9999]">
            <th v-for="key in moduleInfo.columns" :key="key" class="px-4 py-2.5 font-semibold first:pl-5">{{ columnLabel(key) }}</th><th class="w-[86px] px-3 py-2.5 text-right font-semibold">Actions</th>
          </tr></thead>
          <tbody>
            <tr v-for="(item, rowIndex) in filteredRecords" :key="`${recordKey}-${item.record.id}`" class="border-t border-[#eef0ec] transition-colors hover:bg-[#fcfcfb]">
              <td v-for="(key, columnIndex) in moduleInfo.columns" :key="key" class="max-w-[260px] px-4 py-3 text-xs text-[#68767b] first:pl-5" :class="columnIndex === 0 ? 'font-medium text-[#435159]' : ''">
                <template v-if="!isRepeatedGroup(rowIndex, key)">
                <span v-if="key === 'status'" class="inline-flex min-h-[19px] items-center rounded-[99px] p-[0_7px] text-xs whitespace-nowrap" :class="statusTone(item.record[key] || '')">{{ item.record[key] || '—' }}</span>
                <span v-else class="block truncate" :title="item.record[key]">{{ cellValue(key, item.record[key] || '') }}</span>
                </template>
              </td>
              <td class="px-3 py-2"><div class="flex justify-end gap-1"><button class="min-h-[25px] rounded-[3px] p-[0_6px] text-[#76598e] text-xs hover:bg-[#f5eff8]" :aria-label="`Edit ${moduleInfo.singular}`" @click="openEdit(item.index)">Edit</button><button v-if="moduleInfo.canDelete !== false" class="inline-flex w-[25px] h-[25px] items-center justify-center rounded-[3px] text-[#9a8584] hover:bg-[#fbefee] hover:text-[#a25454]" :aria-label="`Remove ${moduleInfo.singular}`" @click="deleteTarget = item.record; loadError = ''"><Trash2 :size="13" /></button></div></td>
            </tr>
            <tr v-if="!filteredRecords.length"><td :colspan="moduleInfo.columns.length + 1" class="px-4 py-12 text-center text-xs text-[#929c9d]">{{ loading ? 'Loading…' : records.length ? 'No matching records. Adjust the search or add a ' + moduleInfo.singular + '.' : 'Nothing here yet. Add the first ' + moduleInfo.singular + '.' }}</td></tr>
          </tbody>
        </table>
      </div>
      <footer class="flex flex-wrap items-center justify-between gap-2 border-t border-[#eceee9] bg-[#fcfcfb] px-4 py-3 text-xs text-[#9aa3a2] sm:px-5"><span>Saved in the hotel database</span><span>Showing {{ filteredRecords.length }} records</span></footer>
    </div>

    <div v-if="deleteTarget" class="fixed inset-0 z-[70] flex items-center justify-center bg-[#1b2024]/40 p-4" @click.self="deleteTarget = null">
      <section class="w-full max-w-[420px] rounded-lg border border-[#e4e7e1] bg-[#fffdfb] p-5 shadow-2xl" role="dialog" aria-modal="true" :aria-label="`Delete ${moduleInfo.singular}`">
        <h2 class="text-sm font-semibold text-[#39484e]">Delete this {{ moduleInfo.singular }}?</h2>
        <p class="mt-2 text-xs leading-5 text-[#6f7d81]">{{ deleteTarget[moduleInfo.columns[0]!] }} will be removed from the hotel database. This cannot be undone.</p>
        <div class="mt-5 flex justify-end gap-2"><button class="inline-flex min-h-[33px] items-center justify-center border border-[#e1e5df] rounded-[4px] bg-white p-[0_12px] text-[#667479] text-xs hover:bg-[#f7f8f5]" @click="deleteTarget = null">Cancel</button><button class="inline-flex min-h-[34px] items-center justify-center gap-[7px] border border-[#6f5288] rounded-[4px] p-[0_12px] text-white text-xs font-semibold transition-[background] duration-140 ease-[ease] hover:bg-[#5d4375] in-data-shell:border-[#35004b] in-data-shell:bg-[#35004b] in-data-shell:text-white in-data-shell:hover:border-[#4a0a66] in-data-shell:hover:bg-[#4a0a66] !bg-[#a25454]" @click="confirmRemove"><Trash2 :size="13" /> Delete</button></div>
      </section>
    </div>

    <div v-if="modalOpen" class="fixed inset-0 z-[70] flex items-center justify-center overflow-y-auto bg-[#1b2024]/40 p-4" @click.self="modalOpen = false">
      <section class="my-auto w-full max-w-[560px] overflow-hidden rounded-lg border border-[#e4e7e1] bg-[#fffdfb] shadow-2xl" role="dialog" aria-modal="true" :aria-label="`${editingIndex === null ? 'Add' : 'Edit'} ${moduleInfo.singular}`">
        <header class="flex items-start justify-between border-b border-[#eceee9] px-5 py-4"><div><p class="text-sm leading-[1.4] font-medium text-[#675e70]">{{ editingIndex === null ? 'New record' : 'Edit record' }}</p><h2 class="mt-1 text-base font-semibold text-[#39484e]">{{ editingIndex === null ? 'Add' : 'Update' }} {{ moduleInfo.singular }}</h2></div><button class="rounded p-1 text-[#849092] hover:bg-[#f1f2ef]" aria-label="Close form" @click="modalOpen = false"><X :size="16" /></button></header>
        <form class="p-5" @submit.prevent="saveRecord">
          <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <label v-for="field in moduleInfo.fields" :key="field.key" class="block" :class="field.key === 'summary' || field.key === 'preference' ? 'sm:col-span-2' : ''"><span class="mb-1.5 block text-xs font-medium text-[#6f7d81]">{{ field.label }}<span v-if="field.required" class="text-[#a85d60]"> *</span></span>
              <div v-if="field.type === 'multiselect'" class="relative">
                <button type="button" class="flex min-h-[34px] w-full items-center justify-between gap-2 border border-[#e2e6e0] rounded-[4px] bg-white p-[0_9px] text-left text-[#46545a] text-xs focus:border-[#bca7ce] focus:outline-2 focus:outline-[rgb(129_85_189_/_12%)]" :aria-expanded="openMultiField === field.key" @click="openMultiField = openMultiField === field.key ? '' : field.key"><span class="truncate">{{ selectedLabel(field) }}</span><span aria-hidden="true">▾</span></button>
                <div v-if="openMultiField === field.key" class="absolute z-10 mt-1 max-h-[220px] w-full overflow-y-auto rounded-[4px] border border-[#e2e6e0] bg-white p-1 shadow-lg">
                  <p v-if="!multiOptionsFor(field).length" class="p-2 text-xs text-[#748187]">None yet. Add them under Rate inclusions.</p>
                  <label v-for="option in multiOptionsFor(field)" :key="option.value" class="flex items-center gap-2 rounded px-2 py-1.5 text-xs text-[#46545a] hover:bg-[#f7f4fa]"><input type="checkbox" :checked="selectedValues(field.key).includes(option.value)" @change="toggleValue(field.key, option.value, ($event.target as HTMLInputElement).checked)" />{{ option.label }} <span class="text-[#8a949a]">{{ option.value }}</span></label>
                </div>
              </div>
              <select v-else-if="field.type === 'select'" v-model="form[field.key]" class="block w-full min-h-[34px] border border-[#e2e6e0] rounded-[4px] bg-white p-[0_9px] text-[#46545a] text-xs focus:border-[#bca7ce] focus:outline-2 focus:outline-[rgb(129_85_189_/_12%)]" :required="field.required"><option v-if="field.placeholder" value="" disabled>{{ field.placeholder }}</option><option v-for="option in optionsFor(field)" :key="option">{{ option }}</option></select>
              <input v-else v-model="form[field.key]" class="block w-full min-h-[34px] border border-[#e2e6e0] rounded-[4px] bg-white p-[0_9px] text-[#46545a] text-xs focus:border-[#bca7ce] focus:outline-2 focus:outline-[rgb(129_85_189_/_12%)]" :type="field.type || 'text'" :autocomplete="field.type === 'password' ? 'new-password' : undefined" :placeholder="field.placeholder || `Enter ${field.label.toLowerCase()}`" :required="field.required" :min="field.type === 'number' ? 0 : undefined" :step="field.type === 'number' ? '0.01' : undefined" />
            </label>
          </div>
          <p v-if="formError" class="mt-3 text-xs text-[#a25454]">{{ formError }}</p>
          <div class="mt-5 flex justify-end gap-2 border-t border-[#eceee9] pt-4"><button type="button" class="inline-flex min-h-[33px] items-center justify-center border border-[#e1e5df] rounded-[4px] bg-white p-[0_12px] text-[#667479] text-xs hover:bg-[#f7f8f5]" @click="modalOpen = false">Cancel</button><button type="submit" class="inline-flex min-h-[34px] items-center justify-center gap-[7px] border border-[#6f5288] rounded-[4px] bg-[#71558a] p-[0_12px] text-white text-xs font-semibold transition-[background] duration-140 ease-[ease] hover:bg-[#5d4375] in-data-shell:border-[#35004b] in-data-shell:bg-[#35004b] in-data-shell:text-white in-data-shell:hover:border-[#4a0a66] in-data-shell:hover:bg-[#4a0a66]" :disabled="saving"><Check :size="13" /> {{ saving ? 'Saving…' : `Save ${moduleInfo.singular}` }}</button></div>
        </form>
      </section>
    </div>
  </section>
</template>
