import { setUnauthorizedHandler } from '@/api/http'
import { isAdmin, restoreSession } from '@/features/auth/session'
import { routeAllowed, type RoutePermission } from '@/features/auth/access'
import { ADMIN_HOME, adminPortalRedirect } from '@/features/auth/adminPortal'
import { createRouter, createWebHistory } from 'vue-router'
const RoomsView = () => import('@/features/front-office/views/RoomsView.vue')
const FrontOfficeHousekeepingView = () => import('@/features/front-office/views/FrontOfficeHousekeepingView.vue')
const FrontOfficeCalendarView = () => import('@/features/front-office/views/ReservationsView.vue')
const FrontDeskView = () => import('@/features/front-office/views/FrontDeskView.vue')
const RoomTransferView = () => import('@/features/front-office/views/RoomTransferView.vue')
const InvoicesView = () => import('@/features/front-office/views/InvoicesView.vue')
const CashieringView = () => import('@/features/front-office/views/CashieringView.vue')
const ReportsView = () => import('@/features/front-office/views/ReportsView.vue')
const NightAuditView = () => import('@/features/front-office/views/NightAuditView.vue')
const ClientsView = () => import('@/features/front-office/views/ClientsView.vue')
const ServiceChargesView = () => import('@/features/front-office/views/ServiceChargesView.vue')
const BellTasksView = () => import('@/features/front-office/views/BellTasksView.vue')
const BellArrivalsView = () => import('@/features/front-office/views/BellArrivalsView.vue')
const BellLuggageView = () => import('@/features/front-office/views/BellLuggageView.vue')
const RestaurantPosView = () => import('@/features/restaurant/views/RestaurantPosView.vue')
const RestaurantKitchenView = () => import('@/features/restaurant/views/RestaurantKitchenView.vue')
const RestaurantTransactionsView = () => import('@/features/restaurant/views/RestaurantTransactionsView.vue')
const RestaurantSuppliesView = () => import('@/features/restaurant/views/RestaurantSuppliesView.vue')
const RestaurantMenuView = () => import('@/features/restaurant/views/RestaurantMenuView.vue')
const RestaurantReportsView = () => import('@/features/restaurant/views/RestaurantReportsView.vue')
const RestaurantMealPlanView = () => import('@/features/restaurant/views/RestaurantMealPlanView.vue')
const HousekeepingFloorView = () => import('@/features/housekeeping/views/HousekeepingFloorView.vue')
const EventManagementView = () => import('@/features/events/views/EventManagementView.vue')
const EventGuestRatesView = () => import('@/features/events/views/EventGuestRatesView.vue')
const EventReportsView = () => import('@/features/events/views/EventReportsView.vue')
const HousekeepingWorkView = () => import('@/features/housekeeping/views/HousekeepingWorkView.vue')
const MessagesView = () => import('@/features/messages/views/MessagesView.vue')
const HousekeepingSuppliesView = () => import('@/features/housekeeping/views/HousekeepingSuppliesView.vue')
const HousekeepingStaffView = () => import('@/features/housekeeping/views/HousekeepingStaffView.vue')
const HousekeepingReportsView = () => import('@/features/housekeeping/views/HousekeepingReportsView.vue')
const ModulePlaceholder = () => import('@/features/shared/views/ModulePlaceholder.vue')
const PublicBookingView = () => import('@/features/public-booking/views/PublicBookingView.vue')
const AdminPortalLayout = () => import('@/features/admin/views/AdminPortalLayout.vue')
const AdminOverviewView = () => import('@/features/admin/views/AdminOverviewView.vue')
const AdminRecordsView = () => import('@/features/admin/views/AdminRecordsView.vue')
const AdminReservationsView = () => import('@/features/admin/views/AdminReservationsView.vue')
const AdminPropertyView = () => import('@/features/admin/views/AdminPropertyView.vue')
const LoginView = () => import('@/features/auth/views/LoginView.vue')
const NoAccessView = () => import('@/features/auth/views/NoAccessView.vue')

