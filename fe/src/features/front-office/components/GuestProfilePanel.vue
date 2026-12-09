<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { Ban, Check, Crown, IdCard, LoaderCircle, Pencil, Plus, ShieldAlert, Trash2, X } from '@lucide/vue'
import { api } from '@/api/frontOffice'
import { apiErrorMessage } from '@/api/http'
import { ID_TYPES, PREFERENCE_CATEGORIES, RESTRICTIONS, VIP_LEVELS, type ApiGuestRecord } from '@/api/types'
import { can } from '@/features/auth/session'
import { idDocumentStatus, staysForGuest } from '@/features/front-office/guestDirectory'
import { reservations, type Reservation } from '@/features/front-office/stores/reservations'
import { peso } from '@/utils/money'
import { formatHotelDate } from '@/utils/time'

/** One guest's profile: details, identification, VIP classification, preferences, notes, restriction and stay history. */
const props = defineProps<{ guest: ApiGuestRecord; today: string }>()
const emit = defineEmits<{ close: []; changed: [guest?: ApiGuestRecord] }>()

const canEdit = computed(() => can('manage-guests'))
const canRestrict = computed(() => can('restrict-guests'))
const stays = computed(() => staysForGuest(reservations.value, props.guest.id))
const completedStays = computed(() => stays.value.filter((stay) => stay.status === 'Checked out'))
const totalSpent = computed(() => completedStays.value.reduce((sum, stay) => sum + stayTotal(stay), 0))
const idStatus = computed(() => idDocumentStatus(props.guest.id_expires_on, props.today))
const error = ref('')
const saving = ref(false)
const notice = ref('')

function stayTotal(stay: Reservation) {
  if (stay.totalAmount !== undefined) return stay.totalAmount
  const nights = Math.max(1, Math.round((new Date(`${stay.checkOut}T12:00:00`).getTime() - new Date(`${stay.checkIn}T12:00:00`).getTime()) / 86400000))
  return stay.rate * nights + stay.otherCharges
}
const date = (value: string | null | undefined) => (value ? formatHotelDate(value, { day: 'numeric', month: 'short', year: 'numeric' }) : '—')
async function save(change: () => Promise<ApiGuestRecord | unknown>, done: string) {
  saving.value = true
  error.value = ''
  try {
    const updated = await change()
    notice.value = done
    emit('changed', updated && typeof updated === 'object' && 'id' in updated ? updated as ApiGuestRecord : undefined)
    return true
  } catch (failure) {
    error.value = apiErrorMessage(failure, 'The profile could not be saved.')
    return false
  } finally {
    saving.value = false
  }
}

// Details, identification and VIP are edited together in one form.
const editing = ref(false)
function draftFrom(guest: ApiGuestRecord) {
  return {
    title: guest.title || '', first_name: guest.first_name, middle_name: guest.middle_name || '', last_name: guest.last_name,
    email: guest.email || '', phone: guest.phone || '', landline: guest.landline || '', nationality: guest.nationality || '', address: guest.address || '',
    date_of_birth: guest.date_of_birth || '', is_foreign: guest.is_foreign, country_of_origin: guest.country_of_origin || '', passport_number: guest.passport_number || '',
    passport_issued_at: guest.passport_issued_at || '', next_destination: guest.next_destination || '',
    id_type: guest.id_type || '', id_number: guest.id_number || '', id_expires_on: guest.id_expires_on || '',
    vip_level: guest.vip_level || '', vip_note: guest.vip_note || '', notes: guest.notes || '',
  }
}
const draft = ref(draftFrom(props.guest))
watch(() => props.guest, (guest) => { if (!editing.value) draft.value = draftFrom(guest) })
watch(() => props.guest.id, () => { editing.value = false; error.value = ''; notice.value = ''; restricting.value = false })
function startEdit() {
  draft.value = draftFrom(props.guest)
  editing.value = true
  error.value = ''
}
async function saveDetails() {
  const value = draft.value
  if (!value.first_name.trim() || !value.last_name.trim()) return void (error.value = 'Enter the guest’s first and last name.')
  if (value.email.trim() && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value.email.trim())) return void (error.value = 'Enter a valid email address.')
  if (value.id_type && !value.id_number.trim()) return void (error.value = 'Enter the ID number for the document type chosen.')
  // Blank text is saved as "none", so a cleared field really clears.
  const body = Object.fromEntries(Object.entries(value).map(([key, field]) => [key, typeof field === 'string' ? field.trim() || null : field]))
  if (await save(() => api.updateGuest(props.guest.id, body), 'Profile saved.')) editing.value = false
}

