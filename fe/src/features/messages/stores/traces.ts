import { computed, ref } from 'vue'
import { traceApi, type ApiTrace } from '@/api/traces'

/** Every message the signed-in user can see (the API filters by department). */
export const traces = ref<ApiTrace[]>([])
export const openTraceCount = computed(() => traces.value.filter((trace) => trace.status === 'Open').length)

export async function loadTraces() {
  traces.value = await traceApi.list()
}
