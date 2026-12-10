<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router'
import {
  BedDouble,
  BriefcaseBusiness,
  BookMarked,
  CalendarDays,
  ChartNoAxesCombined,
  ChevronLeft,
  CircleDollarSign,
  ClipboardList,
  ConciergeBell,
  DoorOpen,
  FileText,
  Grid2X2,
  LogOut,
  MessageSquare,
  MoonStar,
  Shield,
  CircleUserRound,
  UserRound,
  UsersRound,
  Utensils,
  X,
  SprayCan,
} from '@lucide/vue'
import { can, currentUser, signOut } from '@/features/auth/session'
import { routeAllowed } from '@/features/auth/access'
import { loadError, loadFrontOffice, loadState } from '@/features/front-office/stores/frontOfficeData'
import { businessDate } from '@/features/front-office/stores/nightAudit'
import { formatHotelDate } from '@/utils/time'
import { loadTraces, openTraceCount } from '@/features/messages/stores/traces'
import PageSkeleton from '@/features/shared/components/PageSkeleton.vue'

const route = useRoute()
const roleLabel = computed(() => (currentUser.value?.roles || []).map((role) => role.replaceAll('_', ' ')).join(', '))
const router = useRouter()

// Load hotel data from the API once a staff member is signed in.
watch(currentUser, (user) => {
  if (user) reload()
}, { immediate: true })
function reload() {
  loadFrontOffice().catch(() => {
    // The banner shows loadError.
  })
  refreshTraces()
}
// The Messages badge: refreshed on sign-in and whenever staff move to another screen.
function refreshTraces() {
  if (can('use-traces')) loadTraces().catch(() => undefined)
}
watch(() => route.path, () => { if (currentUser.value) refreshTraces() })
// While a page's code downloads on first visit, show that page's skeleton rather than leaving the old page up.
// The short delay keeps already-downloaded pages from flashing a skeleton.
const pendingPath = ref<string | null>(null)
let pendingTimer: number | undefined
function clearPending() {
  window.clearTimeout(pendingTimer)
  pendingPath.value = null
}
const stopBeforeEach = router.beforeEach((to, from) => {
  window.clearTimeout(pendingTimer)
  if (to.path !== from.path && to.meta.public !== true && to.meta.adminPortal !== true) {
    pendingTimer = window.setTimeout(() => { pendingPath.value = to.path }, 120)
  }
})
const stopAfterEach = router.afterEach(clearPending)
const stopOnError = router.onError(clearPending)
onBeforeUnmount(() => { stopBeforeEach(); stopAfterEach(); stopOnError(); clearPending() })
const showSkeleton = computed(() => loadState.value === 'idle' || loadState.value === 'loading' || pendingPath.value !== null)

