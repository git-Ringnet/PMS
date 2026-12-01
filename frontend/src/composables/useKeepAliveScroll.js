import { getCurrentInstance, nextTick, onActivated, onBeforeUnmount, onMounted } from 'vue'

// Dòng 404: màn được KeepAlive giữ lại bị tách khỏi trang khi chuyển màn, trình duyệt đưa vị trí cuộn về 0.
// Ghi nhớ vị trí cuộn của từng vùng cuộn trong màn và trả lại khi quay lại.
export function rememberScrollPosition(positions, el) {
  if (!el || typeof el.scrollTop !== 'number') return
  positions.set(el, { top: el.scrollTop, left: el.scrollLeft || 0 })
}

export function restoreScrollPositions(positions) {
  for (const [el, pos] of positions) {
    if (!el.isConnected) {
      positions.delete(el)
      continue
    }
    if (el.scrollTop !== pos.top) el.scrollTop = pos.top
    if ((el.scrollLeft || 0) !== pos.left) el.scrollLeft = pos.left
  }
}

export function useKeepAliveScroll() {
  const instance = getCurrentInstance()
  const positions = new Map()
  let root = null
  let restoring = false

  const onScroll = (event) => {
    // Lúc đang trả lại vị trí cuộn, trình duyệt bắn sự kiện cuộn với giá trị 0: không ghi đè
    if (restoring) return
    rememberScrollPosition(positions, event.target === document ? null : event.target)
  }

  onMounted(() => {
    const el = instance?.proxy?.$el
    root = el && el.nodeType === 1 ? el : null
    // Sự kiện cuộn không nổi bọt nên bắt ở pha capture
    root?.addEventListener('scroll', onScroll, { capture: true, passive: true })
  })

  onActivated(async () => {
    if (!positions.size) return
    restoring = true
    await nextTick()
    restoreScrollPositions(positions)
    // Dữ liệu làm mới ngầm có thể vẽ lại bảng sau một khung hình
    requestAnimationFrame(() => {
      restoreScrollPositions(positions)
      restoring = false
    })
  })

  onBeforeUnmount(() => {
    root?.removeEventListener('scroll', onScroll, { capture: true })
    positions.clear()
  })
}
