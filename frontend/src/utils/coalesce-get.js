// Nhiều thành phần cùng hỏi một dữ liệu lúc mở trang: nếu đang có đúng request đó chờ trả về thì dùng chung.
// Không lưu cache: trả về xong là lần hỏi sau gọi mới. Có thao tác ghi thì bỏ request đang chờ,
// để lần đọc sau thao tác không nhận kết quả cũ.
const SHARED_URLS = new Set([
  '/system-date',
  '/module-menu-items',
  '/hotel-settings',
  '/room-rate-codes',
  '/night-audit/check-status',
])

export function installGetCoalescing(client, contextKey = () => '') {
  const pending = new Map()
  const rawGet = client.get.bind(client)

  client.get = (url, config) => {
    // Có tùy chọn riêng (params, signal, headers...) thì không gộp.
    if (!SHARED_URLS.has(url) || config !== undefined) return rawGet(url, config)

    const key = `${contextKey()}|${url}`
    let request = pending.get(key)
    if (!request) {
      request = rawGet(url).finally(() => {
        if (pending.get(key) === request) pending.delete(key)
      })
      pending.set(key, request)
    }
    // Mỗi nơi gọi nhận một bản dữ liệu riêng để sửa không ảnh hưởng nơi khác.
    return request.then(response => ({ ...response, data: structuredClone(response.data) }))
  }

  client.interceptors.request.use(config => {
    if (String(config.method || 'get').toLowerCase() !== 'get') pending.clear()
    return config
  })

  return client
}
