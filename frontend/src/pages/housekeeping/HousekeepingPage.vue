<script setup>
import { ref, computed, onMounted, onUnmounted, onActivated, onDeactivated, shallowRef, watch, nextTick, defineAsyncComponent } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import {
  LayoutGrid, Printer, Receipt, FileSearch, Warehouse,
  UtensilsCrossed, PackageSearch, History, ChevronLeft,
  ChevronRight, Plus, X, ClipboardList, AlertTriangle,
  FileText, BedDouble, CalendarRange, Lock, BarChart3
} from '@lucide/vue'

// Tab components (lazy loaded via shallowRef for performance)
import PrintTasksTab from './components/PrintTasksTab.vue'
import PostBillHousekeepingTab from './components/PostBillHousekeepingTab.vue'
import SearchInvoiceTab from './components/SearchInvoiceTab.vue'
import InventoryTab from './components/InventoryTab.vue'
import CreateMenuTab from './components/CreateMenuTab.vue'
import LostAndFound from './components/LostAndFound.vue'
import ActivityLogTab from '@/pages/system/components/ActivityLogTab.vue'

// Cross-module pages (reused via defineAsyncComponent to avoid circular import loops)
const RoomMapPage = defineAsyncComponent(() => import('@/pages/reservation/RoomMapPage.vue'))
const RoomPlanPage = defineAsyncComponent(() => import('@/pages/reservation/RoomPlanPage.vue'))
const LockRoomPage = defineAsyncComponent(() => import('@/pages/reservation/LockRoomPage.vue'))
const AvailableRoomsPage = defineAsyncComponent(() => import('@/pages/reservation/AvailableRoomsPage.vue'))
const GeneralSearchPage = defineAsyncComponent(() => import('@/pages/frontdesk/GeneralSearchPage.vue'))
const ReportsPage = defineAsyncComponent(() => import('@/pages/reports/ReportsPage.vue'))
import LoadingOverlay from '@/components/LoadingOverlay.vue'
import { t } from '@/utils/i18n'
import { useAuthStore } from '@/stores/auth-store'
import { canOpenScreen } from '@/utils/screen-permissions'
import { MODULE_MENU_SCREENS } from '@/utils/module-menu'

const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()

const isTabLoading = ref(false)

function switchTab(key, queryParams = {}) {
  isTabLoading.value = true
  router.push({ path: '/housekeeping', query: { tab: key, ...queryParams } })
  setTimeout(() => {
    isTabLoading.value = false
  }, 300)
}
const sidebarCollapsed = ref(false)
const showDashboard = ref(true)

const allTabs = computed(() => [
  { key: 'room-map', label: t('submenu.roomMap'), icon: LayoutGrid, component: RoomMapPage, group: 'phong' },
  { key: 'room-plan', label: t('submenu.roomPlan'), icon: CalendarRange, component: RoomPlanPage, group: 'phong' },
  { key: 'lock-room', label: t('submenu.lockRoom'), icon: Lock, component: LockRoomPage, group: 'phong' },
  { key: 'print-tasks', label: t('submenu.printRoomAssign'), icon: Printer, component: PrintTasksTab, group: 'service' },
  { key: 'add-service', label: t('submenu.addService'), icon: Receipt, component: PostBillHousekeepingTab, group: 'service' },
  { key: 'minibar', label: t('menu.minibar'), icon: Receipt, component: PostBillHousekeepingTab, group: 'service' },
  { key: 'laundry', label: t('menu.laundry'), icon: Receipt, component: PostBillHousekeepingTab, group: 'service' },
  { key: 'compensation', label: t('menu.compensation'), icon: Receipt, component: PostBillHousekeepingTab, group: 'service' },
  { key: 'invoice-search', label: t('submenu.invoiceSearch'), icon: FileSearch, component: SearchInvoiceTab, group: 'service' },
  { key: 'inventory', label: t('submenu.inventory'), icon: Warehouse, component: InventoryTab, group: 'kho' },
  { key: 'create-menu', label: t('submenu.createMenu'), icon: UtensilsCrossed, component: CreateMenuTab, group: 'kho' },
  { key: 'lost-found', label: t('submenu.lostFound'), icon: PackageSearch, component: LostAndFound, group: 'other' },
  { key: 'history', label: t('submenu.actionHistory'), icon: History, component: ActivityLogTab, group: 'other' },
  { key: 'reports', label: t('submenu.reports'), icon: BarChart3, component: ReportsPage, group: 'report' },
  // Task 575: màn hình mượn từ module khác, chỉ có khi được cấu hình trong Cấu hình menu
  { key: 'available', label: MODULE_MENU_SCREENS.available.label, icon: LayoutGrid, component: AvailableRoomsPage, group: 'phong', moduleMenuItems: true },
  { key: 'search', label: MODULE_MENU_SCREENS.search.label, icon: FileSearch, component: GeneralSearchPage, group: 'other', moduleMenuItems: true },
])

