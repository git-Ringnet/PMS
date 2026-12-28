import { locationScopedCode } from '@/utils/permission-scope.js'
import { defineStore } from 'pinia'
import http from '@/services/http'
import { setModuleMenuItems } from '@/utils/module-menu'
import { clearSessionDate } from './night-audit-session'

const cleanOldLocalConfigs = () => {
  const oldKeys = [
    'pms_icon_size_g1', 'pms_icon_size_g2', 'pms_icon_size_g3', 'pms_icon_size_g4', 'pms_icon_size_g5',
    'pms_exact_position', 'pms_floor_orientation', 'pms_room_width', 'pms_room_height',
    'pms_room_map_auto_scale', 'pms_room_map_scale', 'pms_header_bg_color', 'pms_visible_columns'
  ]
  oldKeys.forEach(k => localStorage.removeItem(k))
}

const sanitizeUserSettings = (settings = {}) => {
  const sanitized = { ...(settings || {}) }
  // Dữ liệu cũ có thể vẫn lưu màu topbar theo từng user, nhưng không còn được áp dụng.
  delete sanitized.topbar_color
  return sanitized
}

export const useAuthStore = defineStore('auth', {
  state: () => ({
    user: null,
    token: localStorage.getItem('pms_token') || sessionStorage.getItem('pms_token') || null,
    settings: {},
    systemThemeColor: '#006bdb',
    loading: false,
    error: null,
    // ── Permission & Branch state ──────────────────────────────
    permissions: JSON.parse(localStorage.getItem('pms_permissions') || '[]'),
    branches: JSON.parse(localStorage.getItem('pms_branches') || '[]'),
    activeBranch: JSON.parse(localStorage.getItem('pms_active_branch') || 'null'),
    roles: JSON.parse(localStorage.getItem('pms_roles') || '[]'),
    // Ứng dụng (PMS/POS/SYS) được gán theo vị trí; null = không giới hạn (user cũ)
    applications: JSON.parse(localStorage.getItem('pms_applications') || 'null'),
    systemDate: localStorage.getItem('pms_system_date') || '',
    // Task 575: cấu hình menu module (màn hình mở thêm / chế độ chỉ xem)
    moduleMenuItems: JSON.parse(localStorage.getItem('pms_module_menu') || '[]'),
    // Phân quyền màn hình 08/12: màn hình tự thêm từ menu { "/housekeeping?tab=minibar": "hk.xxx.view" }
    screenPaths: JSON.parse(localStorage.getItem('pms_screen_paths') || '{}'),
    // 08/12: bộ quyền riêng theo phân hệ (mã gốc -> mã riêng)
    permissionAliases: JSON.parse(localStorage.getItem('pms_permission_aliases') || '{}'),
  }),

  getters: {
    isAuthenticated: (state) => !!state.token,

    /** Kiểm tra user có quyền cụ thể không */
    hasPermission: (state) => (code) => {
      // Super admin có tất cả quyền
      if (state.roles.some(r => r.role_code === 'super_admin')) return true
      return state.permissions.includes(locationScopedCode(state.permissionAliases, code))
    },

    /** Kiểm tra user có bất kỳ quyền nào trong danh sách */
    canAny: (state) => (codes) => {
      if (state.roles.some(r => r.role_code === 'super_admin')) return true
      return codes.some(c => state.permissions.includes(locationScopedCode(state.permissionAliases, c)))
    },

    /** Task 471: user chỉ vào ứng dụng đã được gán trong Cơ cấu tổ chức */
    hasApplication: (state) => (code) => {
      if (!code) return true
      if (!Array.isArray(state.applications)) return true
      return state.applications.map(item => String(item).toUpperCase()).includes(String(code).toUpperCase())
    },

    isSuperAdmin: (state) => state.roles.some(r => r.role_code === 'super_admin'),
    isAdmin: (state) => state.roles.some(r => ['super_admin', 'branch_admin', 'admin'].includes(r.role_code)),
    themeColor: (state) => state.systemThemeColor || '#006bdb',
  },

  actions: {
    setPermissionAliases(aliases) {
      this.permissionAliases = aliases && typeof aliases === 'object' && !Array.isArray(aliases) ? aliases : {}
      localStorage.setItem('pms_permission_aliases', JSON.stringify(this.permissionAliases))
    },
    /**
     * 09/12: nạp lại quyền của chính mình (admin vừa đổi phân quyền khi nhân viên đang mở màn) để nút không có quyền
     * chuyển xám ngay, không cần đăng nhập lại. Gọi khi quay lại tab trình duyệt hoặc khi máy chủ báo không có quyền.
     */
    async refreshPermissions({ minInterval = 0 } = {}) {
      if (!this.token) return
      const now = Date.now()
      if (this._permissionsRefreshing || now - (this._permissionsRefreshedAt || 0) < minInterval) return
      this._permissionsRefreshing = true
      try {
        const branchId = localStorage.getItem('selected_branch_id')
        const response = await http.get('/me', { headers: branchId ? { 'X-Branch-Id': branchId } : {} })
        const { permissions, roles, permission_aliases, screen_paths } = response.data || {}
        if (Array.isArray(permissions)) {
          this.permissions = permissions
          localStorage.setItem('pms_permissions', JSON.stringify(permissions))
        }
        if (Array.isArray(roles)) {
          this.roles = roles
          localStorage.setItem('pms_roles', JSON.stringify(roles))
        }
        this.setPermissionAliases(permission_aliases)
        this.setScreenPaths(screen_paths)
      } catch (_) { /* giữ quyền đang có */ } finally {
        this._permissionsRefreshedAt = Date.now()
        this._permissionsRefreshing = false
      }
    },
    setScreenPaths(paths) {
      this.screenPaths = paths && typeof paths === 'object' && !Array.isArray(paths) ? paths : {}
      localStorage.setItem('pms_screen_paths', JSON.stringify(this.screenPaths))
    },

    async initialize() {
      if (this.token) {
        try {
          this.loading = true
          const branchId = localStorage.getItem('selected_branch_id')
          const headers = branchId ? { 'X-Branch-Id': branchId } : {}
          const response = await http.get('/me', { headers })
          const { user, permissions, branches, active_branch, roles, applications, screen_paths, permission_aliases } = response.data
          this.user = user
          this.setScreenPaths(screen_paths)
          this.setPermissionAliases(permission_aliases)
          this.settings = sanitizeUserSettings(user.setting?.settings)
          // Cập nhật permissions/branches/roles nếu server trả về
          if (permissions) {
            this.permissions = permissions
            this.branches = branches || []
            this.activeBranch = active_branch || null
            this.roles = roles || []
            this.applications = Array.isArray(applications) ? applications : null
            localStorage.setItem('pms_applications', JSON.stringify(this.applications))
            localStorage.setItem('pms_permissions', JSON.stringify(this.permissions))
            localStorage.setItem('pms_branches', JSON.stringify(this.branches))
            localStorage.setItem('pms_active_branch', JSON.stringify(this.activeBranch))
            localStorage.setItem('pms_roles', JSON.stringify(this.roles))
          }
          cleanOldLocalConfigs()
          await this.loadModuleMenu()
          // Ngày hệ thống và màu giao diện không phải điều kiện xác thực.
          // Tải ngầm để router không bị giữ tối đa theo timeout của API khi refresh trang.
          void Promise.allSettled([this.fetchSystemDate(), this.fetchSystemTheme()])
        } catch (err) {
          console.error('Không thể xác thực user hiện tại', err)
          this.logout()
        } finally {
          this.loading = false
        }
      }
    },

    setSystemDate(date) {
      if (date) {
        this.systemDate = String(date).split('T')[0].split(' ')[0]
        localStorage.setItem('pms_system_date', this.systemDate)
      }
    },

    /** Task 575: tải cấu hình menu module (màn hình mở thêm, chế độ chỉ xem); lỗi mạng thì giữ bản đã lưu. */
    async loadModuleMenu() {
      try {
        const response = await http.get('/module-menu-items')
        this.moduleMenuItems = Array.isArray(response.data?.data) ? response.data.data : []
        localStorage.setItem('pms_module_menu', JSON.stringify(this.moduleMenuItems))
      } catch (_) { /* giữ bản đã lưu */ }
      setModuleMenuItems(this.moduleMenuItems)
    },

    async fetchSystemDate() {
      try {
        const res = await http.get('/system-date')
        if (res.data?.success && res.data.data?.system_date) {
          this.setSystemDate(res.data.data.system_date)
          return this.systemDate
        }
      } catch (e) {
        console.error('Lỗi khi fetchSystemDate trong authStore:', e)
      }
      return this.systemDate
    },

    async login(username, password) {
      try {
        this.loading = true
        this.error = null
        const response = await http.post('/login', { username, password })
        const { token, user, permissions, branches, active_branch, roles, applications, screen_paths, permission_aliases } = response.data

        clearSessionDate(localStorage)
        this.token = token
        this.setScreenPaths(screen_paths)
        this.setPermissionAliases(permission_aliases)
        this.user = user
        this.permissions = permissions || []
        this.branches = branches || []
        this.activeBranch = active_branch || null
        this.roles = roles || []
        this.applications = Array.isArray(applications) ? applications : null

        localStorage.setItem('pms_token', token)
        localStorage.setItem('pms_applications', JSON.stringify(this.applications))
        localStorage.setItem('pms_permissions', JSON.stringify(this.permissions))
        localStorage.setItem('pms_branches', JSON.stringify(this.branches))
        localStorage.setItem('pms_active_branch', JSON.stringify(this.activeBranch))
        localStorage.setItem('pms_roles', JSON.stringify(this.roles))
        if (this.activeBranch) {
          localStorage.setItem('selected_branch_id', this.activeBranch.id)
          localStorage.setItem('selected_branch_code', this.activeBranch.code)
        }

        this.settings = sanitizeUserSettings(user.setting?.settings)
        cleanOldLocalConfigs()
        await this.loadModuleMenu()
        await this.fetchSystemTheme()

        // Kiểm tra ngay xem hệ thống có đang trong tiến trình Sang ngày hay không
        try {
          const { useNightAuditStore } = await import('./night-audit-store')
          const nightAuditStore = useNightAuditStore()
          await nightAuditStore.checkCurrentStatus()
          // Ghi mốc ngày hệ thống của phiên vừa đăng nhập
          await nightAuditStore.checkSystemDate()
        } catch (_) {}

        return user
      } catch (err) {
        this.error = err.response?.data?.message || 'Đăng nhập thất bại. Vui lòng kiểm tra lại.'
        throw err
      } finally {
        this.loading = false
      }
    },

    /** Chuyển chi nhánh đang active — refresh permissions từ server */
    async switchBranch(branch) {
      this.activeBranch = branch
      localStorage.setItem('pms_active_branch', JSON.stringify(branch))
      localStorage.setItem('selected_branch_id', branch.id)
      localStorage.setItem('selected_branch_code', branch.code)

      // Refresh permissions theo branch mới
      try {
        const response = await http.get('/me', {
          headers: { 'X-Branch-Id': branch.id }
        })
        const { permissions, roles } = response.data
        if (permissions) {
          this.permissions = permissions
          this.roles = roles || []
          localStorage.setItem('pms_permissions', JSON.stringify(permissions))
          localStorage.setItem('pms_roles', JSON.stringify(roles || []))
        }
      } catch (err) {
        console.error('Không thể refresh permissions sau khi chuyển chi nhánh', err)
      }
    },

    async logout() {
      try {
        if (this.token) {
          await http.post('/logout')
        }
      } catch (err) {
        console.error('Lỗi khi gọi logout ở backend', err)
      } finally {
        this.token = null
        this.user = null
        this.settings = {}
        this.systemThemeColor = '#006bdb'
        this.permissions = []
        this.branches = []
        this.activeBranch = null
        this.roles = []
        this.applications = null
        this.moduleMenuItems = []
        setModuleMenuItems([])
        this.screenPaths = {}
        localStorage.removeItem('pms_screen_paths')
        this.permissionAliases = {}
        localStorage.removeItem('pms_permission_aliases')
        localStorage.removeItem('pms_module_menu')
        localStorage.removeItem('pms_applications')
        clearSessionDate(localStorage)
        localStorage.removeItem('pms_token')
        localStorage.removeItem('pms_permissions')
        localStorage.removeItem('pms_branches')
        localStorage.removeItem('pms_active_branch')
        localStorage.removeItem('pms_roles')
        localStorage.removeItem('selected_branch_id')
        localStorage.removeItem('selected_branch_code')
        sessionStorage.removeItem('pms_token')
      }
    },

    async updateUserSettings(newSettings) {
      try {
        const response = await http.put('/user-settings', { settings: newSettings })
        if (response.data && response.data.success) {
          this.settings = sanitizeUserSettings(response.data.data.settings)
          if (this.user) {
            if (!this.user.setting) this.user.setting = {}
            this.user.setting.settings = this.settings
          }
        }
        return this.settings
      } catch (err) {
        console.error('Lỗi khi cập nhật thiết lập người dùng', err)
        throw err
      }
    },

    async fetchSystemTheme() {
      try {
        const response = await http.get('/system-theme')
        this.systemThemeColor = response.data?.data?.color || '#006bdb'
        return this.systemThemeColor
      } catch (err) {
        console.error('Không thể tải màu nền hệ thống', err)
        this.systemThemeColor = '#006bdb'
        return this.systemThemeColor
      }
    },

    async updateSystemTheme(color) {
      const response = await http.put('/system-theme', { color })
      if (response.data?.success) {
        this.systemThemeColor = response.data?.data?.color || '#006bdb'
      }
      return this.systemThemeColor
    },
  },
})
