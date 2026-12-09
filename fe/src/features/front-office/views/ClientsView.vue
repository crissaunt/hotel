<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { Building2, Check, ChevronRight, CircleUserRound, Crown, GitMerge, LoaderCircle, Plane, Plus, Search, ShieldAlert, UsersRound, X } from '@lucide/vue'
import { api } from '@/api/frontOffice'
import { apiErrorMessage } from '@/api/http'
import type { AccountType, ApiCompany, ApiGuestRecord } from '@/api/types'
import { can } from '@/features/auth/session'
import { groupProfiles, idDocumentStatus } from '@/features/front-office/guestDirectory'
import { reservations } from '@/features/front-office/stores/reservations'
import { businessDate } from '@/features/front-office/stores/nightAudit'
import GuestProfilePanel from '@/features/front-office/components/GuestProfilePanel.vue'
import AccountProfilePanel from '@/features/front-office/components/AccountProfilePanel.vue'
import DuplicateProfiles from '@/features/front-office/components/DuplicateProfiles.vue'
import { peso } from '@/utils/money'
import { formatHotelDate } from '@/utils/time'

// The client directory: guest profiles, company and travel agency accounts, and group bookings, from the database.
const today = businessDate.value
type Tab = 'Guests' | 'VIP' | 'Restricted' | 'Companies' | 'Travel agencies' | 'Groups' | 'Duplicates'
const tab = ref<Tab>('Guests')
const search = ref('')
const guests = ref<ApiGuestRecord[]>([])
const accounts = ref<ApiCompany[]>([])
const loading = ref(false)
const loadError = ref('')
const notice = ref('')
let noticeTimer: number | undefined
function showNotice(message: string) {
  notice.value = message
  window.clearTimeout(noticeTimer)
  noticeTimer = window.setTimeout(() => { notice.value = '' }, 5000)
}
onBeforeUnmount(() => window.clearTimeout(noticeTimer))

async function loadDirectory() {
  loading.value = true
  loadError.value = ''
  try {
    const [guestList, accountList] = await Promise.all([api.guestDirectory(), api.companyDirectory()])
    guests.value = guestList
    accounts.value = accountList
  } catch (error) {
    loadError.value = apiErrorMessage(error, 'The client directory could not be loaded.')
  } finally {
    loading.value = false
  }
}
onMounted(loadDirectory)

const query = computed(() => search.value.trim().toLowerCase())
const matches = (...values: (string | null | undefined)[]) => !query.value || values.some((value) => value?.toLowerCase().includes(query.value))
const shownGuests = computed(() => guests.value.filter((guest) => {
  if (tab.value === 'VIP' && !guest.vip_level) return false
  if (tab.value === 'Restricted' && !guest.restriction) return false
  return matches(guest.full_name, guest.email, guest.phone, guest.nationality, guest.id_number, `#${guest.id}`)
}))
const companies = computed(() => accounts.value.filter((account) => (account.account_type || 'Company') === 'Company'))
const agencies = computed(() => accounts.value.filter((account) => account.account_type === 'Travel agency'))
const shownAccounts = computed(() => (tab.value === 'Travel agencies' ? agencies.value : companies.value)
  .filter((account) => matches(account.name, account.email, account.phone, account.registration_number, account.iata_number, account.billing_contact)))
const groups = computed(() => groupProfiles(reservations.value, today))
const shownGroups = computed(() => groups.value.filter((group) => matches(group.reference, group.account, ...group.guests)))
const vipCount = computed(() => guests.value.filter((guest) => guest.vip_level).length)
const restrictedCount = computed(() => guests.value.filter((guest) => guest.restriction).length)
const tabs = computed<{ key: Tab; count?: number; icon: typeof UsersRound }[]>(() => [
  { key: 'Guests', count: guests.value.length, icon: UsersRound },
  { key: 'VIP', count: vipCount.value, icon: Crown },
  { key: 'Restricted', count: restrictedCount.value, icon: ShieldAlert },
  { key: 'Companies', count: companies.value.length, icon: Building2 },
  { key: 'Travel agencies', count: agencies.value.length, icon: Plane },
  { key: 'Groups', count: groups.value.length, icon: UsersRound },
  ...(can('restrict-guests') ? [{ key: 'Duplicates' as Tab, icon: GitMerge }] : []),
])

