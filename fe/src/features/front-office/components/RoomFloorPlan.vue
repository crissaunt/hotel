<script setup lang="ts">
import { computed } from 'vue'
import { corridorSides } from '@/features/front-office/roomBoard'
import type { HousekeepingRoom } from '@/features/housekeeping/stores/housekeeping'

/**
 * Each floor laid out as a corridor: odd-numbered rooms on one side, even on the other, with the lift and stairs
 * in the middle. Tiles take the room's status colour, so a supervisor can walk the floor from the screen.
 */
const props = defineProps<{
  rooms: HousekeepingRoom[]
  status: (number: string) => string
  tone: (number: string) => string
  detail: (number: string) => string
}>()
const emit = defineEmits<{ open: [number: string, event: Event] }>()

const floors = computed(() => {
  const byFloor = new Map<string, HousekeepingRoom[]>()
  for (const room of props.rooms) {
    const key = `${room.building ? `${room.building} · ` : ''}Floor ${room.floor}`
    byFloor.set(key, [...(byFloor.get(key) || []), room])
  }
  return [...byFloor.entries()]
    .sort(([, a], [, b]) => (a[0]!.building || '').localeCompare(b[0]!.building || '') || a[0]!.floor - b[0]!.floor)
    .map(([label, rooms]) => {
      const { odd, even } = corridorSides(rooms)
      // The lift sits halfway along the corridor.
      const half = (side: HousekeepingRoom[]) => [side.slice(0, Math.ceil(side.length / 2)), side.slice(Math.ceil(side.length / 2))] as const
      return { label, odd: half(odd), even: half(even) }
    })
})
</script>

<template>
  <div class="mt-[16px] space-y-4">
    <section v-for="floor in floors" :key="floor.label" class="rounded-sm border border-(--line) bg-white p-3" :aria-label="floor.label">
      <h2 class="mb-2 text-sm font-semibold">{{ floor.label }}</h2>
      <div class="overflow-x-auto">
        <div class="grid min-w-max gap-y-1.5">
          <template v-for="side in (['odd', 'even'] as const)" :key="side">
            <div class="flex items-stretch gap-1.5" :class="side === 'even' ? 'order-3' : 'order-1'">
              <template v-for="(half, halfIndex) in floor[side]" :key="halfIndex">
                <div v-if="halfIndex === 1" class="w-[64px] shrink-0" aria-hidden="true" />
                <button v-for="room in half" :key="room.number" type="button" class="flex h-[64px] w-[92px] shrink-0 flex-col justify-between rounded-sm border border-(--tone) bg-(--tone-soft) p-1.5 text-left text-(--tone) hover:shadow-[0_0_0_2px_var(--tone)]" :class="tone(room.number)" :aria-label="`Room ${room.number}, ${status(room.number)}`" @click="emit('open', room.number, $event)">
                  <b class="text-sm text-(--ink) tabular-nums">{{ room.number }}</b>
                  <span class="truncate text-[11px] font-semibold">{{ status(room.number) }}</span>
                  <span class="truncate text-[11px] text-(--muted)">{{ detail(room.number) }}</span>
                </button>
              </template>
            </div>
          </template>
          <!-- The corridor between the two sides, with the lift and stairs halfway. -->
          <div class="order-2 flex h-[26px] items-center rounded-xs bg-(--canvas) px-3 text-[11px] font-semibold tracking-[0.08em] text-(--muted) uppercase" aria-hidden="true">Corridor<span class="mx-auto rounded-xs bg-white px-2 py-0.5">Lift · Stairs</span></div>
        </div>
      </div>
    </section>
    <p v-if="!floors.length" class="rounded-sm border border-dashed border-(--line) bg-white p-6 text-center text-sm text-(--muted)">No rooms match the filters.</p>
  </div>
</template>