// Preferences
const preferenceDraft = ref({ category: 'Room', preference: '', scope: 'All stays' })
function addPreference() {
  const text = preferenceDraft.value.preference.trim()
  if (!text) return void (error.value = 'Describe the preference.')
  void save(() => api.addGuestPreference(props.guest.id, { ...preferenceDraft.value, preference: text }), 'Preference saved.')
    .then((done) => { if (done) preferenceDraft.value.preference = '' })
}
function removePreference(id: number) {
  void save(() => api.removeGuestPreference(id), 'Preference removed.')
}

// Restriction: who placed it and why are kept on the profile.
const restricting = ref(false)
const restrictionDraft = ref({ restriction: 'Do not rent', reason: '' })
function placeRestriction() {
  if (!restrictionDraft.value.reason.trim()) return void (error.value = 'Record the verified reason, such as an incident or case reference.')
  void save(() => api.restrictGuest(props.guest.id, restrictionDraft.value.restriction, restrictionDraft.value.reason.trim()), `${props.guest.full_name} is now restricted: ${restrictionDraft.value.restriction.toLowerCase()}.`)
    .then((done) => { if (done) { restricting.value = false; restrictionDraft.value.reason = '' } })
}
const confirmLift = ref(false)
function liftRestriction() {
  void save(() => api.liftGuestRestriction(props.guest.id), 'Restriction lifted.').then(() => { confirmLift.value = false })
}
const field = 'mt-[6px] block h-[38px] w-full rounded-sm border border-(--line) bg-white px-[10px] text-sm font-normal text-(--ink) focus:border-(--plum) focus:shadow-[0_0_0_3px_var(--plum-soft)] focus:outline-none'
</script>

