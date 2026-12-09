<script setup lang="ts">
import { computed, ref } from 'vue'
import { ArrowDownToLine, ArrowRightLeft, Check, Lock, Plus, Undo2, X } from '@lucide/vue'
import { peso } from '@/utils/money'
import { formatHotelTime } from '@/utils/time'
import { currentCashier } from '@/features/front-office/stores/cashier'
import {
  cashboxEvents, cashboxes, cashboxHeldBy, cashDrops, countTotal, emptyCounts, handOverCashbox, issueCashbox, recordCashDrop, returnCashbox,
  type Cashbox, type DenominationCounts,
} from '@/features/front-office/stores/cashbox'
import DenominationCount from './DenominationCount.vue'

const emit = defineEmits<{ notice: [message: string] }>()

const myBox = computed(() => cashboxHeldBy(currentCashier.value))
const boxName = (id: string) => cashboxes.value.find((box) => box.id === id)?.name || id
const time = (value?: string) => (value ? formatHotelTime(value, { hour: '2-digit', minute: '2-digit' }) : '')
const dropsToday = computed(() => cashDrops.value.reduce((sum, drop) => sum + drop.amount, 0))
const inSafe = computed(() => cashboxes.value.filter((box) => box.status === 'In safe').length)

// One dialog handles every movement: issue from the safe, hand over between cashiers, return to the safe, or a cash drop.
type Action = 'Issue' | 'Hand over' | 'Return' | 'Drop'
const action = ref<Action | null>(null)
const box = ref<Cashbox | null>(null)
const counts = ref<DenominationCounts>(emptyCounts())
const person = ref('')
const witness = ref('')
const envelope = ref('')
const note = ref('')
const error = ref('')

const titles: Record<Action, string> = { Issue: 'Issue cashbox', 'Hand over': 'Hand over cashbox', Return: 'Return cashbox to the safe', Drop: 'Cash drop' }
const intro = computed(() => {
  if (!box.value || !action.value) return ''
  if (action.value === 'Issue') return `Count the ${peso(box.value.float)} float with the general cashier or duty manager before signing for ${box.value.name}.`
  if (action.value === 'Hand over') return `Count ${box.value.name} together with the next cashier. The box should hold its ${peso(box.value.float)} float: drop any takings first.`
  if (action.value === 'Return') return `Drop your takings first, then count the ${peso(box.value.float)} float back into ${box.value.name} with a witness.`
  return `Put the cash above the ${peso(box.value.float)} float into a sealed drop envelope and count it with a witness before it goes into the drop safe.`
})
const expected = computed(() => (action.value && action.value !== 'Drop' ? box.value?.float : undefined))

function start(next: Action, target: Cashbox) {
  action.value = next
  box.value = target
  counts.value = emptyCounts()
  person.value = next === 'Issue' ? currentCashier.value : ''
  witness.value = ''
  envelope.value = ''
  note.value = ''
  error.value = ''
}
function close() {
  action.value = null
  box.value = null
}

function save() {
  const target = box.value
  if (!target || !action.value) return
  const total = countTotal(counts.value)
  const name = person.value.trim()
  if (!witness.value.trim()) return void (error.value = 'Enter the witness who counted with you.')
  if (total <= 0) return void (error.value = 'Count the cash by denomination.')
  if ((action.value === 'Issue' || action.value === 'Hand over') && !name) return void (error.value = 'Enter who takes the box.')
  if ((action.value === 'Issue' || action.value === 'Hand over') && cashboxHeldBy(name) && cashboxHeldBy(name) !== target) return void (error.value = `${name} already holds ${cashboxHeldBy(name)!.name}. A cashier holds one box at a time.`)
  if (action.value === 'Drop' && !envelope.value.trim()) return void (error.value = 'Enter the drop envelope number.')
  const off = expected.value !== undefined && Math.abs(total - expected.value) > 0.005
  if (off && !note.value.trim()) return void (error.value = 'The count does not match the float. Explain the difference in the note.')

  const memo = note.value.trim() || undefined
  if (action.value === 'Issue') issueCashbox(target, name, witness.value.trim(), counts.value, memo)
  else if (action.value === 'Hand over') handOverCashbox(target, name, witness.value.trim(), counts.value, memo)
  else if (action.value === 'Return') returnCashbox(target, witness.value.trim(), counts.value, memo)
  else recordCashDrop(target, envelope.value.trim(), witness.value.trim(), counts.value, memo)

  const done: Record<Action, string> = {
    Issue: `${target.name} issued to ${name}.`,
    'Hand over': `${target.name} handed over to ${name}.`,
    Return: `${target.name} returned to the safe.`,
    Drop: `Drop of ${peso(total)} in envelope ${envelope.value.trim()} recorded.`,
  }
  emit('notice', done[action.value])
  close()
}
</script>

