import http from '@/services/http'
import { slotPreviewTabHtml } from './print-slot-data.js'

/**
 * Dựng bản in theo mẫu đã chọn ở Định nghĩa khách sạn › Mẫu in.
 * Trả về null khi chưa chọn mẫu / mẫu trống (422) hoặc lỗi: nơi gọi in tờ có sẵn, không chặn in.
 */
export async function renderPrintSlot(code, payload) {
  try {
    const { data } = await http.post(`/print-template-slots/${code}/render`, payload)
    return data?.html ? { html: data.html, name: data.template?.name || '' } : null
  } catch (error) {
    if (error.response?.status !== 422) console.error(error)
    return null
  }
}

export function writeSlotPreview(win, title, html) {
  win.document.open()
  win.document.write(slotPreviewTabHtml(title, html))
  win.document.close()
  win.focus()
}