<template>
  <section class="flex max-h-[calc(100vh-32px)] w-[min(100%,820px)] flex-col overflow-hidden rounded-[10px] border border-(--line) bg-white shadow-[0_24px_70px_rgb(35_25_45/24%)]" role="dialog" aria-modal="true" aria-labelledby="guest-profile-title">
    <header class="flex items-start gap-3 bg-[#2a2032] px-5 py-4 text-white">
      <div class="min-w-0 flex-1">
        <p class="text-xs tracking-[0.14em] text-white/60 uppercase">Guest profile · #{{ guest.id }}<template v-if="guest.created_at"> · since {{ date(guest.created_at) }}</template></p>
        <h2 id="guest-profile-title" class="mt-1 flex flex-wrap items-center gap-2 font-serif text-2xl">{{ guest.title ? `${guest.title} ` : '' }}{{ guest.full_name }}<span v-if="guest.vip_level" class="inline-flex items-center gap-1 rounded-sm bg-[#f3d88a] px-2 py-0.5 font-sans text-xs font-bold text-[#5b4300]"><Crown :size="12" aria-hidden="true" />{{ guest.vip_level }}</span></h2>
        <p class="mt-1 text-sm text-white/70">{{ completedStays.length }} completed stay{{ completedStays.length === 1 ? '' : 's' }} · {{ peso(totalSpent) }} spent<template v-if="guest.nationality"> · {{ guest.nationality }}</template></p>
      </div>
      <button type="button" class="rounded-sm p-1.5 text-white/70 hover:bg-white/10" aria-label="Close guest profile" @click="emit('close')"><X :size="17" /></button>
    </header>

    <div class="min-h-0 flex-1 space-y-4 overflow-y-auto p-5 text-sm [&_h3]:text-sm [&_h3]:font-semibold [&_h3]:text-(--ink)">
      <!-- Restricted record: shown first so nobody misses it. -->
      <div v-if="guest.restriction" class="rounded-sm border border-[#e7c3ca] bg-[#fdf3f5] p-3 text-[#8f1d31]" role="alert">
        <p class="flex items-center gap-2 font-semibold"><ShieldAlert :size="16" aria-hidden="true" /> Restricted: {{ guest.restriction.kind }}</p>
        <p class="mt-1">{{ guest.restriction.reason }}</p>
        <p class="mt-1 text-xs">Placed<template v-if="guest.restriction.by"> by {{ guest.restriction.by }}</template><template v-if="guest.restriction.at"> on {{ date(guest.restriction.at) }}</template>.<template v-if="guest.restriction.kind === 'Do not rent'"> New bookings for this profile are blocked.</template></p>
        <div v-if="canRestrict" class="mt-2">
          <button v-if="!confirmLift" type="button" class="rounded-sm border border-[#e7c3ca] bg-white px-3 py-1.5 text-sm font-semibold hover:border-[#8f1d31]" @click="confirmLift = true">Lift restriction</button>
          <p v-else class="flex flex-wrap items-center gap-2">Lift it? Bookings will be allowed again. <button type="button" class="rounded-sm bg-[#8f1d31] px-3 py-1.5 font-semibold text-white disabled:opacity-60" :disabled="saving" @click="liftRestriction">Lift</button><button type="button" class="rounded-sm px-2 py-1.5 hover:bg-white" @click="confirmLift = false">Keep</button></p>
        </div>
      </div>
      <p v-if="notice" role="status" class="flex items-center gap-2 rounded-sm bg-[#e6f3ec] px-3 py-2 text-[#17603f]"><Check :size="15" aria-hidden="true" />{{ notice }}</p>
      <p v-if="error" role="alert" class="rounded-sm bg-[#fbe7ea] px-3 py-2 text-[#8f1d31]">{{ error }}</p>

      <!-- Details, identification, VIP and notes: read view -->
      <template v-if="!editing">
        <div class="grid gap-4 md:grid-cols-2">
          <section class="rounded-sm border border-(--line) p-3">
            <div class="flex items-center justify-between"><h3>Contact</h3><button v-if="canEdit" type="button" class="inline-flex items-center gap-1 text-sm font-semibold text-(--plum) hover:underline" @click="startEdit"><Pencil :size="13" aria-hidden="true" /> Edit profile</button></div>
            <dl class="mt-2 grid grid-cols-[110px_1fr] gap-x-3 gap-y-1.5 [&_dt]:text-(--muted) [&_dd]:min-w-0 [&_dd]:break-words">
              <dt>Cellphone</dt><dd>{{ guest.phone || '—' }}</dd>
              <dt>Landline</dt><dd>{{ guest.landline || '—' }}</dd>
              <dt>Email</dt><dd>{{ guest.email || '—' }}</dd>
              <dt>Address</dt><dd>{{ guest.address || '—' }}</dd>
              <dt>Birthday</dt><dd>{{ date(guest.date_of_birth) }}</dd>
            </dl>
          </section>
          <section class="rounded-sm border border-(--line) p-3">
            <h3 class="flex items-center gap-1.5"><IdCard :size="15" aria-hidden="true" /> Identification</h3>
            <dl class="mt-2 grid grid-cols-[110px_1fr] gap-x-3 gap-y-1.5 [&_dt]:text-(--muted) [&_dd]:min-w-0 [&_dd]:break-words">
              <dt>ID on file</dt><dd>{{ guest.id_type ? `${guest.id_type} · ${guest.id_number}` : 'None recorded' }}</dd>
              <template v-if="guest.id_expires_on"><dt>Expires</dt><dd>{{ date(guest.id_expires_on) }} <span v-if="idStatus !== 'Valid'" class="ml-1 rounded-xs px-1.5 text-xs font-semibold" :class="idStatus === 'Expired' ? 'bg-[#fbe7ea] text-[#b4233c]' : 'bg-[#fbf0de] text-[#a8650a]'">{{ idStatus }}</span></dd></template>
              <template v-if="guest.is_foreign || guest.passport_number">
                <dt>Passport</dt><dd>{{ guest.passport_number || '—' }}<template v-if="guest.passport_issued_at"> · issued {{ date(guest.passport_issued_at) }}</template></dd>
                <dt>Origin</dt><dd>{{ guest.country_of_origin || '—' }}</dd>
                <dt>Next stop</dt><dd>{{ guest.next_destination || '—' }}</dd>
              </template>
            </dl>
          </section>
        </div>
        <section class="rounded-sm border border-(--line) p-3">
          <h3 class="flex items-center gap-1.5"><Crown :size="15" aria-hidden="true" /> VIP classification</h3>
          <p class="mt-1">{{ guest.vip_level ? `${guest.vip_level}${guest.vip_note ? ` · ${guest.vip_note}` : ''}` : 'Not a VIP' }}</p>
          <h3 class="mt-3">Notes</h3>
          <p class="mt-1 whitespace-pre-line" :class="guest.notes ? '' : 'text-(--muted)'">{{ guest.notes || 'No notes.' }}</p>
        </section>
      </template>

      <!-- Edit form -->
      <form v-else class="space-y-4 rounded-sm border border-(--plum)/30 bg-[#fcfafd] p-3" @submit.prevent="saveDetails">
        <fieldset class="grid gap-3 sm:grid-cols-4">
          <legend class="mb-1 font-semibold">Details</legend>
          <label class="block font-semibold text-(--muted)">Title<select v-model="draft.title" :class="field"><option value="">None</option><option>Mr.</option><option>Ms.</option><option>Mrs.</option><option>Dr.</option><option>Engr.</option><option>Atty.</option></select></label>
          <label class="block font-semibold text-(--muted)">First name<input v-model="draft.first_name" :class="field" /></label>
          <label class="block font-semibold text-(--muted)">Middle name<input v-model="draft.middle_name" :class="field" /></label>
          <label class="block font-semibold text-(--muted)">Last name<input v-model="draft.last_name" :class="field" /></label>
          <label class="block font-semibold text-(--muted) sm:col-span-2">Cellphone<input v-model="draft.phone" type="tel" :class="field" /></label>
          <label class="block font-semibold text-(--muted) sm:col-span-2">Landline<input v-model="draft.landline" type="tel" :class="field" /></label>
          <label class="block font-semibold text-(--muted) sm:col-span-2">Email<input v-model="draft.email" type="email" :class="field" /></label>
          <label class="block font-semibold text-(--muted)">Nationality<input v-model="draft.nationality" :class="field" /></label>
          <label class="block font-semibold text-(--muted)">Birthday<input v-model="draft.date_of_birth" type="date" :max="today" :class="field" /></label>
          <label class="block font-semibold text-(--muted) sm:col-span-4">Address<input v-model="draft.address" :class="field" /></label>
        </fieldset>
        <fieldset class="grid gap-3 sm:grid-cols-3">
          <legend class="mb-1 font-semibold">Identification</legend>
          <label class="block font-semibold text-(--muted)">ID type<select v-model="draft.id_type" :class="field"><option value="">None</option><option v-for="type in ID_TYPES" :key="type">{{ type }}</option></select></label>
          <label class="block font-semibold text-(--muted)">ID number<input v-model="draft.id_number" :disabled="!draft.id_type" autocomplete="off" :class="field" /></label>
          <label class="block font-semibold text-(--muted)">Expires<input v-model="draft.id_expires_on" type="date" :disabled="!draft.id_type" :class="field" /></label>
          <label class="flex items-center gap-2 font-semibold text-(--muted) sm:col-span-3"><input v-model="draft.is_foreign" type="checkbox" class="accent-(--plum)" /> Foreign guest (passport details)</label>
          <template v-if="draft.is_foreign">
            <label class="block font-semibold text-(--muted)">Passport number<input v-model="draft.passport_number" autocomplete="off" :class="field" /></label>
            <label class="block font-semibold text-(--muted)">Passport issued<input v-model="draft.passport_issued_at" type="date" :class="field" /></label>
            <label class="block font-semibold text-(--muted)">Country of origin<input v-model="draft.country_of_origin" :class="field" /></label>
            <label class="block font-semibold text-(--muted) sm:col-span-3">Next destination<input v-model="draft.next_destination" :class="field" /></label>
          </template>
        </fieldset>
        <fieldset class="grid gap-3 sm:grid-cols-3">
          <legend class="mb-1 font-semibold">VIP classification and notes</legend>
          <label class="block font-semibold text-(--muted)">VIP level<select v-model="draft.vip_level" :class="field"><option value="">Not a VIP</option><option v-for="level in VIP_LEVELS" :key="level">{{ level }}</option></select></label>
          <label class="block font-semibold text-(--muted) sm:col-span-2">Why<input v-model="draft.vip_note" maxlength="255" :disabled="!draft.vip_level" :class="field" placeholder="e.g. Company director, frequent guest" /></label>
          <label class="block font-semibold text-(--muted) sm:col-span-3">Notes<textarea v-model="draft.notes" rows="3" maxlength="2000" class="mt-[6px] block w-full rounded-sm border border-(--line) bg-white px-[10px] py-2 text-sm font-normal text-(--ink) focus:border-(--plum) focus:outline-none" /></label>
        </fieldset>
        <div class="flex justify-end gap-2"><button type="button" class="h-[38px] rounded-sm border border-(--line) bg-white px-4 hover:bg-(--canvas)" @click="editing = false; error = ''">Cancel</button><button type="submit" class="inline-flex h-[38px] items-center gap-1.5 rounded-sm bg-(--plum) px-4 font-semibold text-white hover:bg-[#4a0a66] disabled:opacity-60" :disabled="saving"><LoaderCircle v-if="saving" :size="14" class="animate-spin" /><Check v-else :size="14" /> Save profile</button></div>
      </form>

      <!-- Preferences -->
      <section class="rounded-sm border border-(--line) p-3">
        <h3>Preferences</h3>
        <ul v-if="guest.preferences?.length" class="mt-2 divide-y divide-(--line)">
          <li v-for="preference in guest.preferences" :key="preference.id" class="flex items-center justify-between gap-3 py-1.5">
            <p><span class="mr-2 rounded-xs bg-(--plum-soft) px-1.5 py-0.5 text-xs font-semibold text-(--plum)">{{ preference.category }}</span>{{ preference.preference }}<span v-if="preference.scope !== 'All stays'" class="ml-1 text-xs text-(--muted)">({{ preference.scope.toLowerCase() }})</span></p>
            <button v-if="canEdit" type="button" class="rounded-sm p-1 text-(--muted) hover:bg-(--canvas) hover:text-[#8f1d31]" :aria-label="`Remove ${preference.preference}`" @click="removePreference(preference.id)"><Trash2 :size="14" /></button>
          </li>
        </ul>
        <p v-else class="mt-1 text-(--muted)">No preferences recorded.</p>
        <form v-if="canEdit" class="mt-3 grid gap-2 sm:grid-cols-[150px_1fr_140px_auto]" @submit.prevent="addPreference">
          <label class="sr-only" for="preference-category">Category</label><select id="preference-category" v-model="preferenceDraft.category" :class="field" class="!mt-0"><option v-for="category in PREFERENCE_CATEGORIES" :key="category">{{ category }}</option></select>
          <label class="sr-only" for="preference-text">Preference</label><input id="preference-text" v-model="preferenceDraft.preference" maxlength="500" :class="field" class="!mt-0" placeholder="e.g. High floor, feather-free pillows" />
          <label class="sr-only" for="preference-scope">Applies to</label><select id="preference-scope" v-model="preferenceDraft.scope" :class="field" class="!mt-0"><option>All stays</option><option>Next stay only</option></select>
          <button type="submit" class="inline-flex h-[38px] items-center justify-center gap-1 rounded-sm border border-(--plum) px-3 font-semibold text-(--plum) hover:bg-(--plum-soft) disabled:opacity-60" :disabled="saving"><Plus :size="14" aria-hidden="true" /> Add</button>
        </form>
      </section>

      <!-- Stay history -->
      <section class="rounded-sm border border-(--line) p-3">
        <h3>Stay history</h3>
        <div v-if="stays.length" class="mt-2 overflow-x-auto">
          <table class="w-full min-w-[520px] border-collapse text-left [&_td]:border-t [&_td]:border-(--line) [&_td]:py-1.5 [&_td]:pr-3 [&_th]:pb-1 [&_th]:pr-3 [&_th]:text-xs [&_th]:font-semibold [&_th]:text-(--muted) [&_th]:uppercase">
            <thead><tr><th>Booking</th><th>Dates</th><th>Room</th><th>Status</th><th class="text-right">Total</th></tr></thead>
            <tbody>
              <tr v-for="stay in stays" :key="stay.id">
                <td class="tabular-nums">{{ stay.id }}</td>
                <td class="whitespace-nowrap tabular-nums">{{ date(stay.checkIn) }} – {{ date(stay.checkOut) }}</td>
                <td>{{ stay.room === 'Unassigned' ? '—' : stay.room }}<span class="text-(--muted)"> · {{ stay.roomType }}</span></td>
                <td>{{ stay.status }}</td>
                <td class="text-right tabular-nums">{{ peso(stayTotal(stay)) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
        <p v-else class="mt-1 text-(--muted)">No stays yet.</p>
      </section>

      <!-- Restricting a guest -->
      <section v-if="canRestrict && !guest.restriction" class="rounded-sm border border-dashed border-(--line) p-3">
        <button v-if="!restricting" type="button" class="inline-flex items-center gap-1.5 font-semibold text-[#8f1d31] hover:underline" @click="restricting = true; error = ''"><Ban :size="14" aria-hidden="true" /> Restrict this guest</button>
        <form v-else class="grid gap-3 sm:grid-cols-[200px_1fr]" @submit.prevent="placeRestriction">
          <p class="text-(--muted) sm:col-span-2">Use only for verified, documented incidents. The reason and your name are kept on the profile; the booking screen only says the profile is restricted.</p>
          <label class="block font-semibold text-(--muted)">Restriction<select v-model="restrictionDraft.restriction" :class="field"><option v-for="kind in RESTRICTIONS" :key="kind">{{ kind }}</option></select></label>
          <label class="block font-semibold text-(--muted)">Verified reason<input v-model="restrictionDraft.reason" maxlength="500" :class="field" placeholder="Incident and case reference" /></label>
          <div class="flex justify-end gap-2 sm:col-span-2"><button type="button" class="h-[38px] rounded-sm px-3 hover:bg-(--canvas)" @click="restricting = false">Cancel</button><button type="submit" class="inline-flex h-[38px] items-center gap-1.5 rounded-sm bg-[#8f1d31] px-4 font-semibold text-white disabled:opacity-60" :disabled="saving"><Ban :size="14" aria-hidden="true" /> Restrict guest</button></div>
        </form>
      </section>
    </div>
  </section>
</template>
