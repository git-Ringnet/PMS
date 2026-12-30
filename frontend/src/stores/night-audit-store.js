import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import http from '@/services/http'
import { useAuthStore } from './auth-store'
import { useUiStore } from './ui-store'
import router from '@/router'
import { NIGHT_AUDIT_RUN_TIMEOUT_MS, isServerAuditResponse, resolveAuditOutcome } from './night-audit-outcome'
import { hasRolledSinceLogin, isSignalForBranch, isStaleAuditSignal, readSessionDate } from './night-audit-session'

export const defaultAuditSteps = [
  { order: 1, code: 'PRE_CHECK', nameEn: 'Check In/Out Conditions', nameVi: 'Kiểm tra điều kiện phòng đến/đi', status: 'pending' },
  { order: 2, code: 'BACKUP_PRE', nameEn: 'Backup Data', nameVi: 'Khởi tạo sao lưu dữ liệu trước sang ngày', status: 'pending' },
  { order: 3, code: 'LOCK_SYSTEM', nameEn: 'Lock System', nameVi: 'Khóa hệ thống', status: 'pending' },
  { order: 4, code: 'CHECK_DATA', nameEn: 'Checking Data', nameVi: 'Kiểm tra dữ liệu phòng & hóa đơn', status: 'pending' },
  { order: 5, code: 'POST_ROOM_CHARGE', nameEn: 'Post Room Charge', nameVi: 'Tự động post tiền phòng', status: 'pending' },
  { order: 6, code: 'POST_OUTLET_BILL', nameEn: 'Post Check Out Bill OutLet', nameVi: 'Post hóa đơn outlet dịch vụ', status: 'pending' },
  { order: 7, code: 'UPDATE_SYSTEM_DATE', nameEn: 'Update System Date', nameVi: 'Cập nhật ngày hệ thống', status: 'pending' },
  { order: 8, code: 'WRITE_EOD_LOG', nameEn: 'Write End Of Day Log', nameVi: 'Ghi nhật ký đóng ngày', status: 'pending' },
  { order: 9, code: 'UPDATE_ROOM_STATUS', nameEn: 'Update Room Status', nameVi: 'Cập nhật trạng thái buồng phòng', status: 'pending' },
  { order: 10, code: 'PROCESS_FOLIO_CHARGES', nameEn: 'Process Folio Charges', nameVi: 'Đối chiếu phí dịch vụ', status: 'pending' },
  { order: 11, code: 'SPLIT_BILL', nameEn: 'Split Bill', nameVi: 'Tự động tách hóa đơn và cân đối', status: 'pending' },
  { order: 12, code: 'PROCESS_PENDING_OUTLET', nameEn: 'Process Pending Outlets', nameVi: 'Cập nhật bill outlet tồn đọng', status: 'pending' },
  { order: 13, code: 'UPDATE_CHECKOUT_BILL', nameEn: 'Update Check Out Bill', nameVi: 'Cập nhật trạng thái bill trả phòng', status: 'pending' },
  { order: 14, code: 'UNLOCK_SYSTEM', nameEn: 'UnLock System', nameVi: 'Mở khóa hệ thống', status: 'pending' },
  { order: 15, code: 'BACKUP_POST', nameEn: 'Back Up Data After Night Audit', nameVi: 'Lưu trữ các bản snapshot sao lưu (SP7000-SP7005)', status: 'pending' },
  { order: 16, code: 'VERIFY_INTEGRITY', nameEn: 'Verify Backup Integrity', nameVi: 'Kiểm tra tính toàn vẹn bản ghi snapshot', status: 'pending' },
  { order: 17, code: 'SYNC_ALLOTMENT', nameEn: 'Sync AV Allotment To Channel Manager', nameVi: 'Đồng bộ phòng trống lên Channel Manager', status: 'pending' },
  { order: 18, code: 'FINALIZE', nameEn: 'Finish End Day', nameVi: 'Hoàn tất đóng ngày & Giải phóng phiên', status: 'pending' },
]

