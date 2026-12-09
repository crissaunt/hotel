<script setup lang="ts">
import { computed, ref } from 'vue'
import { housekeepingRooms } from '@/features/housekeeping/stores/housekeeping'
import { housekeepingStaffMembers, housekeepingRoomAssignments } from '@/features/housekeeping/stores/housekeepingStaff'

type StaffTab = 'Staff List' | 'Responsible for'
const tabs: StaffTab[] = ['Staff List', 'Responsible for']
const activeTab = ref<StaffTab>('Responsible for')
const showAssignModal = ref(false)
const assignmentError = ref('')
const roomSearch = ref('')
const assignmentForm = ref({ staffName: '', label: '' })
const selectedRooms = ref<string[]>([])
const allRoomNumbers = computed(() => housekeepingRooms.value.map((room) => room.number).sort((a, b) => a.localeCompare(b)))
const filteredAssignments = computed(() => [...housekeepingRoomAssignments.value].sort((a, b) => a.staffName.localeCompare(b.staffName)))
const roomCandidates = computed(() => allRoomNumbers.value.filter((room) => !roomSearch.value.trim() || room.toLowerCase().includes(roomSearch.value.trim().toLowerCase())))
const assignedRooms = computed(() => new Set(housekeepingRoomAssignments.value.flatMap((item) => item.rooms)))
const uncoveredRooms = computed(() => allRoomNumbers.value.filter((room) => !assignedRooms.value.has(room)))
function assignedTo(room: string) {
  return housekeepingRoomAssignments.value.find((assignment) => assignment.rooms.includes(room))?.staffName || ''
}
function openAssignModal() {
  assignmentError.value = ''
  roomSearch.value = ''
  selectedRooms.value = []
  assignmentForm.value = { staffName: '', label: '' }
  showAssignModal.value = true
}
function toggleRoom(room: string) {
  selectedRooms.value = selectedRooms.value.includes(room)
    ? selectedRooms.value.filter((item) => item !== room)
    : [...selectedRooms.value, room]
}
function selectUncoveredRooms() { selectedRooms.value = [...uncoveredRooms.value] }
function clearRooms() { selectedRooms.value = [] }
function saveAssignment() {
  if (!assignmentForm.value.staffName || !selectedRooms.value.length || !assignmentForm.value.label.trim()) {
    assignmentError.value = 'Choose an attendant, select at least one room, and add a coverage label.'
    return
  }
  const rooms = [...new Set(selectedRooms.value)]
  housekeepingRoomAssignments.value.forEach((assignment) => {
    assignment.rooms = assignment.rooms.filter((room) => !rooms.includes(room))
  })
  housekeepingRoomAssignments.value = housekeepingRoomAssignments.value.filter((assignment) => assignment.rooms.length > 0)
  const existing = housekeepingRoomAssignments.value.find((assignment) => assignment.staffName === assignmentForm.value.staffName
    && assignment.label.trim().toLowerCase() === assignmentForm.value.label.trim().toLowerCase())
  if (existing) existing.rooms = [...new Set([...existing.rooms, ...rooms])].sort((a, b) => a.localeCompare(b))
  else housekeepingRoomAssignments.value.push({
    id: `RSA-${Date.now().toString(36).toUpperCase()}`,
    staffName: assignmentForm.value.staffName,
    rooms: rooms.sort((a, b) => a.localeCompare(b)),
    label: assignmentForm.value.label.trim(),
  })
  showAssignModal.value = false
}
</script>

