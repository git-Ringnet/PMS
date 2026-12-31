// Khung tự do: vị trí từng phần là { x, w } theo % bề ngang khung và { y, h } theo px.
// Lúc thiết kế thì đặt tự do; lúc in và xuất file thì xếp thành bảng lưới, vì Excel và Word không hiểu vị trí tuyệt đối.
// Hàm thuần, không đụng tới các loại khối khác.

const round1 = value => Math.round(value * 10) / 10
const EDGE = 0.05 // % coi như trùng mép
const MIN_WIDTH = 2
const MIN_HEIGHT = 4

const num = (value, fallback) => (Number.isFinite(Number(value)) ? Number(value) : fallback)

export const freeItems = block => block?.columns?.[0]?.blocks || []

/** Giữ khung trong bề ngang trang, không ra ngoài mép trên, không nhỏ quá mức còn nắm được. */
export const clampFrame = frame => {
  const w = Math.min(100, Math.max(MIN_WIDTH, num(frame?.w, 30)))
  return {
    x: round1(Math.min(100 - w, Math.max(0, num(frame?.x, 0)))),
    y: Math.max(0, Math.round(num(frame?.y, 0))),
    w: round1(w),
    h: Math.max(MIN_HEIGHT, Math.round(num(frame?.h, 20))),
  }
}

export const framesOverlap = (a, b) => a.x < b.x + b.w - EDGE && b.x < a.x + a.w - EDGE
  && a.y < b.y + b.h && b.y < a.y + a.h

export const hitsOther = (frame, others) => others.some(other => framesOverlap(frame, other))

/** Chỗ trống đầu tiên từ vị trí mong muốn trở xuống. */
export const findFreeSpot = (frame, others) => {
  const spot = clampFrame(frame)
  for (let guard = 0; guard < 200; guard += 1) {
    const hit = others.find(other => framesOverlap(spot, other))
    if (!hit) break
    spot.y = Math.ceil(hit.y + hit.h)
  }
  return spot
}

export const freeHeight = (block, frames = freeItems(block).map(item => clampFrame(item.frame))) => Math.max(
  20, Math.round(num(block?.height, 80)), ...frames.map(frame => frame.y + frame.h),
)

/**
 * Hít vào mép/giữa của phần khác và của khung. `edges` cho biết đang di chuyển (cả khung) hay kéo cạnh phải/dưới.
 * Trả về khung mới và các đường gióng để vẽ.
 */
export const snapFrame = (frame, others, { edges = 'move', toleranceX = 0.7, toleranceY = 5, height = 0 } = {}) => {
  const linesX = [0, 50, 100, ...others.flatMap(other => [other.x, other.x + other.w])]
  const linesY = [0, height, ...others.flatMap(other => [other.y, other.y + other.h])]
  const nearest = (points, lines, tolerance) => {
    let best = null
    points.forEach(point => lines.forEach(line => {
      const delta = line - point
      if (Math.abs(delta) <= tolerance && (!best || Math.abs(delta) < Math.abs(best.delta))) best = { delta, line }
    }))
    return best
  }
  const next = { ...frame }
  const moving = edges === 'move'
  const snapX = moving || edges.includes('e')
    ? nearest(moving ? [frame.x, frame.x + frame.w / 2, frame.x + frame.w] : [frame.x + frame.w], linesX, toleranceX) : null
  const snapY = moving || edges.includes('s')
    ? nearest(moving ? [frame.y, frame.y + frame.h] : [frame.y + frame.h], linesY, toleranceY) : null
  if (snapX) next[moving ? 'x' : 'w'] += snapX.delta
  if (snapY) next[moving ? 'y' : 'h'] += snapY.delta
  return { frame: clampFrame(next), guides: { x: snapX ? snapX.line : null, y: snapY ? snapY.line : null } }
}

/**
 * Xếp các phần thành lưới bảng: { widths: [%], rows: [{ height, cells: [{ item, colspan, rowspan, offset }] }] }.
 * Ô không có `item` là khoảng trống. Các phần bắt đầu lệch nhau chút ít vẫn chung một hàng, phần lệch nằm ở `offset`
 * (khoảng đệm trên), nên không sinh hàng vụn khi mở bằng Excel. Phần bị đè thì tự xuống dưới, không mất nội dung.
 */