// Dòng 406: chỉ hiện tab buồng phòng user có quyền xem
const tabs = computed(() => allTabs.value.filter(tab => canOpenScreen(authStore, '/housekeeping', { tab: tab.key })))

const requestedTabKey = computed(() => route.query.tab || 'room-map')

const activeTab = computed(() => tabs.value.find(t => t.key === requestedTabKey.value) || tabs.value[0])

const activeTabKey = computed(() => activeTab.value?.key || 'room-map')

const activeComponent = computed(() => activeTab.value.component)



function toggleSidebar() {
  sidebarCollapsed.value = !sidebarCollapsed.value
}

// --- Dashboard Mock Data ---
const dashboardStats = ref([
  { key: 'rooms', label: 'Phòng cần dọn', value: 12, icon: BedDouble, color: '#97D5FF', tab: 'print-tasks', query: { quickFilter: 'need_clean' } },
  { key: 'lost', label: 'Đồ thất lạc', value: 3, icon: PackageSearch, color: '#FBB040', tab: 'lost-found', query: { selectedMethod: 'Chưa xử lý' } },
  { key: 'stock', label: 'Tồn kho cảnh báo', value: 5, icon: AlertTriangle, color: '#F87171', tab: 'inventory', query: { warningOnly: 'true' } },
  { key: 'invoices', label: 'Hóa đơn hôm nay', value: 8, icon: FileText, color: '#34D399', tab: 'invoice-search', query: { triggerSearch: 'true' } },
])

// Animated count-up
const displayValues = ref({})
function animateCountUp(key, target) {
  let current = 0
  const step = Math.max(1, Math.ceil(target / 20))
  const interval = setInterval(() => {
    current += step
    if (current >= target) {
      current = target
      clearInterval(interval)
    }
    displayValues.value[key] = current
  }, 40)
}

// --- FAB ---
const fabOpen = ref(false)
const fabActions = [
  { label: 'Post bill nhanh', icon: ClipboardList, tab: 'add-service' },
  { label: 'Báo đồ thất lạc', icon: PackageSearch, tab: 'lost-found', query: { openAdd: 'true' } },
  { label: 'In phân công', icon: Printer, tab: 'print-tasks' },
]

function handleFabAction(action) {
  fabOpen.value = false
  switchTab(action.tab, action.query || {})
}

// --- Keyboard Shortcuts ---
function handleKeyDown(e) {
  // Esc closes FAB or modal
  if (e.key === 'Escape') {
    fabOpen.value = false
  }
  // Ctrl+1..0 switch tabs (1-9 + 0 for 10th)
  if (e.ctrlKey && e.key >= '0' && e.key <= '9') {
    e.preventDefault()
    const idx = e.key === '0' ? 9 : parseInt(e.key) - 1
    if (tabs.value[idx]) switchTab(tabs.value[idx].key)
  }
  // Ctrl+F focus search (if exists in active tab)
  if (e.ctrlKey && e.key === 'f') {
    const searchInput = document.querySelector('[data-hk-search]')
    if (searchInput) {
      e.preventDefault()
      searchInput.focus()
    }
  }
}

let housekeepingListenersActive = false

function startHousekeepingListeners() {
  if (housekeepingListenersActive) return
  housekeepingListenersActive = true
  document.addEventListener('keydown', handleKeyDown)
  document.addEventListener('click', closeFab)
}

function stopHousekeepingListeners() {
  if (!housekeepingListenersActive) return
  housekeepingListenersActive = false
  document.removeEventListener('keydown', handleKeyDown)
  document.removeEventListener('click', closeFab)
}

onMounted(() => {
  startHousekeepingListeners()
  // Trigger count-up animations
  dashboardStats.value.forEach(stat => {
    animateCountUp(stat.key, stat.value)
  })
})

onActivated(startHousekeepingListeners)
onDeactivated(stopHousekeepingListeners)
onUnmounted(stopHousekeepingListeners)

// Close FAB on click outside
function closeFab(e) {
  if (fabOpen.value && !e.target.closest('.hk-fab-wrapper')) {
    fabOpen.value = false
  }
}
</script>

<template>
  <div class="hk-root flex h-full overflow-hidden bg-white">

    <!-- ===== MAIN CONTENT ===== -->
    <div class="flex-1 flex flex-col overflow-hidden">
      <!-- Tab Content -->
      <div class="flex-1 overflow-hidden relative">
        <LoadingOverlay :show="isTabLoading" />
        <Transition name="hk-tab" mode="out-in">
          <KeepAlive :include="['PrintTasksTab', 'ActivityLogTab', 'RoomMapPage', 'LockRoomPage', 'ReportsPage', 'GeneralSearchPage']" :max="6">
            <component
              :is="activeComponent"
              :key="activeTabKey"
              v-bind="activeTabKey === 'add-service' ? { initialRoomId: route.query.bookingRoomId || '' } : {}"
            />
          </KeepAlive>
        </Transition>
      </div>
    </div>

  </div>
</template>

