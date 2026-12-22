<script setup>
// Dòng 448: module Báo cáo quản lý có đủ các màn hình trên thanh menu như hệ thống cũ.
// Tổng quan / Báo cáo: ReportsPage. Tạo đăng ký: màn của sơ đồ phòng (nghiệp vụ Lễ tân, lưu module MANAGE).
// Quản lý phòng: chưa đụng tới (đang có người khác xử lý), giữ như trước.
// Trả phòng: màn Hóa đơn của Lễ tân. Lịch sử thao tác: dùng chung.
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import ReportsPage from './ReportsPage.vue'
import CheckoutPage from '@/pages/frontdesk/CheckoutPage.vue'
import RoomMapPage from '@/pages/reservation/RoomMapPage.vue'
import ActivityLogTab from '@/pages/system/components/ActivityLogTab.vue'

const route = useRoute()
const currentTab = computed(() => route.query.tab || 'overview')

const activeContentComponent = computed(() => {
  if (currentTab.value === 'checkout') return CheckoutPage
  if (currentTab.value === 'history') return ActivityLogTab
  if (currentTab.value === 'create-res') return RoomMapPage
  return ReportsPage
})

const activeContentKey = computed(() => {
  if (activeContentComponent.value === RoomMapPage) return 'room-map'
  if (activeContentComponent.value === ReportsPage) return 'reports'
  return currentTab.value
})

const activeContentProps = computed(() => (
  activeContentComponent.value === RoomMapPage ? { modulePath: '/reports' } : {}
))
</script>

<template>
  <KeepAlive :include="['RoomMapPage', 'ActivityLogTab', 'ReportsPage']" :max="4">
    <component :is="activeContentComponent" :key="activeContentKey" v-bind="activeContentProps" />
  </KeepAlive>
</template>
