// Ngày hệ thống tại lúc đăng nhập (theo chi nhánh đang chọn). Ngày trên server mới hơn mốc này
// nghĩa là đã sang ngày trong phiên: máy lỡ tín hiệu realtime vẫn biết để đăng xuất.
export const SESSION_DATE_KEY = 'pms_session_system_date'
export const SYSTEM_DATE_CHECK_MS = 30 * 1000

const normalizeBranch = (code) => String(code || '').trim().toUpperCase()
const normalizeDate = (date) => String(date || '').slice(0, 10)

export function readSessionDate(storage, branchCode) {
  try {
    const saved = JSON.parse(storage.getItem(SESSION_DATE_KEY) || 'null')
    return saved && saved.branch === normalizeBranch(branchCode) ? saved.date || null : null
  } catch (_) {
    return null
  }
}

export function clearSessionDate(storage) {
  storage.removeItem(SESSION_DATE_KEY)
}

/**
 * So ngày trên server với mốc của phiên. Chưa có mốc, vừa đổi chi nhánh hoặc ngày lùi lại thì ghi mốc mới.
 * @returns {boolean} true nếu đã sang ngày kể từ lúc đăng nhập
 */
export function hasRolledSinceLogin(storage, branchCode, serverDate) {
  const date = normalizeDate(serverDate)
  if (!date) return false
  const baseline = readSessionDate(storage, branchCode)
  if (baseline && date > baseline) return true
  if (baseline !== date) {
    storage.setItem(SESSION_DATE_KEY, JSON.stringify({ branch: normalizeBranch(branchCode), date }))
  }
  return false
}

/** Tín hiệu của lần sang ngày đã xong trước khi đăng nhập. */
export function isStaleAuditSignal(payload, sessionDate) {
  const target = normalizeDate(payload?.target_date || payload?.target_system_date)
  return Boolean(target && sessionDate && target <= sessionDate)
}

/** Các chi nhánh dùng chung kênh realtime: chỉ nhận tín hiệu của đúng chi nhánh đang làm việc. */
export function isSignalForBranch(event, branchCode) {
  const own = normalizeBranch(branchCode)
  return Boolean(own) && normalizeBranch(event?.branch_code) === own
}
