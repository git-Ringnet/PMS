import { onBeforeUnmount, ref } from 'vue'
import {
  MIN_COLUMN_PERCENT,
  applyColumnPercents,
  columnPercents,
  dropIndexAt,
  nextShownColumn,
  tradePercent,
  widthPercent,
} from '@/utils/report-designer-direct-edit'

/**
 * Kéo chuột trực tiếp trên trang của trình thiết kế báo cáo.
 * Trong lúc kéo chỉ đổi style của phần tử đang hiển thị; thả chuột mới ghi vào mẫu, nên mỗi lần kéo là một bước
 * hoàn tác và nhấn Esc thì trả lại như cũ.
 */
export const useReportDirectEdit = ({ commit, moveColumn, contentWidthPx }) => {
  const dragBadge = ref(null) // { x, y, text, atLimit }
  const dropMarker = ref(null) // { x, y, height }
  let endDrag = null

  const startDrag = (event, { cursor, onMove, onDrop, onReset }) => {
    if (event.button !== 0) return
    // Chặn luôn kéo-thả cả khối (draggable) của phần tử cha.
    event.preventDefault()
    event.stopPropagation()
    endDrag?.(false)
    const startX = event.clientX
    const startY = event.clientY
    let moved = false
    const previousCursor = document.body.style.cursor
    document.body.style.cursor = cursor

    const move = e => {
      if (!moved && Math.abs(e.clientX - startX) < 3 && Math.abs(e.clientY - startY) < 3) return
      moved = true
      onMove(e.clientX - startX, e.clientY - startY, e)
    }
    const up = () => endDrag?.(moved)
    const cancel = () => endDrag?.(false)
    // Esc bình thường đóng cả trình thiết kế nên phải chặn trước khi tới đó.
    const key = e => {
      if (e.key !== 'Escape') return
      e.preventDefault()
      e.stopImmediatePropagation()
      cancel()
    }
    endDrag = accepted => {
      endDrag = null
      window.removeEventListener('pointermove', move)
      window.removeEventListener('pointerup', up)
      window.removeEventListener('pointercancel', cancel)
      window.removeEventListener('blur', cancel)
      window.removeEventListener('keydown', key, true)
      document.body.style.cursor = previousCursor
      dragBadge.value = null
      dropMarker.value = null
      onReset?.()
      if (accepted) onDrop()
    }
    window.addEventListener('pointermove', move)
    window.addEventListener('pointerup', up)
    window.addEventListener('pointercancel', cancel)
    window.addEventListener('blur', cancel)
    window.addEventListener('keydown', key, true)
  }

  // Ghi nhớ style gốc để trả lại trước khi Vue cập nhật theo dữ liệu mới.
  const styleKeeper = () => {
    const saved = new Map()
    return {
      set(element, property, value) {
        if (!saved.has(element)) saved.set(element, element.getAttribute('style'))
        element.style.setProperty(property, value)
      },
      restore() {
        saved.forEach((style, element) => (style === null ? element.removeAttribute('style') : element.setAttribute('style', style)))
      }
    }
  }

  const columnElements = root => [...root.querySelectorAll('[data-designer-col]')]
    .filter(element => element.closest('[data-designer-columns]') === root)

  /** Các ô đại diện từng cột (ô tiêu đề, hoặc cột của khối nhiều cột). */
  const columnHeads = root => {
    const heads = []
    columnElements(root).forEach(element => {
      const index = Number(element.dataset.designerCol)
      if (!heads[index] && element.offsetWidth && !(element.colSpan > 1)) heads[index] = element
    })
    return heads
  }

  const measureColumns = root => columnHeads(root).map(element => element?.getBoundingClientRect().width || 0)

  // Khi in, cột không hẹp hơn từ dài nhất trong tiêu đề (cộng lề ô 8px mỗi bên và viền).
  const headerMinPercent = head => {
    const input = head?.querySelector('input')
    if (!input) return MIN_COLUMN_PERCENT
    const context = document.createElement('canvas').getContext('2d')
    const style = getComputedStyle(input)
    context.font = `${style.fontWeight} ${style.fontSize} ${style.fontFamily}`
    const widest = Math.max(0, ...input.value.split(/\s+/).map(word => context.measureText(word).width))
    return Math.max(MIN_COLUMN_PERCENT, ((widest + 17) / contentWidthPx()) * 100)
  }

  const startColumnResize = (event, block, index) => {
    const root = event.currentTarget.closest('[data-designer-columns]')
    const nextIndex = nextShownColumn(block.columns, index)
    if (!root || nextIndex < 0) return
    const measured = measureColumns(root)
    const percents = columnPercents(block.columns, measured)
    const pairPercent = percents[index] + percents[nextIndex]
    const pairPx = (measured[index] || 0) + (measured[nextIndex] || 0)
    if (!pairPx) return
    const heads = columnHeads(root)
    const minLeft = headerMinPercent(heads[index])
    const minRight = headerMinPercent(heads[nextIndex])
    const keeper = styleKeeper()
    let result = [percents[index], percents[nextIndex]]
    startDrag(event, {
      cursor: 'col-resize',
      onMove(dx, dy, e) {
        result = tradePercent(percents[index], percents[nextIndex], dx * (pairPercent / pairPx), minLeft, minRight)
        columnElements(root).forEach(element => {
          const column = Number(element.dataset.designerCol)
          const value = column === index ? result[0] : column === nextIndex ? result[1] : percents[column]
          if (value !== null && value !== undefined && !(element.colSpan > 1)) keeper.set(element, 'width', `${value}%`)
        })
        const wanted = percents[index] + dx * (pairPercent / pairPx)
        dragBadge.value = { x: e.clientX, y: e.clientY, text: `${result[0]}% | ${result[1]}%`, atLimit: Math.abs(wanted - result[0]) > 0.2 }
      },
      onReset: keeper.restore,
      onDrop() {
        percents[index] = result[0]
        percents[nextIndex] = result[1]
        applyColumnPercents(block.columns, percents)
        commit()
      }
    })
  }

  const startColumnMove = (event, block, index) => {
    const root = event.currentTarget.closest('[data-designer-columns]')
    const heads = root ? columnHeads(root) : []
    if (heads.length < 2) return
    let target = index
    startDrag(event, {
      cursor: 'grabbing',
      onMove(dx, dy, e) {
        const rects = heads.map(element => element.getBoundingClientRect())
        const slot = dropIndexAt(rects, e.clientX)
        target = slot > index ? slot - 1 : slot
        const table = root.getBoundingClientRect()
        dropMarker.value = {
          x: slot < rects.length ? rects[slot].left : rects[rects.length - 1].right,
          y: table.top,
          height: table.height
        }
        dragBadge.value = { x: e.clientX, y: e.clientY, text: block.columns[index]?.header || `${index + 1}` }
      },
      onDrop() {
        if (target !== index) moveColumn(block, index, target - index)
      }
    })
  }

  const startBlockResize = (event, block, axis) => {
    const card = event.currentTarget.closest('[data-designer-block]')
    if (!card) return
    const scale = card.getBoundingClientRect().width / (card.offsetWidth || 1) || 1
    const parentWidth = card.parentElement.clientWidth
      - parseFloat(getComputedStyle(card.parentElement).paddingLeft || 0)
      - parseFloat(getComputedStyle(card.parentElement).paddingRight || 0)
    const width = card.offsetWidth
    const height = card.offsetHeight
    const keeper = styleKeeper()
    let apply = null

    if (axis === 'e') {
      startDrag(event, {
        cursor: 'ew-resize',
        onMove(dx, dy, e) {
          const percent = widthPercent(width + dx / scale, parentWidth)
          keeper.set(card, 'width', `${percent}%`)
          dragBadge.value = { x: e.clientX, y: e.clientY, text: `${percent}%` }
          apply = () => { block.style.width = percent === 100 ? '' : `${percent}%` }
        },
        onReset: keeper.restore,
        onDrop() { apply?.(); commit() }
      })
      return
    }

    const inner = card.querySelector('[data-designer-height]')
    const image = block.type === 'image'
    const isText = block.type === 'text'
    // Khối chữ không được thấp hơn nội dung; kéo xuống tới mức đó là trở về tự động.
    let natural = 0
    if (isText) {
      const previous = card.style.height
      card.style.height = 'auto'
      natural = card.offsetHeight
      card.style.height = previous
    }
    const base = isText ? height : (inner?.offsetHeight || Number(image ? block.imageHeight || 70 : block.height) || 20)
    startDrag(event, {
      cursor: image ? 'nwse-resize' : 'ns-resize',
      onMove(dx, dy, e) {
        let value = Math.round(base + dy / scale)
        if (image && inner?.tagName === 'IMG') {
          // Giữ tỉ lệ ảnh và không vượt bề ngang của khối.
          const ratio = inner.offsetWidth / (inner.offsetHeight || 1)
          const maxHeight = Math.max(10, (parentWidth - 24) / (ratio || 1))
          const delta = Math.abs(dx) > Math.abs(dy) ? dx / (ratio || 1) : dy
          value = Math.round(Math.min(maxHeight, base + delta / scale))
        }
        value = Math.max(image ? 10 : 1, value)
        if (isText) {
          const auto = value <= natural
          keeper.set(card, 'height', auto ? 'auto' : `${value}px`)
          apply = () => { block.style.height = auto ? '' : `${value}px` }
          value = auto ? natural : value
        } else {
          if (inner) {
            keeper.set(inner, 'height', `${value}px`)
            if (image) {
              keeper.set(inner, 'max-height', 'none')
              keeper.set(inner, 'width', 'auto')
            }
          }
          apply = () => { block[image ? 'imageHeight' : 'height'] = value }
        }
        dragBadge.value = { x: e.clientX, y: e.clientY, text: `${value}px` }
      },
      onReset: keeper.restore,
      onDrop() { apply?.(); commit() }
    })
  }

  /** Kéo lề trang trên thước. `direction` = 1 khi kéo sang phải/xuống dưới làm lề rộng ra, -1 khi ngược lại. */
  const startMarginDrag = (event, { axis, direction, startMm, pxPerMm, clamp, onChange, onDrop }) => {
    let value = startMm
    startDrag(event, {
      cursor: axis === 'x' ? 'ew-resize' : 'ns-resize',
      onMove(dx, dy, e) {
        value = clamp(startMm + ((axis === 'x' ? dx : dy) * direction) / pxPerMm)
        onChange(value)
        dragBadge.value = { x: e.clientX, y: e.clientY, text: `${value} mm` }
      },
      onReset: () => onChange(null),
      onDrop() { if (value !== startMm) onDrop(value) }
    })
  }

  /** Kéo trong khung tự do: onMove trả về chữ hiện cạnh chuột, onReset trả về kết quả cho onDrop. */
  const startFreeDrag = (event, { cursor, onMove, onReset, onDrop }) => {
    let result = null
    startDrag(event, {
      cursor,
      onMove(dx, dy, e) {
        const label = onMove(dx, dy, e)
        dragBadge.value = { x: e.clientX, y: e.clientY, text: label.text, overlap: label.warning === 'overlap' }
      },
      onReset() { result = onReset() },
      onDrop() { onDrop(result) }
    })
  }

  /** Nhấp đúp vào cạnh kéo: trả về kích thước tự động. */
  const resetBlockSize = (block, axis) => {
    if (axis === 'e') block.style.width = ''
    else if (axis === 'se') delete block.imageHeight
    else if (block.type === 'text') block.style.height = ''
    else return
    commit()
  }

  onBeforeUnmount(() => endDrag?.(false))

  return { dragBadge, dropMarker, columnHeads, measureColumns, startColumnResize, startColumnMove, startBlockResize, startMarginDrag, startFreeDrag, resetBlockSize }
}