async function logout() {
  await signOut()
  await router.replace({ name: 'login' })
}
const allNavigation = [
  {
    label: 'Front Office Operations',
    items: [
      { label: 'Rooms', icon: BedDouble, to: '/rooms' },
      { label: 'Housekeeping', icon: SprayCan, to: '/housekeeping' },
      { label: 'Front Desk', icon: ClipboardList, to: '/front-desk' },
      { label: 'Room Calendar', icon: CalendarDays, to: '/calendar' },
      { label: 'Bookings', icon: BookMarked, to: '/bookings' },
      { label: 'Room transfer', icon: DoorOpen, to: '/room-transfers' },
      { label: 'Bell desk', icon: ConciergeBell, to: '/bell-desk' },
      { label: 'Luggage storage', icon: BriefcaseBusiness, to: '/luggage' },
      { label: 'Service charges', icon: ConciergeBell, to: '/charges' },
      { label: 'Invoices & payments', icon: FileText, to: '/invoices' },
      { label: 'Cashiering', icon: CircleDollarSign, to: '/cashiering' },
      { label: 'Clients', icon: UsersRound, to: '/clients' },
      { label: 'Reports & analysis', icon: ChartNoAxesCombined, to: '/reports' },
      { label: 'Night audit', icon: MoonStar, to: '/night-audit' },
      { label: 'Messages', icon: MessageSquare, to: '/messages' },
    ],
  },
  {
    label: 'Restaurant & Bar',
    items: [
      { label: 'POS Terminal', icon: CircleDollarSign, to: '/restaurant/pos' },
      { label: 'Messages', icon: MessageSquare, to: '/restaurant/messages' },
      { label: 'Transactions', icon: FileText, to: '/restaurant/transactions' },
      { label: 'Service', icon: ConciergeBell, to: '/restaurant/service' },
      { label: 'Menu', icon: FileText, to: '/restaurant/menu' },
      { label: 'Cashiering', icon: CircleDollarSign, to: '/restaurant/cashiering' },
      { label: 'Clients', icon: UsersRound, to: '/restaurant/clients' },
      { label: 'Supplies', icon: BriefcaseBusiness, to: '/restaurant/supplies' },
      { label: 'Reports & analysis', icon: ChartNoAxesCombined, to: '/restaurant/reports' },
      { label: 'Tables', icon: Grid2X2, to: '/restaurant/tables' },
      { label: 'Reservations', icon: CalendarDays, to: '/restaurant/reservations' },
      { label: 'Ready now', icon: Utensils, to: '/restaurant/kitchen' },
      { label: 'Meal plan guests', icon: Utensils, to: '/restaurant/meal-plans' },
      { label: 'Stock intake', icon: BriefcaseBusiness, to: '/restaurant/stock' },
    ],
  },
  {
    label: 'Housekeeping & Maintenance',
    items: [
      { label: 'Floor', icon: BedDouble, to: '/housekeeping/floor' },
      { label: 'Work', icon: ClipboardList, to: '/housekeeping/work' },
      { label: 'Messages', icon: MessageSquare, to: '/housekeeping/messages' },
      { label: 'Supplies', icon: BriefcaseBusiness, to: '/housekeeping/supplies' },
      { label: 'Staff', icon: UsersRound, to: '/housekeeping/staff' },
      { label: 'Reports', icon: ChartNoAxesCombined, to: '/housekeeping/reports' },
    ],
  },
  {
    label: 'Events & Conferences',
    items: [
      { label: 'Event Management', icon: CalendarDays, to: '/events/management' },
      { label: 'Venue Management', icon: Grid2X2, to: '/events/venues' },
      { label: 'Guest Rates', icon: CircleDollarSign, to: '/events/guest-rates' },
      { label: 'Reports & Analysis', icon: ChartNoAxesCombined, to: '/events/reports' },
      { label: 'Clients', icon: UsersRound, to: '/events/clients' },
      { label: 'Staff Management', icon: BriefcaseBusiness, to: '/events/staff' },
    ],
  },
]

// Only the screens the signed-in user's role allows; a department with none is hidden.
// Every operation is listed so staff can see the whole hotel. Pages a role cannot open show a lock and are not links;
// the router and the API still enforce the same rules.
const navigation = computed(() => allNavigation
  .map((group) => ({ ...group, items: group.items.map((item) => ({ ...item, allowed: routeAllowed(router.resolve(item.to)) })) })))


// Menu search (Ctrl+K): filters every department's pages by name.
const menuSearch = ref('')
const menuSearchInput = ref<HTMLInputElement | null>(null)
const sidebarOpen = ref(false)
const showUserMenu = ref(false)
const visibleNavigation = computed(() => {
  const query = menuSearch.value.trim().toLowerCase()
  if (!query) return navigation.value
  return navigation.value
    .map((group) => ({ ...group, items: group.items.filter((item) => item.label.toLowerCase().includes(query) || group.label.toLowerCase().includes(query)) }))
    .filter((group) => group.items.length > 0)
})
function openFirstMatch() {
  const first = visibleNavigation.value.flatMap((group) => group.items).find((item) => item.allowed)
  if (!first) return
  router.push(first.to)
  menuSearch.value = ''
  sidebarOpen.value = false
}
function onShellKeydown(event: KeyboardEvent) {
  if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
    event.preventDefault()
    sidebarOpen.value = true
    nextTick(() => menuSearchInput.value?.focus())
  } else if (event.key === 'Escape' && sidebarOpen.value) {
    sidebarOpen.value = false
  }
}
onMounted(() => window.addEventListener('keydown', onShellKeydown))
onBeforeUnmount(() => window.removeEventListener('keydown', onShellKeydown))
watch(() => route.path, () => { sidebarOpen.value = false })

