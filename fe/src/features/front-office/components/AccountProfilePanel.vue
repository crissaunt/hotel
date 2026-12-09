<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { Building2, Check, LoaderCircle, Pencil, Plane, X } from '@lucide/vue'
import { RouterLink } from 'vue-router'
import { api } from '@/api/frontOffice'
import { apiErrorMessage } from '@/api/http'
import { ACCOUNT_TYPES, type ApiCompany } from '@/api/types'
import { can } from '@/features/auth/session'
import { staysForAccount } from '@/features/front-office/guestDirectory'
import { reservations, type Reservation } from '@/features/front-office/stores/reservations'
import { peso } from '@/utils/money'
import { formatHotelDate } from '@/utils/time'

/** A company or travel agency account: billing details, commission, and every booking billed to or made through it. */
const props = defineProps<{ account: ApiCompany }>()
const emit = defineEmits<{ close: []; changed: [account: ApiCompany] }>()

const isAgency = computed(() => props.account.account_type === 'Travel agency')
const stays = computed(() => staysForAccount(reservations.value, props.account.id, props.account.name))
const revenue = computed(() => stays.value.filter((stay) => stay.status === 'Checked out').reduce((sum, stay) => sum + stayTotal(stay), 0))
const commission = computed(() => Math.round(revenue.value * (Number(props.account.commission_rate) || 0)) / 100)
function stayTotal(stay: Reservation) {
  if (stay.totalAmount !== undefined) return stay.totalAmount
  const nights = Math.max(1, Math.round((new Date(`${stay.checkOut}T12:00:00`).getTime() - new Date(`${stay.checkIn}T12:00:00`).getTime()) / 86400000))
  return stay.rate * nights + stay.otherCharges
}
const date = (value: string) => formatHotelDate(value, { day: 'numeric', month: 'short', year: 'numeric' })

const editing = ref(false)
const error = ref('')
const notice = ref('')
const saving = ref(false)
function draftFrom(account: ApiCompany) {
  return {
    name: account.name, account_type: account.account_type || 'Company', registration_number: account.registration_number || '', iata_number: account.iata_number || '',
    commission_rate: account.commission_rate ? Number(account.commission_rate) : ('' as number | ''), email: account.email || '', phone: account.phone || '',
    billing_contact: account.billing_contact || '', billing_address: account.billing_address || '', notes: account.notes || '', is_active: account.is_active,
  }
}
const draft = ref(draftFrom(props.account))
watch(() => props.account.id, () => { editing.value = false; error.value = ''; notice.value = '' })
function startEdit() {
  draft.value = draftFrom(props.account)
  editing.value = true
}
async function saveAccount() {
  const value = draft.value
  if (!value.name.trim()) return void (error.value = 'Enter the account name.')
  if (value.email.trim() && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value.email.trim())) return void (error.value = 'Enter a valid email address.')
  saving.value = true
  error.value = ''
  try {
    const updated = await api.updateCompany(props.account.id, {
      ...Object.fromEntries(Object.entries(value).map(([key, field]) => [key, typeof field === 'string' ? field.trim() || null : field])),
      name: value.name.trim(),
      commission_rate: value.account_type === 'Travel agency' && value.commission_rate !== '' ? String(value.commission_rate) : null,
      iata_number: value.account_type === 'Travel agency' ? value.iata_number.trim() || null : null,
    } as Partial<ApiCompany>)
    editing.value = false
    notice.value = 'Account saved.'
    emit('changed', updated)
  } catch (failure) {
    error.value = apiErrorMessage(failure, 'The account could not be saved.')
  } finally {
    saving.value = false
  }
}
const field = 'mt-[6px] block h-[38px] w-full rounded-sm border border-(--line) bg-white px-[10px] text-sm font-normal text-(--ink) focus:border-(--plum) focus:shadow-[0_0_0_3px_var(--plum-soft)] focus:outline-none'
</script>