export const layoutFreeGrid = (items, height) => {
  const placed = []
  items.map(item => ({ item, frame: clampFrame(item.frame) }))
    .sort((a, b) => a.frame.y - b.frame.y || a.frame.x - b.frame.x)
    .forEach(({ item, frame }) => placed.push({ item, frame: findFreeSpot(frame, placed.map(entry => entry.frame)) }))
  if (!placed.length) return { widths: [100], rows: [{ height: freeHeight({ height }, []), cells: [{ item: null, colspan: 1, rowspan: 1, offset: 0 }] }] }

  const lines = [0, 100, ...placed.flatMap(({ frame }) => [frame.x, frame.x + frame.w])]
    .sort((a, b) => a - b).filter((line, i, all) => i === 0 || line - all[i - 1] > EDGE)
  const lineIndex = value => lines.reduce((best, line, i) => (Math.abs(line - value) < Math.abs(lines[best] - value) ? i : best), 0)

  // Chỉ mở hàng mới khi đã có phần kết thúc phía trên.
  const byTop = [...placed].sort((a, b) => a.frame.y - b.frame.y)
  const starts = [0]
  byTop.forEach(({ frame }) => {
    const last = starts[starts.length - 1]
    if (placed.some(other => other.frame.y + other.frame.h > last && other.frame.y + other.frame.h <= frame.y)) starts.push(frame.y)
  })
  const total = freeHeight({ height }, placed.map(({ frame }) => frame))
  const cells = placed.map(({ item, frame }) => {
    const row = starts.reduce((found, start, i) => (start <= frame.y ? i : found), 0)
    const end = starts.filter(start => start < frame.y + frame.h).length
    return { item, row, rowspan: Math.max(1, end - row), from: lineIndex(frame.x), to: lineIndex(frame.x + frame.w), offset: frame.y - starts[row], frame }
  })

  const columnCount = lines.length - 1
  const rows = starts.map((start, r) => {
    const rowCells = []
    let gap = 0
    const flush = () => { if (gap) rowCells.push({ item: null, colspan: gap, rowspan: 1, offset: 0 }); gap = 0 }
    for (let c = 0; c < columnCount; c += 1) {
      const cell = cells.find(entry => r >= entry.row && r < entry.row + entry.rowspan && c >= entry.from && c < entry.to)
      if (!cell) { gap += 1; continue }
      flush()
      if (cell.row === r && cell.from === c) {
        rowCells.push({ item: cell.item, colspan: cell.to - cell.from, rowspan: cell.rowspan, offset: cell.offset, frame: cell.frame })
      }
    }
    flush()
    return { height: (starts[r + 1] ?? total) - start, cells: rowCells }
  })
  return { widths: lines.slice(1).map((line, i) => Math.round((line - lines[i]) * 100) / 100), rows }
}

/** Chiều cao ảnh trong khung: khung đã gồm khoảng đệm trên/dưới của phần đó. */
export const freeImageHeight = (item, height) => Math.max(1, height
  - (parseFloat(item.style?.paddingTop) || 0) - (parseFloat(item.style?.paddingBottom) || 0))

const lineBorder = content => /border-top:\s*([^;"']+)/i.exec(String(content || ''))?.[1]?.trim() || '1px solid #cbd5e1'

/** HTML in của khung tự do. `compileItem` là hàm dựng khối sẵn có của trình thiết kế. */
export const compileFreeBlock = (block, compileItem) => {
  const { widths, rows } = layoutFreeGrid(freeItems(block).filter(item => item.visible !== false), block.height)
  const base = 'border: none; padding: 0; vertical-align: top;'
  let html = '  <table class="pms-free-layout" style="width: 100%; table-layout: fixed; border: none; border-collapse: collapse; margin: 0; padding: 0;">\n'
  html += `    <colgroup>${widths.map(width => `<col style="width: ${width}%;">`).join('')}</colgroup>\n    <tbody>\n`
  rows.forEach(row => {
    html += `      <tr style="height: ${row.height}px; border: none;">\n`
    row.cells.forEach(({ item, colspan, rowspan, offset, frame }) => {
      const span = `${colspan > 1 ? ` colspan="${colspan}"` : ''}${rowspan > 1 ? ` rowspan="${rowspan}"` : ''}`
      if (!item) {
        html += `        <td${span} style="${base} font-size: 0; line-height: 0;"></td>\n`
        return
      }
      const top = offset ? ` padding-top: ${offset}px;` : ''
      if (item.type === 'divider') {
        // Kẻ bằng viền ô để Excel cũng có đường kẻ.
        html += offset
          ? `        <td${span} style="${base}${top}"><div style="border-top: ${lineBorder(item.content)}; height: 0; font-size: 0; line-height: 0;"></div></td>\n`
          : `        <td${span} style="${base} border-top: ${lineBorder(item.content)}; font-size: 0; line-height: 0;"></td>\n`
        return
      }
      const inner = {
        ...item,
        ...(item.type === 'shape' ? { height: frame.h } : {}),
        ...(item.type === 'image' ? { imageHeight: freeImageHeight(item, frame.h) } : {}),
        style: { ...item.style, width: '', height: '', marginTop: '0px', marginBottom: '0px', marginLeft: '0px', marginRight: '0px' },
      }
      html += `        <td${span} style="${base}${top}">\n${compileItem(inner)}        </td>\n`
    })
    html += '      </tr>\n'
  })
  return `${html}    </tbody>\n  </table>\n`
}