declare module 'vue-router' {
  interface RouteMeta {
    /** Permission(s) a staff member needs to open the screen (see features/auth/access.ts). */
    permission?: RoutePermission
  }
}

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes: [
    { path: '/login', name: 'login', component: LoginView, meta: { public: true, title: 'Staff sign-in' } },
    { path: '/book', name: 'public-booking', component: PublicBookingView, meta: { public: true, title: 'Book a stay' } },
    { path: '/book/rooms', name: 'public-booking-rooms', component: PublicBookingView, meta: { public: true, title: 'Available rooms' } },
    { path: '/book/guest', name: 'public-booking-guest', component: PublicBookingView, meta: { public: true, title: 'Guest details' } },
    { path: '/book/success', name: 'public-booking-success', component: PublicBookingView, meta: { public: true, title: 'Reservation confirmed' } },
    // Home sends each user to the first screen their role can use.
    { path: '/', name: 'home', component: NoAccessView },
    { path: '/no-access', name: 'no-access', component: NoAccessView, meta: { title: 'No access' } },
    {
      path: '/admin',
      component: AdminPortalLayout,
      meta: { adminPortal: true, permission: 'manage-settings' },
      children: [
        { path: '', redirect: '/admin/overview' },
        { path: 'overview', name: 'admin-overview', component: AdminOverviewView, meta: { title: 'Overview' } },
        { path: 'rooms', name: 'admin-rooms', component: AdminRecordsView, meta: { title: 'Rooms', recordKey: 'rooms' } },
        { path: 'room-types', name: 'admin-room-types', component: AdminRecordsView, meta: { title: 'Room types', recordKey: 'roomTypes' } },
        { path: 'amenities', name: 'admin-amenities', component: AdminRecordsView, meta: { title: 'Amenities', recordKey: 'amenities' } },
        { path: 'rate-types', name: 'admin-rate-types', component: AdminRecordsView, meta: { title: 'Rate types', recordKey: 'rateTypes' } },
        { path: 'room-rates', name: 'admin-room-rates', component: AdminRecordsView, meta: { title: 'Room rates', recordKey: 'roomRates' } },
        { path: 'rate-inclusions', name: 'admin-rate-inclusions', component: AdminRecordsView, meta: { title: 'Rate inclusions', recordKey: 'rateInclusions' } },
        { path: 'reservations', name: 'admin-reservations', component: AdminReservationsView, meta: { title: 'Reservations' } },
        { path: 'user-roles', name: 'admin-user-roles', component: AdminRecordsView, meta: { title: 'User roles', recordKey: 'userRoles' } },
        { path: 'staff-accounts', name: 'admin-staff-accounts', component: AdminRecordsView, meta: { title: 'Staff accounts', recordKey: 'staffAccounts' } },
        { path: 'preferences', name: 'admin-preferences', component: AdminRecordsView, meta: { title: 'Guest preferences', recordKey: 'preferences' } },
        { path: 'service-charges', name: 'admin-service-charges', component: AdminRecordsView, meta: { title: 'Service charges', recordKey: 'serviceCharges' } },
        { path: 'property', name: 'admin-property', component: AdminPropertyView, meta: { title: 'Property' } },
        { path: 'policies', name: 'admin-policies', component: AdminRecordsView, meta: { title: 'Policies', recordKey: 'policies' } },
      ],
    },
    { path: '/rooms', name: 'rooms', component: RoomsView, meta: { permission: ['view-rooms', 'view-guests'] } },
    { path: '/housekeeping', name: 'housekeeping', component: FrontOfficeHousekeepingView, meta: { permission: ['view-rooms', 'view-guests'], title: 'Housekeeping' } },
    { path: '/front-desk', name: 'front-desk', component: FrontDeskView, meta: { permission: { anyOf: ['operate-front-desk', 'view-reservations', 'view-guests'] } } },
    { path: '/reservations', redirect: { path: '/front-desk', query: { tab: 'reservations' } } },
    { path: '/calendar', name: 'calendar', component: FrontOfficeCalendarView, meta: { permission: ['view-reservations', 'view-guests'] } },
    // Reservations still to arrive (pending, waitlisted, confirmed), where the desk can cancel a booking.
    { path: '/bookings', name: 'bookings', component: AdminReservationsView, props: { title: 'Bookings', reservationsOnly: true }, meta: { permission: 'view-reservations', title: 'Bookings' } },
    { path: '/desk', redirect: { path: '/front-desk', query: { tab: 'desk' } } },
    { path: '/room-transfers', name: 'room-transfers', component: RoomTransferView, meta: { permission: 'operate-front-desk' } },
    // Bell desk: front office uniformed services (bellhops). Its tasks and luggage log live in the app only.
    { path: '/bell-desk', name: 'bell-desk', component: BellTasksView, meta: { permission: 'operate-front-desk', title: 'Bell desk' } },
    { path: '/bell-desk/arrivals', name: 'bell-desk-arrivals', component: BellArrivalsView, meta: { permission: 'operate-front-desk', title: 'Arrivals & departures' } },
    { path: '/luggage', name: 'luggage', component: BellLuggageView, meta: { permission: 'operate-front-desk', title: 'Luggage storage' } },
    { path: '/invoices', name: 'invoices', component: InvoicesView, meta: { permission: 'view-folios' } },
    { path: '/cashiering', name: 'cashiering', component: CashieringView, meta: { permission: 'take-payments' } },
    { path: '/reports', name: 'reports', component: ReportsView, meta: { permission: 'view-reports' } },
    { path: '/night-audit', name: 'night-audit', component: NightAuditView, meta: { permission: 'run-night-audit' } },
    { path: '/clients', name: 'clients', component: ClientsView, meta: { permission: 'view-guests' } },
    { path: '/charges', name: 'charges', component: ServiceChargesView, meta: { permission: ['post-charges', 'view-folios'] } },
    { path: '/restaurant/pos', name: 'restaurant-pos', component: RestaurantPosView, meta: { permission: 'use-restaurant' } },
    { path: '/restaurant/kitchen', name: 'restaurant-kitchen', component: RestaurantKitchenView, meta: { permission: 'use-restaurant' } },
    { path: '/restaurant/transactions', name: 'restaurant-transactions', component: RestaurantTransactionsView, meta: { permission: 'use-restaurant' } },
    { path: '/restaurant/supplies', name: 'restaurant-supplies', component: RestaurantSuppliesView, meta: { permission: 'use-restaurant' } },
    { path: '/restaurant/menu', name: 'restaurant-menu', component: RestaurantMenuView, meta: { permission: 'use-restaurant' } },
    { path: '/restaurant/reports', name: 'restaurant-reports', component: RestaurantReportsView, meta: { permission: 'use-restaurant' } },
    { path: '/restaurant/meal-plans', name: 'restaurant-meal-plans', component: RestaurantMealPlanView, meta: { permission: 'use-restaurant', title: 'Meal plan guests' } },
    { path: '/housekeeping/floor', name: 'housekeeping-floor', component: HousekeepingFloorView, meta: { permission: 'use-housekeeping' } },
    { path: '/housekeeping/work', name: 'housekeeping-work', component: HousekeepingWorkView, meta: { permission: 'use-housekeeping' } },
    { path: '/housekeeping/supplies', name: 'housekeeping-supplies', component: HousekeepingSuppliesView, meta: { permission: 'use-housekeeping' } },
    { path: '/housekeeping/staff', name: 'housekeeping-staff', component: HousekeepingStaffView, meta: { permission: 'use-housekeeping' } },
    { path: '/housekeeping/reports', name: 'housekeeping-reports', component: HousekeepingReportsView, meta: { permission: 'use-housekeeping' } },
    { path: '/events/management', name: 'events-management', component: EventManagementView, meta: { permission: 'use-events' } },
    { path: '/events/guest-rates', name: 'events-guest-rates', component: EventGuestRatesView, meta: { permission: 'use-events' } },
    { path: '/events/reports', name: 'events-reports', component: EventReportsView, meta: { permission: 'use-events' } },
    // One messages screen, listed in each department's menu so the right menu stays open.
    { path: '/messages', name: 'messages', component: MessagesView, meta: { permission: ['use-traces', 'view-guests'] } },
    { path: '/housekeeping/messages', name: 'housekeeping-messages', component: MessagesView, meta: { permission: ['use-traces', 'use-housekeeping'] } },
    { path: '/restaurant/messages', name: 'restaurant-messages', component: MessagesView, meta: { permission: ['use-traces', 'use-restaurant'] } },
    { path: '/:pathMatch(.*)*', component: ModulePlaceholder },
  ],
})