// Small screens: a drawer opened by the header button. Desktop: a narrow icon rail that opens over the page
// while the pointer (or keyboard focus) is on it, and closes again when it leaves.
const sidebarHovered = ref(false)
let hoverTimer = 0
function hoverSidebar(open: boolean) {
  window.clearTimeout(hoverTimer)
  if (open) {
    sidebarHovered.value = true
    return
  }
  // A short delay before closing stops the menu flickering when the pointer briefly slips off its edge.
  hoverTimer = window.setTimeout(() => { sidebarHovered.value = false }, 60)
}
function sidebarFocusOut(event: FocusEvent) {
  const next = event.relatedTarget as Node | null
  if (!next || !(event.currentTarget as HTMLElement).contains(next)) hoverSidebar(false)
}
onBeforeUnmount(() => window.clearTimeout(hoverTimer))
/** The rail shows when the menu is neither hovered nor opened with Ctrl+K or the menu button. */
const sidebarCollapsed = computed(() => !sidebarHovered.value && !sidebarOpen.value)
const sidebarShown = computed(() => sidebarOpen.value)
function toggleSidebar() {
  sidebarOpen.value = !sidebarOpen.value
}

const routeBreadcrumb = computed(() => {
  const currentPath = route.path.replace(/\/$/, '') || '/'
  const navEntry = navigation.value.flatMap((group) => group.items.map((item) => ({ group: group.label, ...item })))
    .find((item) => item.to === currentPath)
  if (navEntry) return { section: navEntry.group, page: navEntry.label }

  const pathRoot = `/${currentPath.split('/')[1] || ''}`
  const section = pathRoot === '/housekeeping' ? 'Housekeeping & Maintenance'
    : pathRoot === '/restaurant' ? 'Restaurant & Bar'
      : pathRoot === '/events' ? 'Events & Conferences'
        : 'Front Office Operations'
  const lastSegment = currentPath.split('/').filter(Boolean).at(-1) || 'Home'
  const page = String(route.meta.title || lastSegment.replaceAll('-', ' '))
    .replace(/\b\w/g, (letter) => letter.toUpperCase())
  return { section, page }
})
// The hotel's business date from the API, not the calendar date: it moves forward when night audit closes the day.
const headerDate = computed(() => formatHotelDate(businessDate.value, {
  weekday: 'long', day: 'numeric', month: 'long', year: 'numeric',
}))
</script>