<style>
/* ===== HK CSS Variables ===== */
:root {
  --hk-primary: #97D5FF;
  --hk-primary-dark: #4AABE8;
  --hk-primary-light: #D0ECFF;
  --hk-primary-bg: #F0F8FF;
  --hk-gradient: linear-gradient(135deg, #97D5FF, #6BC1F5);
}

/* ===== Sidebar transition ===== */
.hk-sidebar {
  transition: width 0.3s cubic-bezier(0.4, 0, 0.2, 1);
}

/* ===== Modal transitions ===== */
.hk-modal-enter-active {
  animation: hkModalIn 0.3s cubic-bezier(0.16, 1, 0.3, 1);
}
.hk-modal-leave-active {
  animation: hkModalOut 0.2s ease-in forwards;
}
@keyframes hkModalIn {
  from { opacity: 0; transform: scale(0.95) translateY(10px); }
  to { opacity: 1; transform: scale(1) translateY(0); }
}
@keyframes hkModalOut {
  from { opacity: 1; transform: scale(1) translateY(0); }
  to { opacity: 0; transform: scale(0.95) translateY(10px); }
}

/* ===== Expand/Collapse ===== */
.hk-expand-enter-active,
.hk-expand-leave-active {
  transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
  overflow: hidden;
}
.hk-expand-enter-from,
.hk-expand-leave-to {
  opacity: 0;
  max-height: 0;
  padding-top: 0;
  padding-bottom: 0;
}
.hk-expand-enter-to,
.hk-expand-leave-from {
  max-height: 200px;
}

/* ===== Dropdown ===== */
.hk-dropdown-enter-active {
  animation: hkDropIn 0.2s ease-out;
}
.hk-dropdown-leave-active {
  animation: hkDropIn 0.15s ease-in reverse forwards;
}
@keyframes hkDropIn {
  from { opacity: 0; transform: translateY(-8px); }
  to { opacity: 1; transform: translateY(0); }
}

/* ===== Tab content transition ===== */
.hk-tab-enter-active {
  animation: hkTabIn 0.25s ease-out;
}
.hk-tab-leave-active {
  animation: hkTabOut 0.15s ease-in forwards;
}
@keyframes hkTabIn {
  from { opacity: 0; transform: translateX(12px); }
  to { opacity: 1; transform: translateX(0); }
}
@keyframes hkTabOut {
  from { opacity: 1; transform: translateX(0); }
  to { opacity: 0; transform: translateX(-12px); }
}

/* ===== Card hover lift ===== */
.hk-card-lift {
  transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease;
}
.hk-card-lift:hover {
  transform: translateY(-2px);
  box-shadow: 0 8px 25px -5px rgb(151 213 255 / 0.3);
}

/* ===== Skeleton loading ===== */
.hk-skeleton {
  background: linear-gradient(90deg, #f1f5f9 25%, #e2e8f0 50%, #f1f5f9 75%);
  background-size: 200% 100%;
  animation: hkShimmer 1.5s ease-in-out infinite;
  border-radius: 6px;
}
@keyframes hkShimmer {
  0% { background-position: 200% 0; }
  100% { background-position: -200% 0; }
}

/* ===== Custom scrollbar ===== */
.hk-scroll::-webkit-scrollbar {
  width: 5px;
  height: 5px;
}
.hk-scroll::-webkit-scrollbar-track {
  background: transparent;
}
.hk-scroll::-webkit-scrollbar-thumb {
  background-color: #cbd5e1;
  border-radius: 10px;
}
.hk-scroll::-webkit-scrollbar-thumb:hover {
  background-color: #94a3b8;
}

/* ===== FAB animations ===== */
.hk-fab-menu-enter-active,
.hk-fab-menu-leave-active {
  transition: all 0.2s ease;
}
.hk-fab-menu-enter-from,
.hk-fab-menu-leave-to {
  opacity: 0;
  transform: translateY(10px);
}

.hk-fab-item-enter-active {
  transition: all 0.3s cubic-bezier(0.16, 1, 0.3, 1);
}
.hk-fab-item-leave-active {
  transition: all 0.15s ease-in;
}
.hk-fab-item-enter-from {
  opacity: 0;
  transform: translateX(20px) scale(0.9);
}
.hk-fab-item-leave-to {
  opacity: 0;
  transform: translateX(20px) scale(0.9);
}

/* ===== Pulse animation ===== */
@keyframes hkPulse {
  0%, 100% { opacity: 1; }
  50% { opacity: 0.6; }
}
.hk-pulse {
  animation: hkPulse 2s ease-in-out infinite;
}

/* ===== Ripple effect ===== */
.hk-ripple {
  position: relative;
  overflow: hidden;
}
.hk-ripple::after {
  content: '';
  position: absolute;
  inset: 0;
  background: radial-gradient(circle, var(--hk-primary) 10%, transparent 10.01%);
  transform: scale(10);
  opacity: 0;
  transition: transform 0.5s, opacity 0.5s;
}
.hk-ripple:active::after {
  transform: scale(0);
  opacity: 0.2;
  transition: 0s;
}
</style>
