<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { GitMerge, LoaderCircle, RefreshCw } from '@lucide/vue'
import { api } from '@/api/frontOffice'
import { apiErrorMessage } from '@/api/http'
import type { ApiDuplicateGroup } from '@/api/types'
import { can } from '@/features/auth/session'
import { formatHotelDate } from '@/utils/time'

/**
 * Profiles that look like the same person. The clerk picks the profile to keep in each group and merges the
 * others into it: their stays, preferences and bills move across and the duplicate is archived.
 */
const emit = defineEmits<{ merged: [message: string] }>()
const groups = ref<ApiDuplicateGroup[]>([])
const loading = ref(false)
const error = ref('')
const keep = ref<Record<string, number>>({})
const confirming = ref<{ group: string; duplicateId: number } | null>(null)
const merging = ref(false)

async function load() {
  loading.value = true
  error.value = ''
  try {
    groups.value = await api.guestDuplicates()
    // Keep the profile with the most stays by default, then the oldest.
    keep.value = Object.fromEntries(groups.value.map((group) => [group.key, [...group.guests].sort((a, b) => b.visits - a.visits || a.id - b.id)[0]!.id]))
  } catch (failure) {
    error.value = apiErrorMessage(failure, 'Possible duplicates could not be loaded.')
  } finally {
    loading.value = false
  }
}
onMounted(load)

async function merge(group: ApiDuplicateGroup, duplicateId: number) {
  const keepId = keep.value[group.key]
  if (!keepId) return
  const kept = group.guests.find((guest) => guest.id === keepId)
  const duplicate = group.guests.find((guest) => guest.id === duplicateId)
  merging.value = true
  error.value = ''
  try {
    await api.mergeGuests(keepId, duplicateId)
    confirming.value = null
    emit('merged', `${duplicate?.full_name} (#${duplicateId}) merged into ${kept?.full_name} (#${keepId}).`)
    await load()
  } catch (failure) {
    error.value = apiErrorMessage(failure, 'The profiles could not be merged.')
  } finally {
    merging.value = false
  }
}
const date = (value: string | null) => (value ? formatHotelDate(value, { day: 'numeric', month: 'short', year: 'numeric' }) : '—')
</script>

<template>
  <div class="space-y-3 p-4 text-sm">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <p class="max-w-[70ch] text-(--muted)">Profiles with the same name, email or phone. Check that they are the same person (birthday, ID, stays) before merging; a shared name alone is not enough.</p>
      <button type="button" class="inline-flex items-center gap-1.5 rounded-sm border border-(--line) px-3 py-1.5 font-medium text-(--plum) hover:border-(--plum) disabled:opacity-60" :disabled="loading" @click="load"><RefreshCw :size="14" :class="loading ? 'animate-spin' : ''" aria-hidden="true" /> Check again</button>
    </div>
    <p v-if="error" role="alert" class="rounded-sm bg-[#fbe7ea] px-3 py-2 text-[#8f1d31]">{{ error }}</p>
    <p v-if="loading && !groups.length" class="flex items-center gap-2 py-6 text-(--muted)"><LoaderCircle :size="15" class="animate-spin" /> Looking for duplicates…</p>
    <p v-else-if="!groups.length" class="py-8 text-center text-(--muted)">No possible duplicates found.</p>

    <section v-for="group in groups" :key="group.key" class="overflow-hidden rounded-sm border border-(--line)" :aria-label="`Possible duplicates: ${group.guests[0]?.full_name}`">
      <p class="flex flex-wrap gap-1.5 bg-(--canvas) px-3 py-2 text-xs font-semibold text-(--muted)"><span v-for="reason in group.reasons" :key="reason" class="rounded-xs bg-white px-1.5 py-0.5">{{ reason }}</span></p>
      <div class="overflow-x-auto">
        <table class="w-full min-w-[720px] border-collapse text-left [&_td]:border-t [&_td]:border-(--line) [&_td]:px-3 [&_td]:py-2 [&_th]:px-3 [&_th]:py-1.5 [&_th]:text-xs [&_th]:font-semibold [&_th]:text-(--muted) [&_th]:uppercase">
          <thead><tr><th>Keep</th><th>Profile</th><th>Contact</th><th>Birthday</th><th class="text-right">Stays</th><th>Last stay</th><th class="text-right"><span class="sr-only">Merge</span></th></tr></thead>
          <tbody>
            <tr v-for="guest in group.guests" :key="guest.id" :class="keep[group.key] === guest.id ? 'bg-[#f6f1f9]' : ''">
              <td><input v-model="keep[group.key]" type="radio" :name="`keep-${group.key}`" :value="guest.id" class="accent-(--plum)" :aria-label="`Keep ${guest.full_name} #${guest.id}`" /></td>
              <td><p class="font-semibold">{{ guest.full_name }} <span class="font-normal text-(--muted)">#{{ guest.id }}</span></p><p class="text-xs text-(--muted)">Created {{ date(guest.created_at) }}<template v-if="guest.nationality"> · {{ guest.nationality }}</template><span v-if="guest.restriction" class="ml-1 font-semibold text-[#b4233c]">· {{ guest.restriction }}</span></p></td>
              <td><span class="block">{{ guest.email || '—' }}</span><span class="block text-xs">{{ guest.phone || '' }}</span></td>
              <td class="tabular-nums">{{ date(guest.date_of_birth) }}</td>
              <td class="text-right tabular-nums">{{ guest.visits }}</td>
              <td class="tabular-nums">{{ date(guest.last_stay) }}</td>
              <td class="text-right">
                <template v-if="keep[group.key] !== guest.id && can('restrict-guests')">
                  <button v-if="confirming?.group !== group.key || confirming.duplicateId !== guest.id" type="button" class="inline-flex items-center gap-1 rounded-sm border border-(--line) px-2.5 py-1 font-semibold text-(--plum) hover:border-(--plum)" @click="confirming = { group: group.key, duplicateId: guest.id }"><GitMerge :size="13" aria-hidden="true" /> Merge into kept</button>
                  <span v-else class="inline-flex items-center gap-1.5"><button type="button" class="rounded-sm bg-(--plum) px-2.5 py-1 font-semibold text-white disabled:opacity-60" :disabled="merging" @click="merge(group, guest.id)">Confirm merge</button><button type="button" class="rounded-sm px-2 py-1 hover:bg-(--canvas)" @click="confirming = null">Cancel</button></span>
                </template>
                <span v-else-if="keep[group.key] === guest.id" class="text-xs font-semibold text-(--plum)">Kept</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</template>
