import axios from 'axios'
import { currentScreenIsViewOnly } from '@/utils/module-menu'
import { installGetCoalescing } from '@/utils/coalesce-get'

const http = axios.create({
  baseURL: '/api',
  timeout: 15000,
  headers: {
    'Content-Type': 'application/json',
    'Accept': 'application/json',
  },
})

// Request interceptor
http.interceptors.request.use(
  (config) => {
    const token = localStorage.getItem('pms_token') || sessionStorage.getItem('pms_token')
    if (token) {
      config.headers.Authorization = `Bearer ${token}`
    }

    // Đính kèm ngôn ngữ hiện tại của người dùng vào header
    const lang = localStorage.getItem('pms_lang') || 'vi'
    config.headers['Accept-Language'] = lang
    config.headers['X-Language'] = lang

    // Màn hình đang thao tác (tab) để lịch sử thao tác ghi đúng cột "Màn hình"
    try {
      // Phân quyền màn hình 08/12: vào Đặt phòng / Lễ tân / Buồng phòng không chọn tab là đang ở Sơ đồ phòng.
      const currentModule = (window.location.pathname || '').split('/').filter(Boolean)[0]
      const tab = new URLSearchParams(window.location.search).get('tab')
        || (['reservation', 'frontdesk', 'housekeeping'].includes(currentModule) ? 'room-map' : null)
      if (tab && !config.headers['X-Screen']) {
        config.headers['X-Screen'] = tab
      }
      // Task 575: màn hình mở ở chế độ chỉ xem -> API từ chối mọi thao tác thay đổi dữ liệu
    if (currentScreenIsViewOnly()) config.headers['X-Screen-Mode'] = 'view-only'
    // Phân hệ đang mở (frontdesk / reservation / housekeeping...) để ghi bộ phận thao tác
      const moduleSegment = (window.location.pathname || '').split('/').filter(Boolean)[0]
      if (moduleSegment && !config.headers['X-Module']) {
        config.headers['X-Module'] = moduleSegment
      }
    } catch (_) { /* không có window (SSR/test) */ }

    // Đính kèm chi nhánh hiện tại để backend chuyển connection DB tương ứng
    const branchCode = localStorage.getItem('selected_branch_code')
    const branchId = localStorage.getItem('selected_branch_id')
    if (!config.headers['X-Branch-Code'] && branchCode) {
      config.headers['X-Branch-Code'] = branchCode
    }
    if (!config.headers['X-Branch-Id'] && branchId) {
      config.headers['X-Branch-Id'] = branchId
    }

    // Nếu data là FormData, xóa Content-Type để trình duyệt / Axios tự tạo header multipart kèm boundary chuẩn
    if (config.data instanceof FormData) {
      delete config.headers['Content-Type']
      delete config.headers['content-type']
      if (typeof config.headers.delete === 'function') {
        config.headers.delete('Content-Type')
        config.headers.delete('content-type')
      }
    }

    return config
  },
  (error) => Promise.reject(error)
)

// Flag tránh redirect nhiều lần khi nhiều request 401 cùng lúc
let _isRedirectingToLogin = false

// Response interceptor
http.interceptors.response.use(
  (response) => {
    // Đồng bộ chuỗi (SyncCompanyAllBranch): báo các chi nhánh không đồng bộ được
    const syncWarnings = response.data?.sync_warnings
    if (Array.isArray(syncWarnings) && syncWarnings.length > 0) {
      import('@/stores/ui-store')
        .then(({ useUiStore }) => useUiStore().showToast(`Đồng bộ chuỗi chưa hoàn tất: ${syncWarnings.join(' | ')}`, 'warning', 9000))
        .catch(() => console.warn('Đồng bộ chuỗi:', syncWarnings))
    }
    return response
  },
  (error) => {
    if (error.response) {
      const status = error.response.status

      // 401 = Token hết hạn / không hợp lệ (ví dụ: server migrate:fresh)
      // 419 = Session/CSRF expired
      if ((status === 401 || status === 419) && !_isRedirectingToLogin) {
        _isRedirectingToLogin = true

        // Bảo mật nâng cao: lưu lý do để trang đăng nhập hiển thị (hết phiên / bị giới hạn IP, thời gian)
        const code = error.response.data?.code
        if (['session_expired', 'access_restricted'].includes(code) && error.response.data?.message) {
          sessionStorage.setItem('pms_login_notice', error.response.data.message)
        }

        // Xóa sạch toàn bộ auth state ở localStorage và sessionStorage
        localStorage.removeItem('pms_token')
        localStorage.removeItem('pms_permissions')
        localStorage.removeItem('pms_branches')
        localStorage.removeItem('pms_active_branch')
        localStorage.removeItem('pms_roles')
        sessionStorage.removeItem('pms_token')
        sessionStorage.removeItem('pms_user')
        localStorage.removeItem('pms_lang')
        // Xóa các keys cấu hình cũ ở localStorage nếu cần
        Object.keys(localStorage)
          .filter(key => key.startsWith('pms_'))
          .forEach(key => localStorage.removeItem(key))

        if (window.location.pathname !== '/login') {
          window.location.href = '/login'
        }

        // Reset flag sau 3 giây để tránh lock vĩnh viễn
        setTimeout(() => { _isRedirectingToLogin = false }, 3000)
      } else if (status === 403 && error.response.data?.code === 'VIEW_ONLY_SCREEN') {
        import('@/stores/ui-store')
          .then(({ useUiStore }) => useUiStore().showToast(error.response.data.message || 'Màn hình này chỉ cho xem, không thao tác được.', 'warning'))
          .catch(() => {})
      } else if (status === 403) {
        console.error('Không có quyền truy cập')
        // 09/12: máy chủ chặn vì không có quyền -> nạp lại quyền để các nút không có quyền chuyển xám
        if (!String(error.config?.url || '').endsWith('/me')) {
          import('@/stores/auth-store')
            .then(({ useAuthStore }) => useAuthStore().refreshPermissions({ minInterval: 3000 }))
            .catch(() => {})
        }
      } else if (status === 500) {
        console.error('Lỗi máy chủ')
      }
    }
    return Promise.reject(error)
  }
)

installGetCoalescing(http, () => [
  localStorage.getItem('pms_token') || sessionStorage.getItem('pms_token'),
  localStorage.getItem('selected_branch_code'),
  localStorage.getItem('selected_branch_id'),
].join(':'))

export default http