<template>
  <section class="flex max-h-[calc(100vh-32px)] w-[min(100%,760px)] flex-col overflow-hidden rounded-[10px] border border-(--line) bg-white shadow-[0_24px_70px_rgb(35_25_45/24%)]" role="dialog" aria-modal="true" aria-labelledby="account-profile-title">
    <header class="flex items-start gap-3 bg-[#2a2032] px-5 py-4 text-white">
      <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-[#bea3dc] text-[#30243e]"><Plane v-if="isAgency" :size="17" /><Building2 v-else :size="17" /></span>
      <div class="min-w-0 flex-1">
        <p class="text-xs tracking-[0.14em] text-white/60 uppercase">{{ account.account_type || 'Company' }} account<template v-if="!account.is_active"> · inactive</template></p>
        <h2 id="account-profile-title" class="mt-1 font-serif text-2xl">{{ account.name }}</h2>
        <p class="mt-1 text-sm text-white/70">{{ stays.length }} booking{{ stays.length === 1 ? '' : 's' }} · {{ peso(revenue) }} from completed stays<template v-if="isAgency && account.commission_rate"> · {{ Number(account.commission_rate) }}% commission ≈ {{ peso(commission) }}</template></p>
      </div>
      <button type="button" class="rounded-sm p-1.5 text-white/70 hover:bg-white/10" aria-label="Close account" @click="emit('close')"><X :size="17" /></button>
    </header>

    <div class="min-h-0 flex-1 space-y-4 overflow-y-auto p-5 text-sm">
      <p v-if="notice" role="status" class="flex items-center gap-2 rounded-sm bg-[#e6f3ec] px-3 py-2 text-[#17603f]"><Check :size="15" aria-hidden="true" />{{ notice }}</p>
      <p v-if="error" role="alert" class="rounded-sm bg-[#fbe7ea] px-3 py-2 text-[#8f1d31]">{{ error }}</p>

      <section v-if="!editing" class="rounded-sm border border-(--line) p-3">
        <div class="flex items-center justify-between"><h3 class="font-semibold">Account details</h3><button v-if="can('manage-guests')" type="button" class="inline-flex items-center gap-1 font-semibold text-(--plum) hover:underline" @click="startEdit"><Pencil :size="13" aria-hidden="true" /> Edit account</button></div>
        <dl class="mt-2 grid grid-cols-[140px_1fr] gap-x-3 gap-y-1.5 [&_dt]:text-(--muted) [&_dd]:min-w-0 [&_dd]:break-words">
          <dt>Registration / TIN</dt><dd>{{ account.registration_number || '—' }}</dd>
          <template v-if="isAgency"><dt>IATA number</dt><dd>{{ account.iata_number || '—' }}</dd><dt>Commission</dt><dd>{{ account.commission_rate ? `${Number(account.commission_rate)}%` : 'None agreed' }}</dd></template>
          <dt>Billing contact</dt><dd>{{ account.billing_contact || '—' }}</dd>
          <dt>Email</dt><dd>{{ account.email || '—' }}</dd>
          <dt>Phone</dt><dd>{{ account.phone || '—' }}</dd>
          <dt>Billing address</dt><dd>{{ account.billing_address || '—' }}</dd>
          <dt>Notes</dt><dd class="whitespace-pre-line">{{ account.notes || '—' }}</dd>
        </dl>
      </section>

      <form v-else class="grid gap-3 rounded-sm border border-(--plum)/30 bg-[#fcfafd] p-3 sm:grid-cols-2" @submit.prevent="saveAccount">
        <label class="block font-semibold text-(--muted) sm:col-span-2">Name<input v-model="draft.name" :class="field" /></label>
        <label class="block font-semibold text-(--muted)">Account type<select v-model="draft.account_type" :class="field"><option v-for="type in ACCOUNT_TYPES" :key="type">{{ type }}</option></select></label>
        <label class="block font-semibold text-(--muted)">Registration / TIN<input v-model="draft.registration_number" :class="field" /></label>
        <template v-if="draft.account_type === 'Travel agency'">
          <label class="block font-semibold text-(--muted)">IATA number<input v-model="draft.iata_number" maxlength="20" :class="field" /></label>
          <label class="block font-semibold text-(--muted)">Commission (%)<input v-model.number="draft.commission_rate" type="number" min="0" max="50" step="0.5" :class="field" /></label>
        </template>
        <label class="block font-semibold text-(--muted)">Billing contact<input v-model="draft.billing_contact" :class="field" /></label>
        <label class="block font-semibold text-(--muted)">Phone<input v-model="draft.phone" type="tel" :class="field" /></label>
        <label class="block font-semibold text-(--muted) sm:col-span-2">Email<input v-model="draft.email" type="email" :class="field" /></label>
        <label class="block font-semibold text-(--muted) sm:col-span-2">Billing address<input v-model="draft.billing_address" :class="field" /></label>
        <label class="block font-semibold text-(--muted) sm:col-span-2">Notes<textarea v-model="draft.notes" rows="2" maxlength="2000" class="mt-[6px] block w-full rounded-sm border border-(--line) bg-white px-[10px] py-2 text-sm font-normal text-(--ink) focus:border-(--plum) focus:outline-none" /></label>
        <label class="flex items-center gap-2 font-semibold text-(--muted) sm:col-span-2"><input v-model="draft.is_active" type="checkbox" class="accent-(--plum)" /> Active (can be chosen on new bookings)</label>
        <div class="flex justify-end gap-2 sm:col-span-2"><button type="button" class="h-[38px] rounded-sm border border-(--line) bg-white px-4 hover:bg-(--canvas)" @click="editing = false; error = ''">Cancel</button><button type="submit" class="inline-flex h-[38px] items-center gap-1.5 rounded-sm bg-(--plum) px-4 font-semibold text-white hover:bg-[#4a0a66] disabled:opacity-60" :disabled="saving"><LoaderCircle v-if="saving" :size="14" class="animate-spin" /><Check v-else :size="14" /> Save account</button></div>
      </form>

      <section class="rounded-sm border border-(--line) p-3">
        <div class="flex items-center justify-between"><h3 class="font-semibold">Bookings</h3><RouterLink v-if="!isAgency && can('manage-city-ledger')" to="/invoices" class="text-sm font-semibold text-(--plum) hover:underline">Open city ledger</RouterLink></div>
        <div v-if="stays.length" class="mt-2 overflow-x-auto">
          <table class="w-full min-w-[520px] border-collapse text-left [&_td]:border-t [&_td]:border-(--line) [&_td]:py-1.5 [&_td]:pr-3 [&_th]:pb-1 [&_th]:pr-3 [&_th]:text-xs [&_th]:font-semibold [&_th]:text-(--muted) [&_th]:uppercase">
            <thead><tr><th>Booking</th><th>Guest</th><th>Dates</th><th>Status</th><th class="text-right">Total</th></tr></thead>
            <tbody>
              <tr v-for="stay in stays" :key="stay.id">
                <td class="tabular-nums">{{ stay.id }}<span v-if="stay.groupReference" class="block text-xs text-(--muted)">Group {{ stay.groupReference }}</span></td>
                <td>{{ stay.guest }}</td>
                <td class="whitespace-nowrap tabular-nums">{{ date(stay.checkIn) }} – {{ date(stay.checkOut) }}</td>
                <td>{{ stay.status }}</td>
                <td class="text-right tabular-nums">{{ peso(stayTotal(stay)) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
        <p v-else class="mt-1 text-(--muted)">No bookings yet.</p>
      </section>
    </div>
  </section>
</template>