<template>
  <RouterView v-if="route.meta.public === true" />
  <template v-else-if="route.meta.adminPortal === true">
    <RouterView v-if="loadState === 'ready'" />
    <div v-else class="flex min-h-screen items-center justify-center text-xs text-[#6f5a80]" role="status">{{ loadState === 'error' ? loadError : 'Loading hotel data…' }} <button v-if="loadState === 'error'" class="ml-2 underline" @click="reload">Try again</button></div>
  </template>
  <div v-else data-shell class="flex h-dvh min-h-0 flex-col overflow-hidden bg-[#f7f5f9] text-[#22182a]">
    <div class="flex min-h-0 flex-1">
      <!-- Sidebar: every department's pages in one menu. Off-canvas on small screens. -->
      <div v-if="sidebarOpen" class="fixed inset-x-0 top-0 bottom-0 z-40 bg-[#22182a]/35 lg:bg-transparent" aria-hidden="true" @click="sidebarOpen = false" />
      <!-- Keeps the rail's width in the layout: on desktop the menu itself floats over the page. -->
      <div class="hidden w-14 shrink-0 lg:block" aria-hidden="true" />
      <aside id="main-menu" class="fixed top-0 bottom-0 left-0 z-50 flex w-68 overflow-hidden bg-white text-cthm-plum [transition:transform_.18s_ease,width_.18s_ease] lg:[transition:width_.1s_ease-out] motion-reduce:transition-none lg:translate-x-0" :class="[sidebarCollapsed ? 'lg:w-14 lg:border-r lg:border-gray-200' : 'lg:shadow-[8px_0_28px_rgba(34,24,42,.18)]', sidebarOpen ? 'translate-x-0 shadow-[8px_0_28px_rgba(34,24,42,.18)]' : '-translate-x-full']" aria-label="Main menu" @mouseenter="hoverSidebar(true)" @mouseleave="hoverSidebar(false)" @focusin="hoverSidebar(true)" @focusout="sidebarFocusOut">
        <div class="flex h-full w-68 shrink-0 flex-col" :class="sidebarCollapsed ? 'lg:hidden' : ''" :inert="sidebarCollapsed && !sidebarOpen ? true : undefined">
        <div class="flex items-center  gap-3 px-5 py-4">
          <img src="/cthm_seal.svg" alt="" class="size-8  shrink-0 object-contain" />
          <div class="min-w-0"><p class="text-base font-bold leading-tight text-cthm-plum">College of Tourism & Hospitality Management</p></div>
          <button class="ml-auto rounded-sm p-1.5 text-cthm-plum/80 hover:bg-cthm-plum/10 lg:hidden" aria-label="Close menu" @click="sidebarOpen = false"><X :size="18" /></button>
        </div>

        <nav class="menu-scroll mt-1 min-h-0 flex-1 border-y border-gray-200 py-1 overflow-y-auto px-3 " aria-label="Pages">
          <section v-for="group in visibleNavigation" :key="group.label" class="mt-1">
            <ul class="mb-2 mt-0.5 space-y-0.5">
              <li v-for="item in group.items.filter((i) => i.allowed)" :key="item.to">
                <RouterLink v-if="item.allowed" :to="item.to" class="group flex min-h-11 items-center gap-3.5 rounded-sm px-3 text-base transition-colors" :class="route.path === item.to ? 'bg-cthm-plum font-semibold text-white' : 'text-cthm-plum/85 hover:bg-cthm-plum/10 hover:text-cthm-plum'" :aria-current="route.path === item.to ? 'page' : undefined">
                  <component :is="item.icon" :size="20" :stroke-width="1.8" class="shrink-0" :class="route.path === item.to ? 'text-white' : 'text-cthm-plum/70 group-hover:text-cthm-plum'" />
                  <span class="min-w-0 flex-1 text-base font-medium truncate">{{ item.label }}</span>
                  <span v-if="item.label === 'Messages' && openTraceCount" class="rounded-sm  bg-red-500 px-2 text-xs font-semibold text-white">{{ openTraceCount }}</span>
                </RouterLink>
              </li>
            </ul>
          </section>
          <p v-if="!visibleNavigation.length" class="px-3 py-6 text-sm text-cthm-plum/70">No page called “{{ menuSearch }}”.</p>
        </nav>
        <RouterLink v-if="can('manage-settings')" to="/admin/overview" class="mx-3 mb-3 flex min-h-11 items-center gap-3.5 rounded-sm border-t border-cthm-plum/15 px-3 pt-1 text-base font-medium text-cthm-plum hover:bg-cthm-plum/10"><Shield :size="20" class="text-cthm-plum/70" /> Admin portal</RouterLink>
      </div>
      <!-- Collapsed rail: same rhythm as the open menu (header height, 44px rows, 2px gaps, 20px icons), so each icon stays put when the menu opens. -->
      <div v-if="sidebarCollapsed" class="hidden w-14 shrink-0 flex-col lg:flex">
        <div class="flex h-[75px] shrink-0 items-center justify-center">
          <button class="flex size-10 items-center justify-center rounded-sm hover:bg-cthm-plum/10" aria-label="Open menu" aria-controls="main-menu" :aria-expanded="false" @click="toggleSidebar"><img src="/cthm_seal.svg" alt="" class="size-8 object-contain" /></button>
        </div>
        <div class="menu-scroll mt-1 flex min-h-0 w-full flex-1 flex-col items-center gap-0.5 overflow-y-auto border-t border-gray-200 pt-[10px] pb-1">
          <template v-for="group in visibleNavigation" :key="group.label">
            <RouterLink v-for="item in group.items.filter((i) => i.allowed)" :key="item.to" :to="item.to" :title="item.label" :aria-label="item.label" class="flex size-11 shrink-0 items-center justify-center rounded-sm" :class="route.path === item.to ? 'bg-cthm-plum text-white' : 'text-cthm-plum/80 hover:bg-cthm-plum/10 hover:text-cthm-plum'" :aria-current="route.path === item.to ? 'page' : undefined"><component :is="item.icon" :size="20" :stroke-width="1.8" /></RouterLink>
          </template>
        </div>
      </div>
      </aside>

      <div class="flex min-w-0 flex-1 flex-col">
        <!-- Header: menu button on small screens, page name, and the account menu at the far right. -->
        <header class="flex shrink-0 items-center gap-3 bg-cthm-plum px-3 py-2 text-white sm:px-4">
          <button class="flex size-9 shrink-0 items-center justify-center rounded-sm text-white hover:bg-white/10 lg:hidden" :aria-label="sidebarShown ? 'Close menu' : 'Open menu'" aria-controls="main-menu" :aria-expanded="sidebarOpen" @click="toggleSidebar"><ChevronLeft :size="18" class="transition-transform motion-reduce:transition-none" :class="sidebarOpen ? '' : 'rotate-180'" /></button>
          <h1 class="min-w-0 truncate text-lg font-semibold tracking-[-0.01em] text-white">{{ routeBreadcrumb.section }}</h1>
          <div class="ml-auto flex items-center gap-2">
            <RouterLink to="/night-audit" class="relative flex size-9 items-center justify-center rounded-full text-white hover:bg-white/10" aria-label="Night audit" title="Night audit"><MoonStar :size="18" /></RouterLink>
            <RouterLink to="/messages" class="relative flex size-9 items-center justify-center rounded-full text-white hover:bg-white/10" aria-label="Messages" title="Messages"><MessageSquare :size="18" /><span v-if="openTraceCount" class="absolute -right-0.5 -top-0.5 rounded-sm bg-red-500 px-1 text-xs font-semibold text-white">{{ openTraceCount }}</span></RouterLink>
          </div>
          <div v-if="currentUser" class="relative">
            <button class="flex size-9 items-center justify-center rounded-full text-white hover:bg-white/10" aria-label="Account" aria-haspopup="dialog" :aria-expanded="showUserMenu" @click="showUserMenu = !showUserMenu"><CircleUserRound :size="20" /></button>
            <div v-if="showUserMenu" class="fixed inset-0 z-40" aria-hidden="true" @click="showUserMenu = false" />
            <div v-if="showUserMenu" role="dialog" aria-label="Account" class="absolute right-0 top-full z-50 mt-2 w-75 overflow-hidden rounded-md border border-[#e6e0eb] bg-white text-[#22182a] shadow-[0_12px_40px_rgb(34_24_42/18%)]">
              <div class="flex items-center gap-4 p-4">
                <div class="flex size-16 shrink-0 items-center justify-center rounded-sm bg-[#ececec] text-black"><UserRound :size="40" /></div>
                <div class="min-w-0"><p class="truncate text-base uppercase text-[#22182a]">{{ currentUser.name }}</p><p v-if="roleLabel" class="truncate text-sm text-[#8c8c8c]">{{ roleLabel }}</p></div>
              </div>
              <div class="border-t border-[#e6e0eb]"><button class="flex w-full items-center gap-3 px-4 py-3 text-base text-[#22182a] hover:bg-[#f7f5f9]" @click="showUserMenu = false; logout()"><LogOut :size="18" /> Sign-Out</button></div>
            </div>
          </div>
        </header>
        <!-- Top strip: business date, always visible. -->

        <div v-if="loadState === 'error'" class="flex items-center justify-center gap-3 border-b border-[#f0d3d3] bg-[#fdf3f3] px-4 py-2 text-sm text-[#9b2c3a]" role="alert">{{ loadError }} <button class="font-medium underline" @click="reload">Try again</button></div>

        <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain bg-gray-200 p-2 sm:p-3" role="region" aria-label="Page content" tabindex="0">
          <main class="mx-auto min-h-full  max-w-full rounded-sm border border-[#e6e0eb] bg-white p-3 ">
            <!-- Screens read the business date and rooms when they open, so they wait for the first load from the API. -->
            <!-- A skeleton shaped like the page stands in while hotel data or the page itself loads. -->
            <PageSkeleton v-if="showSkeleton && loadState !== 'error'" :path="pendingPath || route.path" />
            <div v-if="loadState === 'ready'" v-show="!showSkeleton" class="contents"><RouterView /></div>
            <p v-else-if="loadState === 'error'" class="py-16 text-center text-sm text-[#675e70]">The hotel data could not be loaded.</p>
          </main>
        </div>

      </div>
    </div>
  </div>
</template>