<template>
  <div class="ledger">
    <section class="space-y-4 border-b border-[var(--rule)] px-5 py-6">
      <div class="flex flex-wrap items-start justify-between gap-3">
        <h2 class="section-title">Cashboxes</h2>
        <p class="hint">Kept in this browser only. Resets when the page reloads.</p>
      </div>
      <div class="grid grid-cols-2 gap-x-8 gap-y-5 sm:grid-cols-4">
        <div><p class="stat-label">Your cashbox</p><p class="display stat-sm">{{ myBox ? myBox.name : 'None' }}</p></div>
        <div><p class="stat-label">In the safe</p><p class="display stat-sm">{{ inSafe }} of {{ cashboxes.length }}</p></div>
        <div><p class="stat-label">Cash dropped</p><p class="display stat-sm">{{ peso(dropsToday) }}</p></div>
        <div><p class="stat-label">Drops</p><p class="display stat-sm">{{ cashDrops.length }}</p></div>
      </div>
      <p class="hint max-w-[80ch]">Each box holds a fixed float. It is counted and signed for whenever it leaves or comes back to the safe. Takings above the float go into a sealed drop envelope, never back into the box.</p>
    </section>

    <div class="overflow-x-auto">
      <table class="min-w-[820px]">
        <thead><tr><th>Box</th><th class="r">Float</th><th>Status</th><th>Held by</th><th>Since</th><th class="pr-5 text-right">Action</th></tr></thead>
        <tbody>
          <tr v-for="item in cashboxes" :key="item.id">
            <td><span class="font-semibold">{{ item.name }}</span> <span class="hint">{{ item.id }}</span></td>
            <td class="r">{{ peso(item.float) }}</td>
            <td><span class="pill" :class="item.status === 'Issued' ? 'tone-info' : 'tone-muted'"><Lock v-if="item.status === 'In safe'" :size="11" class="mr-1" />{{ item.status }}</span></td>
            <td>{{ item.holder || '—' }}</td>
            <td class="text-[var(--muted)]">{{ time(item.issuedAt) || '—' }}</td>
            <td class="pr-5 text-right">
              <div class="inline-flex gap-2">
                <button v-if="item.status === 'In safe'" class="btn btn-sm btn-primary" @click="start('Issue', item)"><Plus :size="13" /> Issue</button>
                <template v-else>
                  <button class="btn btn-sm" @click="start('Drop', item)"><ArrowDownToLine :size="13" /> Drop</button>
                  <button class="btn btn-sm" @click="start('Hand over', item)"><ArrowRightLeft :size="13" /> Hand over</button>
                  <button class="btn btn-sm" @click="start('Return', item)"><Undo2 :size="13" /> Return</button>
                </template>
              </div>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <section class="border-t border-[var(--rule)] px-5 pt-6 pb-2"><h2 class="section-title">Cash drops</h2></section>
    <div class="overflow-x-auto">
      <table class="min-w-[820px]">
        <thead><tr><th>Time</th><th>Envelope</th><th>Box</th><th>Cashier</th><th>Witness</th><th class="r">Amount</th></tr></thead>
        <tbody>
          <tr v-for="drop in cashDrops" :key="drop.id">
            <td class="text-[var(--muted)]">{{ time(drop.at) }}</td>
            <td class="font-semibold">{{ drop.envelope }}<span v-if="drop.note" class="hint block font-normal">{{ drop.note }}</span></td>
            <td>{{ boxName(drop.boxId) }}</td>
            <td>{{ drop.cashier }}</td>
            <td>{{ drop.witness }}</td>
            <td class="r">{{ peso(drop.amount) }}</td>
          </tr>
          <tr v-if="!cashDrops.length"><td colspan="6" class="py-8 text-center text-[var(--muted)]">No drops yet.</td></tr>
        </tbody>
      </table>
    </div>

    <section class="border-t border-[var(--rule)] px-5 pt-6 pb-2"><h2 class="section-title">Issue and return log</h2></section>
    <div class="overflow-x-auto">
      <table class="min-w-[820px]">
        <thead><tr><th>Time</th><th>Box</th><th>Movement</th><th>From → to</th><th>Witness</th><th class="r">Counted</th><th class="r">Over / short</th></tr></thead>
        <tbody>
          <tr v-for="event in cashboxEvents" :key="event.id">
            <td class="text-[var(--muted)]">{{ time(event.at) }}</td>
            <td>{{ boxName(event.boxId) }}</td>
            <td>{{ event.kind }}<span v-if="event.note" class="hint block">{{ event.note }}</span></td>
            <td>{{ event.from }} → {{ event.to }}</td>
            <td>{{ event.witness }}</td>
            <td class="r">{{ peso(event.counted) }}</td>
            <td class="r" :class="event.variance < -0.005 ? 'text-[#9c4343]' : event.variance > 0.005 ? 'text-[#8a6234]' : 'text-[#3f7a54]'">{{ peso(event.variance) }}</td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="action && box" class="backdrop" @click.self="close">
      <section class="dialog w-[min(560px,calc(100vw-32px))]" role="dialog" aria-modal="true" aria-labelledby="cashbox-dialog-title">
        <header class="flex items-start justify-between gap-4 border-b border-[var(--rule)] px-6 py-5">
          <div>
            <p class="text-sm text-[var(--muted)]">{{ box.name }} · {{ peso(box.float) }} float</p>
            <h2 id="cashbox-dialog-title" class="display mt-1 text-2xl leading-tight font-semibold">{{ titles[action] }}</h2>
          </div>
          <button class="icon-btn" aria-label="Close" @click="close"><X :size="16" /></button>
        </header>
        <div class="space-y-4 overflow-y-auto px-6 py-5">
          <p class="border-l-2 border-[var(--plum)] bg-[var(--plum-wash)] px-4 py-2.5 text-sm">{{ intro }}</p>
          <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <label v-if="action === 'Issue' || action === 'Hand over'" class="field">{{ action === 'Issue' ? 'Issued to' : 'Next cashier' }}
              <input v-model="person" class="input" />
            </label>
            <label v-if="action === 'Drop'" class="field">Envelope number
              <input v-model="envelope" class="input" placeholder="e.g. ENV-2042" />
            </label>
            <label class="field">Witness
              <input v-model="witness" class="input" placeholder="General cashier or duty manager" />
            </label>
          </div>
          <DenominationCount v-model="counts" :expected="expected" />
          <label class="field">Note {{ expected !== undefined ? '(required if the count is off)' : '(optional)' }}
            <input v-model="note" class="input" />
          </label>
          <p v-if="error" role="alert" class="text-sm text-[#9c4343]">{{ error }}</p>
        </div>
        <footer class="flex justify-end gap-2 border-t border-[var(--rule)] px-6 py-4">
          <button class="btn" @click="close">Cancel</button>
          <button class="btn btn-primary" @click="save"><Check :size="14" /> Sign and save</button>
        </footer>
      </section>
    </div>
  </div>
</template>

<style scoped src="./cashiering.css"></style>