<template>
  <section class="space-y-4">
    <header>
      <p class="text-sm leading-[1.4] font-medium text-[#675e70]">Housekeeping &amp; Maintenance <span class="px-1 text-[#c3bcc9]">/</span> Staff</p>
      <h1 class="mt-1 font-serif text-3xl font-medium tracking-[-0.035em] text-[#30243e]">Staff management</h1>
    </header>

    <div class="overflow-hidden rounded-lg border border-[#e5e8eb] bg-white">
      <nav class="flex flex-wrap gap-1 border-b border-[#e8ebef] p-2" aria-label="Staff views"><button v-for="tab in tabs" :key="tab" class="rounded-md px-3 py-2 text-xs font-medium" :class="activeTab === tab ? 'border border-[#e2e6eb] bg-white text-[#26323c] shadow-sm' : 'text-[#697681] hover:bg-[#f8fafc]'" @click="activeTab = tab">{{ tab }}</button></nav>

      <div v-if="activeTab === 'Responsible for'" class="p-3">
        <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
          <div>
            <p class="text-xs text-[#687681]">Assign ongoing room responsibility to each attendant.</p>
            <div class="mt-2 rounded-md border px-3 py-2 text-xs" :class="uncoveredRooms.length ? 'border-[#f2dfb9] bg-[#fffaf0] text-[#7e642b]' : 'border-[#cfe5d8] bg-[#f3f8f4] text-[#4a7356]'">
              <strong>{{ assignedRooms.size }}/{{ allRoomNumbers.length }} rooms assigned · {{ uncoveredRooms.length }} unassigned</strong>
              <details v-if="uncoveredRooms.length" class="mt-1"><summary class="cursor-pointer">Show unassigned rooms</summary><span class="mt-1 block">{{ uncoveredRooms.join(', ') }}</span></details>
            </div>
          </div>
          <button class="rounded-md bg-[#1768d5] px-3 py-2.5 text-xs font-medium text-white hover:bg-[#0f5dc4]" @click="openAssignModal">Assign rooms</button>
        </div>

        <div class="overflow-x-auto rounded-md border border-[#edf0f3]"><table class="w-full min-w-[560px] border-collapse text-left"><thead class="bg-[#fafbfc] text-xs uppercase tracking-[0.05em] text-[#67737d]"><tr><th class="px-3 py-2.5">Responsible ↑</th><th class="px-3 py-2.5">Rooms</th><th class="px-3 py-2.5">Label</th></tr></thead><tbody><tr v-for="assignment in filteredAssignments" :key="assignment.id" class="border-t border-[#edf0f3] text-xs text-[#46515a]"><td class="px-3 py-3 font-medium text-[#303c45]">{{ assignment.staffName }}</td><td class="max-w-[420px] px-3 py-3"><span class="block truncate">{{ assignment.rooms.join(', ') }}</span><small class="mt-0.5 block text-xs text-[#87929a]">({{ assignment.rooms.length }})</small></td><td class="px-3 py-3">{{ assignment.label }}</td></tr><tr v-if="filteredAssignments.length === 0"><td colspan="3" class="px-3 py-10 text-center text-xs text-[#818b93]">No room assignments yet.</td></tr></tbody></table></div>
      </div>

      <div v-else-if="activeTab === 'Staff List'" class="overflow-x-auto p-3"><table class="w-full min-w-[560px] border-collapse text-left"><thead class="bg-[#fafbfc] text-xs uppercase text-[#67737d]"><tr><th class="px-3 py-2.5">Staff ID</th><th class="px-3 py-2.5">Name</th><th class="px-3 py-2.5">Role</th><th class="px-3 py-2.5">Status</th></tr></thead><tbody><tr v-for="person in housekeepingStaffMembers" :key="person.id" class="border-t border-[#edf0f3] text-xs text-[#46515a]"><td class="px-3 py-2.5">{{ person.id }}</td><td class="px-3 py-2.5 font-medium">{{ person.name }}</td><td class="px-3 py-2.5">{{ person.role }}</td><td class="px-3 py-2.5">{{ person.status }}</td></tr></tbody></table></div>

    </div>

    <div v-if="showAssignModal" class="fixed inset-0 z-[60] flex items-center justify-center overflow-y-auto bg-[rgb(24_34_39_/_38%)] p-[16px]" @click.self="showAssignModal = false"><section class="w-[min(100%,460px)] border border-[#e6e0eb] rounded-sm bg-white p-[22px] text-[#22182a] shadow-[0_18px_55px_rgb(34_24_42/18%)] max-[420px]:p-[18px] max-h-[90vh] max-w-[620px] overflow-y-auto text-left" role="dialog" aria-modal="true" aria-labelledby="assign-rooms-title"><header class="flex items-start justify-between"><div><p class="text-sm leading-[1.4] font-medium text-[#675e70]">Housekeeping · room coverage</p><h2 id="assign-rooms-title" class="mt-1 font-serif text-xl text-[#30243e]">Assign rooms to an attendant</h2><p class="mt-1 text-xs text-[#7d8991]">Select rooms and assign one person to be responsible for them.</p></div><button aria-label="Close room assignment" class="rounded-md p-1.5 text-[#8c858f]" @click="showAssignModal = false">×</button></header><div class="mt-4 grid gap-3 sm:grid-cols-2"><label class="block text-sm font-semibold text-[#675e70]">Attendant<select v-model="assignmentForm.staffName" class="block h-[40px] w-full border border-[#e6e0eb] rounded-sm bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none mt-1"><option value="">Choose staff</option><option v-for="person in housekeepingStaffMembers" :key="person.id" :value="person.name">{{ person.name }}</option></select></label><label class="block text-sm font-semibold text-[#675e70]">Label<input v-model="assignmentForm.label" class="block h-[40px] w-full border border-[#e6e0eb] rounded-sm bg-white px-[10px] text-sm font-normal text-[#22182a] focus:border-[#35004b] focus:shadow-[0_0_0_3px_#f1e9f5] focus:outline-none mt-1" placeholder="e.g. Lower floors" /></label></div><div class="mt-4 flex flex-wrap items-center justify-between gap-2"><p class="text-xs font-medium text-[#66737d]">Rooms ({{ selectedRooms.length }} selected)</p><div class="flex gap-2"><button class="rounded-md border border-[#e5e8ec] px-2.5 py-1.5 text-xs text-[#5d6972]" @click="selectUncoveredRooms">Select unassigned</button><button class="rounded-md border border-[#e5e8ec] px-2.5 py-1.5 text-xs text-[#5d6972]" @click="clearRooms">Clear</button></div></div><label class="flex min-h-[38px] w-[min(320px,100%)] items-center gap-[8px] border border-[#e6e0eb] rounded-sm bg-white px-[10px] text-[#675e70] focus-within:border-[#35004b] focus-within:shadow-[0_0_0_3px_#f1e9f5] [&_input]:w-full [&_input]:border-0 [&_input]:bg-transparent [&_input]:text-sm [&_input]:text-[#22182a] [&_input]:outline-none mt-2"><span aria-hidden="true">⌕</span><span class="sr-only">Search rooms</span><input v-model="roomSearch" placeholder="Search room numbers..." /></label><div class="mt-2 grid max-h-52 grid-cols-3 gap-2 overflow-y-auto rounded-md border border-[#e0e4e8] p-2 sm:grid-cols-6"><button v-for="room in roomCandidates" :key="room" class="rounded-md border px-2 py-2 text-left" :class="selectedRooms.includes(room) ? 'border-[#1672d9] bg-[#eff6ff]' : 'border-[#e5e9ed] hover:bg-[#fafbfd]'" @click="toggleRoom(room)"><strong class="block text-xs text-[#303c45]">{{ room }}</strong><small class="mt-0.5 block truncate text-xs" :class="assignedTo(room) ? 'text-[#9a6d25]' : 'text-[#43805c]'">{{ assignedTo(room) || 'Unassigned' }}</small></button></div><p v-if="assignmentError" class="mt-3 text-xs text-[#a25454]">{{ assignmentError }}</p><footer class="mt-5 flex justify-end gap-2"><button class="inline-flex min-h-[38px] items-center justify-center gap-[6px] border border-[#e6e0eb] rounded-sm bg-white px-[14px] text-sm font-medium text-[#22182a] hover:bg-[#f7f5f9]" @click="showAssignModal = false">Cancel</button><button class="inline-flex min-h-[38px] items-center justify-center gap-[6px] border border-[#35004b] rounded-sm bg-[#35004b] px-[14px] text-sm font-semibold whitespace-nowrap text-white hover:enabled:bg-[#4a0a66] disabled:cursor-not-allowed disabled:opacity-[.45] in-data-shell:border-[#35004b] in-data-shell:bg-[#35004b] in-data-shell:text-white in-data-shell:enabled:hover:border-[#4a0a66] in-data-shell:enabled:hover:bg-[#4a0a66]" @click="saveAssignment">Save coverage</button></footer></section></div>
  </section>
</template>