const date = (value: string | null | undefined) => (value ? formatHotelDate(value, { day: 'numeric', month: 'short', year: 'numeric' }) : '—')
const initials = (name: string) => name.split(/\s+/).slice(0, 2).map((part) => part[0]?.toUpperCase()).join('')

// Profiles open in a dialog; the selection follows the reloaded directory.
const selectedGuestId = ref<number | null>(null)
const selectedAccountId = ref<number | null>(null)
const selectedGuest = computed(() => guests.value.find((guest) => guest.id === selectedGuestId.value) || null)
const selectedAccount = computed(() => accounts.value.find((account) => account.id === selectedAccountId.value) || null)
const openGroup = ref<string | null>(null)
async function onGuestChanged(updated?: ApiGuestRecord) {
  // Preferences change only the preference list, so reload; profile edits come back with the whole record.
  if (updated) guests.value = guests.value.map((guest) => (guest.id === updated.id ? { ...guest, ...updated } : guest))
  else await loadDirectory()
}
function onAccountChanged(updated: ApiCompany) {
  accounts.value = accounts.value.map((account) => (account.id === updated.id ? { ...account, ...updated } : account))
}
function onKeydown(event: KeyboardEvent) {
  if (event.key !== 'Escape') return
  if (showNewClient.value) showNewClient.value = false
  else if (selectedGuestId.value) selectedGuestId.value = null
  else selectedAccountId.value = null
}
window.addEventListener('keydown', onKeydown)
onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown))

// New client: a guest profile, a company account or a travel agency.
type NewKind = 'Guest' | AccountType
const showNewClient = ref(false)
const newKind = ref<NewKind>('Guest')
function blankDraft() {
  return { firstName: '', lastName: '', name: '', email: '', phone: '', nationality: '', registration: '', iata: '', commission: '' as number | '', contact: '', notes: '' }
}
const draft = ref(blankDraft())
const formError = ref('')
const creating = ref(false)
function openNewClient(kind: NewKind = tab.value === 'Companies' ? 'Company' : tab.value === 'Travel agencies' ? 'Travel agency' : 'Guest') {
  newKind.value = kind
  draft.value = blankDraft()
  formError.value = ''
  showNewClient.value = true
}
async function createClient() {
  const value = draft.value
  const email = value.email.trim() || null
  if (email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) return void (formError.value = 'Enter a valid email address.')
  creating.value = true
  formError.value = ''
  try {
    if (newKind.value === 'Guest') {
      if (!value.firstName.trim() || !value.lastName.trim()) throw new Error('Enter the guest’s first and last name.')
      const before = new Set(guests.value.map((guest) => guest.id))
      // The server reuses a profile with the same name and phone or email instead of making a duplicate.
      const guest = await api.createGuest({ first_name: value.firstName.trim(), last_name: value.lastName.trim(), email, phone: value.phone.trim() || null, nationality: value.nationality.trim() || null, notes: value.notes.trim() || null } as Parameters<typeof api.createGuest>[0])
      await loadDirectory()
      tab.value = 'Guests'
      selectedGuestId.value = guest.id
      showNotice(before.has(guest.id) ? `${guest.full_name} already had a profile with this phone or email, so it was opened instead.` : `Guest profile created for ${guest.full_name}.`)
    } else {
      if (!value.name.trim()) throw new Error(`Enter the ${newKind.value === 'Company' ? 'company' : 'agency'} name.`)
      const isAgency = newKind.value === 'Travel agency'
      const account = await api.createCompany({
        name: value.name.trim(), account_type: newKind.value, email, phone: value.phone.trim() || null, registration_number: value.registration.trim() || null,
        billing_contact: value.contact.trim() || null, notes: value.notes.trim() || null,
        iata_number: isAgency ? value.iata.trim() || null : null, commission_rate: isAgency && value.commission !== '' ? String(value.commission) : null,
      })
      await loadDirectory()
      tab.value = isAgency ? 'Travel agencies' : 'Companies'
      selectedAccountId.value = account.id
      showNotice(`${newKind.value} account created for ${account.name}.`)
    }
    showNewClient.value = false
  } catch (error) {
    formError.value = error instanceof Error && !('isAxiosError' in error) ? error.message : apiErrorMessage(error, 'The profile could not be saved.')
  } finally {
    creating.value = false
  }
}
const field = 'mt-[6px] block h-[40px] w-full rounded-sm border border-(--line) bg-white px-[10px] text-sm font-normal text-(--ink) focus:border-(--plum) focus:shadow-[0_0_0_3px_var(--plum-soft)] focus:outline-none'
const tableClass = 'w-full border-collapse text-left text-sm [&_th]:bg-(--canvas) [&_th]:px-3 [&_th]:py-2 [&_th]:text-xs [&_th]:font-semibold [&_th]:tracking-[0.02em] [&_th]:whitespace-nowrap [&_th]:text-(--muted) [&_th]:uppercase [&_td]:border-t [&_td]:border-(--line) [&_td]:px-3 [&_td]:py-2.5 [&_td]:align-middle'
</script>

