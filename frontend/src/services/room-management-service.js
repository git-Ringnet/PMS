import http from './http'

// Quản lý phòng: Thống kê phòng (sp_065) / Doanh thu (sp_232 + sp_223)
export const fetchRoomManagementReport = (params) =>
  http.get('/room-management/report', { params, timeout: 60000 })

export const exportRoomManagementReport = (params) =>
  http.get('/room-management/export', { params, responseType: 'blob', timeout: 60000 })
