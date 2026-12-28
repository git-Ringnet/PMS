<script setup>
import { useRoute } from 'vue-router'
import MainLayout from '@/layouts/MainLayout.vue'
import ToastContainer from '@/components/ToastContainer.vue'
import ConfirmModal from '@/components/ConfirmModal.vue'
import AlertModal from '@/components/AlertModal.vue'
import NightAuditProgressModal from '@/components/NightAuditProgressModal.vue'
import AuthPasswordModal from '@/components/AuthPasswordModal.vue'
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import echo from '@/services/echo'
import { useNightAuditStore } from '@/stores/night-audit-store'
import { SYSTEM_DATE_CHECK_MS } from '@/stores/night-audit-session'

const route = useRoute()
const nightAuditStore = useNightAuditStore()

// Trang không dùng layout (như Home, Login). Nếu route chưa load xong (!route.name), mặc định không render layout để tránh gọi API thừa.
const noLayout = computed(() => !route.name || !!route.meta.noLayout)

// Dòng 404: sau khi đã vào layout, giữ MainLayout (và KeepAlive bên trong) sống khi ghé Trang chủ (/) hoặc /system,
// chỉ ẩn đi để quay lại module vẫn còn nguyên bộ lọc/tick/dữ liệu. Về trang đăng nhập (đổi tài khoản) thì hủy hẳn.
const layoutKept = ref(false)
watch(() => [route.name, route.meta.noLayout, route.meta.guest], () => {
  if (!noLayout.value) layoutKept.value = true
  else if (route.meta.guest) layoutKept.value = false
}, { immediate: true })

let systemDateTimer = null
const checkSystemDate = () => nightAuditStore.checkSystemDate()
const checkSystemDateWhenVisible = () => {
  if (document.visibilityState === 'visible') checkSystemDate()
}

onMounted(async () => {
  // Lắng nghe qua Echo cho tất cả các tài khoản đang đăng nhập
  if (echo) {
    echo.channel('pms-channel')
      .listen('.night.audit.updated', nightAuditStore.handleRealtimeEvent)
  }

  // Máy lỡ tín hiệu realtime (sleep, rớt mạng) tự phát hiện đã sang ngày
  systemDateTimer = setInterval(checkSystemDate, SYSTEM_DATE_CHECK_MS)
  document.addEventListener('visibilitychange', checkSystemDateWhenVisible)
  window.addEventListener('online', checkSystemDate)

  // Khởi tạo kiểm tra trạng thái từ backend (qua endpoint public)
  await nightAuditStore.checkCurrentStatus()
  await checkSystemDate()
})

// Khi chuyển trang (route change), kiểm tra lại nếu đang trong phiên sang ngày
watch(() => route.path, async () => {
  if (nightAuditStore.isRunning) {
    await nightAuditStore.checkCurrentStatus()
  }
})

onUnmounted(() => {
  if (echo) {
    echo.channel('pms-channel').stopListening('.night.audit.updated', nightAuditStore.handleRealtimeEvent)
  }
  clearInterval(systemDateTimer)
  document.removeEventListener('visibilitychange', checkSystemDateWhenVisible)
  window.removeEventListener('online', checkSystemDate)
  nightAuditStore.stopPolling()
})
</script>

<template>
  <div v-if="noLayout">
    <router-view />
  </div>
  <div v-if="layoutKept" v-show="!noLayout">
    <MainLayout>
      <router-view v-slot="{ Component, route: activeRoute }">
        <KeepAlive :max="5">
          <component
            :is="Component"
            v-if="!noLayout && activeRoute.meta.keepAlive"
            :key="activeRoute.name"
          />
        </KeepAlive>
        <component
          v-if="!noLayout && !activeRoute.meta.keepAlive"
          :is="Component"
          :key="activeRoute.fullPath"
        />
      </router-view>
    </MainLayout>
  </div>

  <!-- Global UI Elements -->
  <ToastContainer />
  <ConfirmModal />
  <AlertModal />

  <!-- Global Night Audit 18-Step Progress Modal (Hiển thị đồng bộ cho tất cả tài khoản) -->
  <NightAuditProgressModal />

  <!-- Global Authorization Password Modal (CheckAuthorization) -->
  <AuthPasswordModal />
</template>