<template>
  <section class="space-y-5 text-(--ink) [--canvas:#f7f5f9] [--ink:#22182a] [--line:#e6e0eb] [--muted:#675e70] [--plum-soft:#f1e9f5] [--plum:#35004b] [&_button:focus-visible]:outline-2 [&_button:focus-visible]:outline-offset-2 [&_button:focus-visible]:outline-(--plum)">
    <header class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <h1 class="text-3xl leading-[1.15] font-bold tracking-[-0.02em] text-(--plum)">Clients</h1>
        <p class="mt-1.5 max-w-[70ch] text-sm text-(--muted)">Guest profiles, company and travel agency accounts, and group bookings.</p>
      </div>
      <button v-if="can('manage-reservations')" type="button" class="inline-flex min-h-[38px] items-center gap-1.5 rounded-sm bg-(--plum) px-3.5 text-sm font-semibold text-white hover:bg-[#4a0a66]" aria-haspopup="dialog" @click="openNewClient()"><Plus :size="15" aria-hidden="true" /> Add client</button>
    </header>
    <p v-if="notice" role="status" class="flex items-center gap-2 rounded-sm bg-[#e6f3ec] px-3 py-2 text-sm text-[#17603f]"><Check :size="15" aria-hidden="true" />{{ notice }}</p>
    <p v-if="loadError" role="alert" class="rounded-sm bg-[#fbe7ea] px-3 py-2 text-sm text-[#8f1d31]">{{ loadError }} <button type="button" class="font-semibold underline" @click="loadDirectory">Try again</button></p>

    <section class="overflow-hidden rounded-sm border border-(--line) bg-white">
      <div class="flex flex-wrap items-end justify-between gap-3 border-b border-(--line) px-3">
        <nav class="-mb-px flex gap-1 overflow-x-auto" aria-label="Client lists">
          <button v-for="item in tabs" :key="item.key" type="button" class="inline-flex items-center gap-1.5 border-b-2 px-2.5 py-2.5 text-sm font-semibold whitespace-nowrap" :class="tab === item.key ? 'border-(--plum) text-(--plum)' : 'border-transparent text-(--muted) hover:text-(--ink)'" :aria-current="tab === item.key ? 'page' : undefined" @click="tab = item.key">
            <component :is="item.icon" :size="14" aria-hidden="true" />{{ item.key }}<span v-if="item.count !== undefined" class="rounded-[999px] px-1.5 text-xs tabular-nums" :class="item.key === 'Restricted' && item.count ? 'bg-[#fbe7ea] text-[#b4233c]' : 'bg-(--canvas) text-(--muted)'">{{ item.count }}</span>
          </button>
        </nav>
        <label v-if="tab !== 'Duplicates'" class="mb-2 flex h-[38px] w-[min(300px,100%)] items-center gap-2 rounded-sm border border-(--line) px-2.5 text-(--muted) focus-within:border-(--plum)"><Search :size="14" aria-hidden="true" /><span class="sr-only">Search clients</span><input v-model="search" class="w-full bg-transparent text-sm text-(--ink) outline-none" :placeholder="tab === 'Groups' ? 'Group, account or guest' : 'Name, phone, email or ID'" /><button v-if="search" type="button" aria-label="Clear search" @click="search = ''"><X :size="13" /></button></label>
      </div>

      <p v-if="loading && !guests.length" class="flex items-center gap-2 p-6 text-sm text-(--muted)"><LoaderCircle :size="15" class="animate-spin" /> Loading clients…</p>

      <!-- Guests, VIPs and restricted records -->
      <div v-else-if="tab === 'Guests' || tab === 'VIP' || tab === 'Restricted'" class="overflow-x-auto">
        <table :class="tableClass" class="min-w-[880px]">
          <thead><tr><th>Guest</th><th>Contact</th><th>ID on file</th><th class="text-right">Stays</th><th>Last stay</th><th>Preferences</th><th><span class="sr-only">Open</span></th></tr></thead>
          <tbody>
            <tr v-for="guest in shownGuests" :key="guest.id" class="cursor-pointer hover:bg-[#fbf9fc]" @click="selectedGuestId = guest.id">
              <td>
                <div class="flex items-center gap-2.5">
                  <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-[#f1f4ef] text-xs font-semibold text-[#526f5d]">{{ initials(guest.full_name) }}</span>
                  <span class="min-w-0">
                    <span class="flex flex-wrap items-center gap-1.5 font-semibold">{{ guest.full_name }}<span v-if="guest.vip_level" class="inline-flex items-center gap-0.5 rounded-xs bg-[#fbf0d0] px-1.5 text-xs font-bold text-[#6b5000]"><Crown :size="11" aria-hidden="true" />{{ guest.vip_level }}</span><span v-if="guest.restriction" class="inline-flex items-center gap-0.5 rounded-xs bg-[#fbe7ea] px-1.5 text-xs font-bold text-[#b4233c]"><ShieldAlert :size="11" aria-hidden="true" />{{ guest.restriction.kind }}</span></span>
                    <span class="block text-xs text-(--muted)">#{{ guest.id }}<template v-if="guest.nationality"> · {{ guest.nationality }}</template></span>
                  </span>
                </div>
              </td>
              <td class="text-(--muted)"><span class="block">{{ guest.phone || '—' }}</span><span class="block text-xs">{{ guest.email || '' }}</span></td>
              <td><template v-if="guest.id_type">{{ guest.id_type }}<span v-if="idDocumentStatus(guest.id_expires_on, today) === 'Expired'" class="ml-1 text-xs font-semibold text-[#b4233c]">expired</span></template><span v-else class="text-(--muted)">—</span></td>
              <td class="text-right tabular-nums">{{ guest.visits ?? 0 }}<span v-if="(guest.bookings ?? 0) > (guest.visits ?? 0)" class="block text-xs text-(--muted)">{{ guest.bookings }} booked</span></td>
              <td class="tabular-nums">{{ date(guest.last_stay) }}</td>
              <td class="max-w-[220px] truncate text-(--muted)">{{ guest.preferences?.map((preference) => preference.preference).join(', ') || '—' }}</td>
              <td class="text-right"><button type="button" class="text-(--muted) hover:text-(--plum)" :aria-label="`Open ${guest.full_name}`" @click.stop="selectedGuestId = guest.id"><ChevronRight :size="16" /></button></td>
            </tr>
            <tr v-if="!shownGuests.length"><td colspan="7" class="py-12 text-center text-(--muted)"><CircleUserRound :size="20" class="mx-auto" aria-hidden="true" /><p class="mt-2">{{ search ? 'No guests match your search.' : tab === 'VIP' ? 'No VIP guests yet. Set a VIP level on a guest’s profile.' : tab === 'Restricted' ? 'No restricted guests.' : 'No guest profiles yet.' }}</p></td></tr>
          </tbody>
        </table>
      </div>

      <!-- Companies and travel agencies -->
      <div v-else-if="tab === 'Companies' || tab === 'Travel agencies'" class="overflow-x-auto">
        <table :class="tableClass" class="min-w-[820px]">
          <thead><tr><th>{{ tab === 'Companies' ? 'Company' : 'Agency' }}</th><th>Contact</th><th>{{ tab === 'Companies' ? 'Registration / TIN' : 'IATA · commission' }}</th><th class="text-right">Bookings</th><th>Last stay</th><th><span class="sr-only">Open</span></th></tr></thead>
          <tbody>
            <tr v-for="account in shownAccounts" :key="account.id" class="cursor-pointer hover:bg-[#fbf9fc]" :class="account.is_active ? '' : 'text-(--muted)'" @click="selectedAccountId = account.id">
              <td><span class="flex items-center gap-2 font-semibold"><Plane v-if="account.account_type === 'Travel agency'" :size="14" class="text-(--plum)" aria-hidden="true" /><Building2 v-else :size="14" class="text-(--plum)" aria-hidden="true" />{{ account.name }}<span v-if="!account.is_active" class="rounded-xs bg-(--canvas) px-1.5 text-xs font-semibold">Inactive</span></span><span v-if="account.billing_contact" class="block text-xs text-(--muted)">{{ account.billing_contact }}</span></td>
              <td class="text-(--muted)"><span class="block">{{ account.phone || '—' }}</span><span class="block text-xs">{{ account.email || '' }}</span></td>
              <td><template v-if="tab === 'Companies'">{{ account.registration_number || '—' }}</template><template v-else>{{ account.iata_number || '—' }} · {{ account.commission_rate ? `${Number(account.commission_rate)}%` : 'no commission' }}</template></td>
              <td class="text-right tabular-nums">{{ account.bookings ?? 0 }}</td>
              <td class="tabular-nums">{{ date(account.last_stay) }}</td>
              <td class="text-right"><button type="button" class="text-(--muted) hover:text-(--plum)" :aria-label="`Open ${account.name}`" @click.stop="selectedAccountId = account.id"><ChevronRight :size="16" /></button></td>
            </tr>
            <tr v-if="!shownAccounts.length"><td colspan="6" class="py-12 text-center text-(--muted)">{{ search ? 'No accounts match your search.' : tab === 'Companies' ? 'No company accounts yet.' : 'No travel agency accounts yet.' }}</td></tr>
          </tbody>
        </table>
      </div>

      <!-- Group profiles, from bookings that share a group reference -->
      <div v-else-if="tab === 'Groups'" class="overflow-x-auto">
        <table :class="tableClass" class="min-w-[820px]">
          <thead><tr><th>Group</th><th>Dates</th><th class="text-right">Rooms</th><th>Account</th><th>Guests</th><th><span class="sr-only">Show rooms</span></th></tr></thead>
          <tbody v-for="group in shownGroups" :key="group.reference">
            <tr class="cursor-pointer hover:bg-[#fbf9fc]" @click="openGroup = openGroup === group.reference ? null : group.reference">
              <td class="font-semibold">{{ group.reference }}<span v-if="group.inHouse" class="ml-1.5 rounded-xs bg-[#e8eef7] px-1.5 text-xs font-semibold text-[#36588a]">{{ group.inHouse }} in house</span></td>
              <td class="whitespace-nowrap tabular-nums">{{ date(group.arrival) }} – {{ date(group.departure) }}</td>
              <td class="text-right tabular-nums">{{ group.activeRooms }}<span v-if="group.stays.length > group.activeRooms" class="text-(--muted)"> / {{ group.stays.length }}</span></td>
              <td>{{ group.account || '—' }}</td>
              <td class="max-w-[260px] truncate text-(--muted)">{{ group.guests.join(', ') }}</td>
              <td class="text-right"><ChevronRight :size="16" class="inline text-(--muted) transition-transform" :class="openGroup === group.reference ? 'rotate-90' : ''" aria-hidden="true" /></td>
            </tr>
            <tr v-if="openGroup === group.reference">
              <td colspan="6" class="bg-(--canvas)">
                <ul class="divide-y divide-(--line)">
                  <li v-for="stay in group.stays" :key="stay.id" class="flex flex-wrap items-center justify-between gap-2 py-1.5"><span><b class="tabular-nums">{{ stay.id }}</b> · {{ stay.guest }} · {{ stay.roomType }}<template v-if="stay.room !== 'Unassigned'"> · room {{ stay.room }}</template></span><span class="tabular-nums text-(--muted)">{{ date(stay.checkIn) }} – {{ date(stay.checkOut) }} · {{ stay.status }} · {{ peso(stay.totalAmount ?? stay.rate) }}</span></li>
                </ul>
              </td>
            </tr>
          </tbody>
          <tbody v-if="!shownGroups.length"><tr><td colspan="6" class="py-12 text-center text-(--muted)">{{ search ? 'No groups match your search.' : 'No group bookings yet. Use “New group booking” on the Bookings page.' }}</td></tr></tbody>
        </table>
      </div>

      <DuplicateProfiles v-else @merged="(message) => { showNotice(message); loadDirectory() }" />
    </section>

    <div v-if="selectedGuest" class="fixed inset-0 z-[60] flex items-center justify-center bg-[rgb(24_34_39/38%)] p-4" @click.self="selectedGuestId = null">
      <GuestProfilePanel :guest="selectedGuest" :today="today" @close="selectedGuestId = null" @changed="onGuestChanged" />
    </div>
    <div v-if="selectedAccount" class="fixed inset-0 z-[60] flex items-center justify-center bg-[rgb(24_34_39/38%)] p-4" @click.self="selectedAccountId = null">
      <AccountProfilePanel :account="selectedAccount" @close="selectedAccountId = null" @changed="onAccountChanged" />
    </div>

    <!-- Add client -->
    <div v-if="showNewClient" class="fixed inset-0 z-[60] flex items-center justify-center overflow-y-auto bg-[rgb(24_34_39/38%)] p-4" @click.self="showNewClient = false">
      <form class="max-h-[90vh] w-[min(100%,520px)] overflow-y-auto rounded-[10px] border border-(--line) bg-white p-5 text-sm shadow-[0_18px_55px_rgb(34_24_42/18%)]" role="dialog" aria-modal="true" aria-labelledby="new-client-title" @submit.prevent="createClient">
        <div class="flex items-start justify-between gap-3"><h2 id="new-client-title" class="font-serif text-2xl">Add a client</h2><button type="button" class="rounded-sm p-1.5 text-(--muted) hover:bg-(--canvas)" aria-label="Close form" @click="showNewClient = false"><X :size="16" /></button></div>
        <div class="mt-3 flex gap-1 rounded-sm bg-(--canvas) p-1" role="radiogroup" aria-label="Client type">
          <button v-for="kind in (['Guest', 'Company', 'Travel agency'] as NewKind[])" :key="kind" type="button" role="radio" :aria-checked="newKind === kind" class="flex-1 rounded-xs px-3 py-2" :class="newKind === kind ? 'bg-white font-semibold text-(--plum) shadow-sm' : 'text-(--muted)'" @click="newKind = kind; formError = ''">{{ kind }}</button>
        </div>
        <div class="mt-4 grid gap-3 sm:grid-cols-2">
          <template v-if="newKind === 'Guest'">
            <label class="block font-semibold text-(--muted)">First name<input v-model="draft.firstName" autocomplete="off" :class="field" /></label>
            <label class="block font-semibold text-(--muted)">Last name<input v-model="draft.lastName" autocomplete="off" :class="field" /></label>
            <label class="block font-semibold text-(--muted)">Nationality<input v-model="draft.nationality" :class="field" /></label>
          </template>
          <template v-else>
            <label class="block font-semibold text-(--muted) sm:col-span-2">{{ newKind === 'Company' ? 'Company name' : 'Agency name' }}<input v-model="draft.name" :class="field" /></label>
            <label class="block font-semibold text-(--muted)">Registration / TIN<input v-model="draft.registration" :class="field" /></label>
            <label class="block font-semibold text-(--muted)">Billing contact<input v-model="draft.contact" :class="field" /></label>
            <template v-if="newKind === 'Travel agency'">
              <label class="block font-semibold text-(--muted)">IATA number<input v-model="draft.iata" maxlength="20" :class="field" /></label>
              <label class="block font-semibold text-(--muted)">Commission (%)<input v-model.number="draft.commission" type="number" min="0" max="50" step="0.5" :class="field" /></label>
            </template>
          </template>
          <label class="block font-semibold text-(--muted)">Phone<input v-model="draft.phone" type="tel" :class="field" /></label>
          <label class="block font-semibold text-(--muted)" :class="newKind === 'Guest' ? 'sm:col-span-2' : ''">Email<input v-model="draft.email" type="email" :class="field" /></label>
          <label class="block font-semibold text-(--muted) sm:col-span-2">Notes<textarea v-model="draft.notes" rows="2" maxlength="2000" class="mt-[6px] block w-full rounded-sm border border-(--line) px-[10px] py-2 font-normal text-(--ink) focus:border-(--plum) focus:outline-none" /></label>
        </div>
        <p v-if="newKind === 'Guest'" class="mt-2 text-xs text-(--muted)">If a profile with this name and phone or email exists, it is opened instead of creating a duplicate.</p>
        <p v-if="formError" role="alert" class="mt-3 text-[#8f1d31]">{{ formError }}</p>
        <div class="mt-4 flex justify-end gap-2"><button type="button" class="h-[38px] rounded-sm border border-(--line) px-4 hover:bg-(--canvas)" @click="showNewClient = false">Cancel</button><button type="submit" class="inline-flex h-[38px] items-center gap-1.5 rounded-sm bg-(--plum) px-4 font-semibold text-white hover:bg-[#4a0a66] disabled:opacity-60" :disabled="creating"><LoaderCircle v-if="creating" :size="14" class="animate-spin" /><Check v-else :size="14" /> Save</button></div>
      </form>
    </div>
  </section>
</template>
