// Task 608: nhớ dữ liệu lần xem trước của một màn hình trong phiên làm việc. Quay lại màn thì hiện ngay
// rồi tải mới ngầm, không che bằng vòng quay. Không lưu xuống trình duyệt, F5 là tải lại từ đầu.
const cache = new Map()

// Tách theo chi nhánh và người dùng để đổi tài khoản/chi nhánh không thấy dữ liệu của nhau.
const fullKey = (auth, name) => `${auth?.activeBranch?.id ?? ''}:${auth?.user?.id ?? ''}:${name}`

const copy = value => JSON.parse(JSON.stringify(value))

export function readScreenCache(auth, name) {
  const value = cache.get(fullKey(auth, name))
  return value === undefined ? null : copy(value)
}

export function writeScreenCache(auth, name, value) {
  if (value === undefined || value === null) return
  cache.set(fullKey(auth, name), copy(value))
}

export function clearScreenCache(prefix = '') {
  for (const key of [...cache.keys()]) {
    if (key.split(':').slice(2).join(':').startsWith(prefix)) cache.delete(key)
  }
}

let watching = false

// Màn cho sửa dữ liệu (Đăng ký) không được dựng lại từ bản cũ: có thao tác ghi trên máy này
// hoặc máy khác vừa lưu đăng ký thì bỏ bản nhớ.
export function dropScreenCacheOnChanges(prefix, http, echo) {
  if (watching) return
  watching = true
  http?.interceptors.request.use(config => {
    if (String(config.method || 'get').toLowerCase() !== 'get') clearScreenCache(prefix)
    return config
  })
  echo?.channel('pms-channel').listen('.reservation.updated', () => clearScreenCache(prefix))
}