export const useNightAuditStore = defineStore('nightAudit', () => {
  const authStore = useAuthStore()
  const uiStore = useUiStore()

  // State
  const showModal = ref(false)
  const isRunning = ref(false)
  const isInitiator = ref(false) // true nếu tab hiện tại là người bấm Sang ngày
  const auditRunStatus = ref('idle') // 'idle' | 'running' | 'succeeded' | 'failed'
  const currentStepIndex = ref(0)
  const progressPercent = ref(0)
  const executorUsername = ref('')
  // Giờ hoàn tất thật do server trả về (máy biết muộn không hiện giờ của chính nó)
  const finishedAt = ref(null)
  const auditRunError = ref('')
  const auditErrorDetails = ref(null)
  // Chỉ true khi server thật sự báo lỗi và đã rollback (không phải timeout phía trình duyệt)
  const rollbackDone = ref(false)
  // Mất kết nối khi đang chạy: đang hỏi lại server kết quả thật
  const isVerifyingResult = ref(false)
  const autoCloseCountdown = ref(10)
  const toggleShowDetails = ref(false)
  const auditSteps = ref(JSON.parse(JSON.stringify(defaultAuditSteps)))

  let autoCloseTimer = null
  let redirectTimer = null
  let pollTimer = null
  let verifyTimer = null
  let isCheckingDate = false

  const currentBranchCode = () => localStorage.getItem('selected_branch_code') || authStore.activeBranch?.code || ''
  const isStaleSignal = (payload) => isStaleAuditSignal(payload, readSessionDate(localStorage, currentBranchCode()))

  // BroadcastChannel API: Đồng bộ tức thì 0ms giữa các tabs trong cùng trình duyệt
  const bc = (typeof window !== 'undefined' && 'BroadcastChannel' in window)
    ? new BroadcastChannel('pms_night_audit_channel')
    : null

  if (bc) {
    bc.onmessage = (event) => {
      const data = event.data || {}
      if (isStaleSignal(data.payload)) return
      if (data.type === 'progress') {
        if (!isInitiator.value) {
          handleProgressUpdate(data.payload, false)
        }
      } else if (data.type === 'completed') {
        if (!isInitiator.value) {
          handleCompleted(data.payload, false)
        }
      } else if (data.type === 'failed') {
        if (!isInitiator.value) {
          handleFailed(data.payload, false)
        }
      }
    }
  }

  // Computed
  const currentRunningStepText = computed(() => {
    const s = defaultAuditSteps[currentStepIndex.value] || defaultAuditSteps[0]
    return `Step ${s.order}: ${s.nameEn}`
  })

  const currentFailedStepText = computed(() => {
    const s = defaultAuditSteps[currentStepIndex.value] || defaultAuditSteps[0]
    return `Step ${s.order}: ${s.nameEn} (Thất bại)`
  })

  const finishStepText = computed(() => {
    const now = finishedAt.value ? new Date(finishedAt.value) : new Date()
    const d = String(now.getDate()).padStart(2, '0')
    const m = String(now.getMonth() + 1).padStart(2, '0')
    const y = now.getFullYear()
    const h = String(now.getHours()).padStart(2, '0')
    const min = String(now.getMinutes()).padStart(2, '0')
    const user = executorUsername.value || authStore.user?.username || authStore.user?.name || 'system'
    return `Step 18: Finish End Day At ${d}-${m}-${y} ${h}:${min}. User Login: ${user}`
  })

  function clearAllTimers() {
    if (autoCloseTimer) {
      clearInterval(autoCloseTimer)
      autoCloseTimer = null
    }
    if (redirectTimer) {
      clearTimeout(redirectTimer)
      redirectTimer = null
    }
    stopPolling()
    if (verifyTimer) {
      clearTimeout(verifyTimer)
      verifyTimer = null
    }
    isVerifyingResult.value = false
  }

  function startAutoCloseCountdown() {
    clearAllTimers()
    autoCloseCountdown.value = 10
    autoCloseTimer = setInterval(() => {
      autoCloseCountdown.value--
      if (autoCloseCountdown.value <= 0) {
        closeModal()
      }
    }, 1000)
  }

  function closeModal() {
    clearAllTimers()
    showModal.value = false
    isRunning.value = false
    isInitiator.value = false
    auditRunStatus.value = 'idle'
    auditRunError.value = ''
    auditErrorDetails.value = null
    rollbackDone.value = false
    autoCloseCountdown.value = 10
    toggleShowDetails.value = false
    currentStepIndex.value = 0
    progressPercent.value = 0
    auditSteps.value = JSON.parse(JSON.stringify(defaultAuditSteps))
  }

  async function completeAndLogout() {
    clearAllTimers()
    redirectTimer = setTimeout(async () => {
      try {
        await authStore.logout()
      } catch (e) {
        console.error('Logout error:', e)
      }
      uiStore.showToast('Sang ngày thành công! Vui lòng đăng nhập lại.', 'success')
      router.push('/login')
      // Trả store về ban đầu để lần đăng nhập sau trên cùng tab vẫn nhận tín hiệu và tự kiểm tra ngày
      closeModal()
    }, 3000)
  }

  /**
   * Cập nhật từng bước chạy từ Backend (Server-driven realtime progress)
   */
  function handleProgressUpdate(payload = {}, broadcastToTabs = true) {
    if (autoCloseTimer) {
      clearInterval(autoCloseTimer)
      autoCloseTimer = null
    }
    showModal.value = true
    isRunning.value = true
    auditRunStatus.value = 'running'
    auditRunError.value = ''
    auditErrorDetails.value = null

    if (payload?.username) {
      executorUsername.value = payload.username
    }

    const order = Number(payload?.step_order) || 1
    const idx = Math.max(0, Math.min(17, order - 1))
    currentStepIndex.value = idx

    if (payload?.percent !== undefined) {
      progressPercent.value = Number(payload.percent)
    } else {
      progressPercent.value = Math.max(5, Math.min(99, Math.round((order / 18) * 100)))
    }

    // Cập nhật trạng thái từng dòng bảng 18 bước
    auditSteps.value.forEach((s, i) => {
      if (i < idx) {
        s.status = 'succeeded'
      } else if (i === idx) {
        s.status = 'running'
      } else {
        s.status = 'pending'
      }
    })

    if (broadcastToTabs && bc) {
      try {
        bc.postMessage({ type: 'progress', payload })
      } catch (_) {}
    }
  }

  /**
   * Nhận sự kiện hoàn tất Sang ngày từ Backend
   */
  async function handleCompleted(payload = {}, broadcastToTabs = true) {
    clearAllTimers()
    showModal.value = true
    isRunning.value = false
    auditRunStatus.value = 'succeeded'
    currentStepIndex.value = 17
    progressPercent.value = 100
    finishedAt.value = payload?.finished_at || null

    if (payload?.username) {
      executorUsername.value = payload.username
    }

    auditSteps.value.forEach(s => {
      s.status = 'succeeded'
    })

    if (broadcastToTabs && bc) {
      try {
        bc.postMessage({ type: 'completed', payload })
      } catch (_) {}
    }

    if (typeof window !== 'undefined' && typeof window.dispatchEvent === 'function') {
      try {
        window.dispatchEvent(new CustomEvent('pms:night-audit-completed', { detail: payload }))
      } catch (_) {}
    }

    uiStore.showToast('Đã chuyển sang ngày tiếp theo thành công!', 'success')
    await completeAndLogout()
  }

  /**
   * Nhận sự kiện thất bại từ Backend
   */
  function handleFailed(errOrPayload = {}, broadcastToTabs = true) {
    clearAllTimers()
    showModal.value = true
    isRunning.value = false
    auditRunStatus.value = 'failed'

    let errMsg = 'Có lỗi xảy ra khi chuyển ngày.'
    let failedStep = null
    let errorDetails = null
    let rolledBack = false

    if (errOrPayload?.response?.data) {
      const errData = errOrPayload.response.data
      errMsg = errData.message || errMsg
      failedStep = errData.failed_step
      errorDetails = errData.error_details
      rolledBack = errData.rollback_done === true
    } else {
      errMsg = errOrPayload?.error_message || errOrPayload?.message || errMsg
      failedStep = errOrPayload?.failed_step
      errorDetails = errOrPayload?.error_details
      rolledBack = errOrPayload?.rollback_done === true
    }

    auditRunError.value = errMsg
    rollbackDone.value = rolledBack
    auditErrorDetails.value = errorDetails

    if (failedStep) {
      const stepIdx = defaultAuditSteps.findIndex(s => s.code === failedStep)
      if (stepIdx !== -1) {
        currentStepIndex.value = stepIdx
        progressPercent.value = Math.max(10, Math.round(((stepIdx + 1) / 18) * 100))
      }
      const tableStepIdx = auditSteps.value.findIndex(s => s.code === failedStep)
      if (tableStepIdx !== -1) {
        auditSteps.value[tableStepIdx].status = 'failed'
        auditSteps.value[tableStepIdx].error = errMsg
      }
    }

    if (broadcastToTabs && bc) {
      try {
        bc.postMessage({
          type: 'failed',
          payload: {
            error_message: errMsg,
            failed_step: failedStep,
            error_details: errorDetails,
            rollback_done: rolledBack
          }
        })
      } catch (_) {}
    }

    uiStore.showToast(errMsg, 'error')
    startAutoCloseCountdown()
  }

  /**
   * Cơ chế Polling kiểm tra trạng thái
   */
  function startPolling() {
    if (pollTimer) return
    pollTimer = setInterval(async () => {
      if (!isRunning.value && auditRunStatus.value !== 'running') {
        stopPolling()
        return
      }
      await checkCurrentStatus(false)
    }, 1500)
  }

  function stopPolling() {
    if (pollTimer) {
      clearInterval(pollTimer)
      pollTimer = null
    }
  }

  /**
   * Kiểm tra trạng thái trực tiếp từ server
   */
  async function checkCurrentStatus(shouldStartPolling = true) {
    try {
      const res = await http.get('/night-audit/check-status')
      if (res.data?.success && res.data?.data) {
        const data = res.data.data
        if (data.is_running) {
          const active = data.active_step
          const latestRun = data.latest_run
          handleProgressUpdate({
            username: active?.username || latestRun?.username || 'Hệ thống',
            step_order: active?.step_order || (latestRun ? 1 : 1),
            percent: active?.percent || (active?.step_order ? Math.round((active.step_order / 18) * 100) : 10),
          }, false)
          if (shouldStartPolling) {
            startPolling()
          }
        } else if (isRunning.value && auditRunStatus.value === 'running') {
          stopPolling()
          if (data.latest_run?.status === 'succeeded') {
            await handleCompleted(data.latest_run, false)
          } else if (data.latest_run?.status === 'failed') {
            // Run thất bại trên server = transaction đã rollback
            handleFailed({ ...data.latest_run, rollback_done: true }, false)
          }
        }
      }
    } catch (_) {
      // Bỏ qua lỗi mạng
    }
  }

  /**
   * Tín hiệu realtime từ server: chỉ nhận của chi nhánh đang làm việc và của lần sang ngày sau khi đăng nhập
   */
  function handleRealtimeEvent(event = {}) {
    if (!isSignalForBranch(event, currentBranchCode()) || isStaleSignal(event.payload)) return
    if (event.status === 'started' || event.status === 'progress') {
      handleProgressUpdate(event.payload)
    } else if (event.status === 'completed') {
      handleCompleted(event.payload)
    } else if (event.status === 'failed') {
      handleFailed({ error_message: event.message, ...event.payload })
    }
  }

  /**
   * Tín hiệu realtime chỉ phát một lần, máy mất kết nối đúng lúc đó sẽ lỡ.
   * Tự hỏi lại ngày hệ thống: đã sang ngày kể từ lúc đăng nhập thì đăng xuất như bình thường.
   */
  async function checkSystemDate() {
    const token = authStore.token
    if (!token || isCheckingDate || isInitiator.value || auditRunStatus.value === 'succeeded') return
    isCheckingDate = true
    try {
      // Đã thấy tiến trình nhưng lỡ tín hiệu kết thúc
      if (isRunning.value) {
        await checkCurrentStatus(false)
        return
      }
      const branchCode = currentBranchCode()
      const res = await http.get('/system-date')
      const systemDate = res.data?.data?.system_date
      // Trong lúc chờ đã đăng xuất, đổi chi nhánh hoặc nhận được tín hiệu realtime
      const isOutdated = () => authStore.token !== token || currentBranchCode() !== branchCode
        || isRunning.value || auditRunStatus.value === 'succeeded'
      if (isOutdated() || !hasRolledSinceLogin(localStorage, branchCode, systemDate)) return

      const run = (await fetchAuditStatus())?.latest_run
      if (isOutdated()) return
      await handleCompleted(run?.status === 'succeeded' && run.target_system_date === systemDate ? run : {}, false)
    } catch (_) {
      // Mất mạng: lần kiểm tra sau sẽ hỏi lại
    } finally {
      isCheckingDate = false
    }
  }

  /**
   * Khởi chạy Sang ngày từ phía Initiator
   */
  async function fetchAuditStatus() {
    try {
      const res = await http.get('/night-audit/check-status')
      return res.data?.success ? res.data.data : null
    } catch (_) {
      return null
    }
  }

  /**
   * Trình duyệt mất kết nối/hết thời gian chờ trước khi server trả lời:
   * server có thể vẫn đang chạy hoặc đã sang ngày xong. Hỏi lại server
   * cho tới khi có kết quả thật, không báo lỗi/rollback khi chưa chắc chắn.
   */
  function verifyUnknownResult(baselineSystemDate, lostError) {
    isVerifyingResult.value = true
    const deadline = Date.now() + NIGHT_AUDIT_RUN_TIMEOUT_MS

    return new Promise(resolve => {
      const check = async () => {
        verifyTimer = null
        const status = await fetchAuditStatus()
        const outcome = resolveAuditOutcome(status, baselineSystemDate)

        if (outcome === 'running' && Date.now() < deadline) {
          verifyTimer = setTimeout(check, 2000)
          return
        }

        isVerifyingResult.value = false
        if (outcome === 'succeeded') {
          await handleCompleted(status?.latest_run || {}, true)
          resolve({ success: true, data: status?.latest_run })
        } else if (outcome === 'failed' && status) {
          const run = status.latest_run || {}
          // Chỉ tính lần chạy của chính ngày vừa bấm (tránh lấy lỗi của lần chạy cũ)
          const serverFailed = run.status === 'failed'
            && (!baselineSystemDate || run.source_system_date === baselineSystemDate)
          handleFailed({
            error_message: serverFailed
              ? (run.error_message || 'Sang ngày thất bại.')
              : 'Sang ngày chưa thực hiện được. Ngày hệ thống chưa thay đổi, vui lòng thử lại.',
            failed_step: run.failed_step,
            rollback_done: serverFailed,
          }, true)
          resolve({ success: false, error: lostError })
        } else {
          handleFailed({
            error_message: 'Mất kết nối tới máy chủ, chưa xác định được kết quả sang ngày. Vui lòng tải lại trang để kiểm tra ngày hệ thống trước khi chạy lại.',
          }, true)
          resolve({ success: false, error: lostError })
        }
      }
      verifyTimer = setTimeout(check, 1000)
    })
  }

  async function triggerNightAudit({ occupiedToDirty = true, emptyToInspect = true, forceRerun = false } = {}) {
    clearAllTimers()
    isInitiator.value = true
    rollbackDone.value = false
    const baselineSystemDate = (await fetchAuditStatus())?.system_date || null
    executorUsername.value = authStore.user?.username || authStore.user?.name || 'system'

    // Bật modal ngay từ bước 1 và phát thông báo tức thì sang các tab khác trong cùng trình duyệt
    handleProgressUpdate({
      username: executorUsername.value,
      step_order: 1,
      percent: 6
    }, true)

    try {
      const res = await http.post('/night-audit/run', {
        occupied_to_dirty: occupiedToDirty,
        empty_to_inspect: emptyToInspect,
        force_rerun: forceRerun
      }, { timeout: NIGHT_AUDIT_RUN_TIMEOUT_MS })

      if (res.data && res.data.success) {
        await handleCompleted(res.data, true)
        return { success: true, data: res.data }
      } else {
        const errMsg = res.data?.message || 'Không thể chuyển ngày hệ thống.'
        handleFailed({ message: errMsg }, true)
        return { success: false, message: errMsg }
      }
    } catch (err) {
      if (!isServerAuditResponse(err)) {
        return verifyUnknownResult(baselineSystemDate, err)
      }
      handleFailed(err, true)
      return { success: false, error: err }
    }
  }

  // Compatibility aliases
  function handleRemoteStarted(payload = {}) {
    handleProgressUpdate(payload)
  }
  function handleRemoteCompleted(payload = {}) {
    handleCompleted(payload)
  }
  function handleRemoteFailed(payload = {}) {
    handleFailed(payload)
  }

  return {
    showModal,
    isRunning,
    isInitiator,
    auditRunStatus,
    currentStepIndex,
    progressPercent,
    executorUsername,
    auditRunError,
    auditErrorDetails,
    rollbackDone,
    isVerifyingResult,
    autoCloseCountdown,
    toggleShowDetails,
    auditSteps,
    currentRunningStepText,
    currentFailedStepText,
    finishStepText,
    triggerNightAudit,
    closeModal,
    checkCurrentStatus,
    checkSystemDate,
    handleRealtimeEvent,
    startPolling,
    stopPolling,
    handleProgressUpdate,
    handleCompleted,
    handleFailed,
    handleRemoteStarted,
    handleRemoteCompleted,
    handleRemoteFailed,
  }
})