// Screens in the order a user lands on them after signing in: the first one their role allows.
const HOME_CANDIDATES = ['/front-desk', '/cashiering', '/night-audit', '/housekeeping/floor', '/restaurant/pos', '/rooms', '/events/management', '/admin/overview']

export function firstAllowedPath() {
  if (isAdmin.value) return ADMIN_HOME
  return HOME_CANDIDATES.find((path) => routeAllowed(router.resolve(path))) ?? null
}

// Staff screens need a signed-in user whose role allows the screen. The booking website and the sign-in page are public.
router.beforeEach(async (to) => {
  if (to.meta.public === true) return true
  if (!(await restoreSession())) return { name: 'login', query: { redirect: to.fullPath } }
  // Admins only use the admin portal. Front Office, Restaurant and Bar, Events and Housekeeping send them back to it.
  const adminRedirect = adminPortalRedirect(to.path, isAdmin.value)
  if (adminRedirect) return adminRedirect
  if (to.name === 'home') return firstAllowedPath() ?? true
  if (to.name === 'no-access' || routeAllowed(to)) return true
  return { name: 'no-access', query: { from: to.fullPath } }
})

// When the API rejects the token (expired or signed out elsewhere), go back to sign-in.
setUnauthorizedHandler(() => {
  const current = router.currentRoute.value
  if (current.meta.public !== true) router.replace({ name: 'login', query: { redirect: current.fullPath } })
})

export default router
