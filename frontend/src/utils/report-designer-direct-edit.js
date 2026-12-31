// Tính toán cho thao tác trực tiếp trên trang của trình thiết kế báo cáo: kéo độ rộng cột, chèn/xóa cột và hàng.
// Hàm thuần, chỉ sửa `block` được truyền vào; không đụng tới phần dựng HTML nên mẫu chưa chỉnh giữ nguyên.

export const MIN_COLUMN_PERCENT = 1

const cellSpan = (cell, key = 'colspan') => Math.max(1, Number(cell?.[key]) || 1)
const round2 = value => Math.round(value * 100) / 100
const rowSpanTotal = cells => (cells || []).reduce((sum, cell) => sum + cellSpan(cell), 0)

export const parsePercent = width => {
  const match = /^\s*(\d+(?:\.\d+)?)\s*%\s*$/.exec(String(width ?? ''))
  return match ? Number(match[1]) : null
}

const isShown = column => column?.visible !== false

/** Cột kế tiếp có in ra; -1 nếu không có. Cột đang ẩn không tham gia chia độ rộng. */
export const nextShownColumn = (columns, index) => {
  for (let i = index + 1; i < (columns || []).length; i += 1) if (isShown(columns[i])) return i
  return -1
}

/**
 * Độ rộng % của từng cột. Mọi cột đang in đã đặt % thì giữ đúng số đang có; còn cột "auto"/px thì
 * quy đổi cả bảng theo độ rộng đo được trên trang (`measured`, cùng thứ tự với columns).
 */
export const columnPercents = (columns, measured = []) => {
  const current = columns.map(column => parsePercent(column.width))
  if (columns.every((column, i) => !isShown(column) || current[i] > 0)) return current
  const total = columns.reduce((sum, column, i) => sum + (isShown(column) ? Number(measured[i]) || 0 : 0), 0)
  if (!total) {
    const count = columns.filter(isShown).length || 1
    return columns.map((column, i) => (isShown(column) ? round2(100 / count) : current[i]))
  }
  return columns.map((column, i) => (isShown(column) ? round2(((Number(measured[i]) || 0) / total) * 100) : current[i]))
}

/**
 * Chuyển `delta` % từ cột phải sang cột trái; tổng hai cột không đổi nên bảng không tràn trang.
 * minLeft/minRight: mức hẹp nhất khi in (từ dài nhất của tiêu đề). Cột đang hẹp hơn mức đó thì giữ mức đang có.
 */
export const tradePercent = (left, right, delta, minLeft = MIN_COLUMN_PERCENT, minRight = MIN_COLUMN_PERCENT) => {
  const total = left + right
  const low = Math.min(left, minLeft)
  const high = total - Math.min(right, minRight)
  const nextLeft = round2(Math.min(high, Math.max(low, Math.round((left + delta) * 10) / 10)))
  return [nextLeft, round2(total - nextLeft)]
}

export const applyColumnPercents = (columns, percents) => {
  columns.forEach((column, i) => {
    if (percents[i] !== null && percents[i] !== undefined) column.width = `${percents[i]}%`
  })
}

/** Chia sao cho tổng đúng 100%, phần lẻ do làm tròn dồn vào cột cuối. */
const distribute = (columns, weights) => {
  const shown = columns.map((column, i) => i).filter(i => isShown(columns[i]))
  const total = shown.reduce((sum, i) => sum + weights[i], 0)
  if (!shown.length || !total) return
  let used = 0
  shown.forEach((columnIndex, order) => {
    const value = order === shown.length - 1 ? round2(100 - used) : round2((weights[columnIndex] / total) * 100)
    used += value
    columns[columnIndex].width = `${value}%`
  })
}

export const equalizeColumns = columns => distribute(columns, columns.map(() => 1))

export const fitColumns = (columns, measured) => distribute(columns, columnPercents(columns, measured))

// Nhường chỗ cho cột mới theo tỉ lệ các cột đang có.
const makeRoomForColumn = (columns, column) => {
  const percents = columns.map(item => parsePercent(item.width))
  const used = percents.filter(value => value !== null)
  if (!used.length || parsePercent(column.width) !== null) return
  const total = used.reduce((sum, value) => sum + value, 0)
  const share = total / (used.length + 1)
  columns.forEach((item, i) => {
    if (percents[i] !== null) item.width = `${round2(percents[i] * ((total - share) / total))}%`
  })
  column.width = `${round2(share)}%`
}

// Chèn một ô vào hàng: rơi giữa ô gộp thì nới ô gộp, rơi đúng ranh giới thì thêm ô trống.
const insertRowSlot = (cells, index, createCell) => {
  let cursor = 0
  for (let i = 0; i < cells.length; i += 1) {
    if (cursor === index) {
      cells.splice(i, 0, createCell())
      return
    }
    const span = cellSpan(cells[i])
    if (index < cursor + span) {
      cells[i].colspan = span + 1
      return
    }
    cursor += span
  }
  cells.push(createCell())
}

let cellSequence = 0
const blankCell = (column, withColumnId) => ({
  id: `custom_cell_${Date.now()}_${++cellSequence}`,
  type: 'text', content: '', binding: '', aggregateField: '', colspan: 1,
  align: column?.align || 'left', format: '', className: '', backgroundColor: '',
  color: '', borderColor: '', fontSize: '', fontWeight: '',
  ...(withColumnId ? { columnId: column?.id || '' } : {})
})

/** Chèn cột vào giữa bảng lặp, kéo theo hàng đánh số, hàng tùy chỉnh và tiêu đề nhóm. */
export const insertTableColumn = (block, column, index) => {
  const columns = block.columns
  const oldCount = columns.length
  makeRoomForColumn(columns, column)
  columns.splice(index, 0, column)

  const top = block.topHeader
  if (Array.isArray(top) && top.length && rowSpanTotal(top) === oldCount) {
    const numbered = top.every((cell, i) => cellSpan(cell) === 1 && String(cell.content) === String(i + 1))
    insertRowSlot(top, index, () => ({ id: `top_header_${Date.now()}_${++cellSequence}`, columnId: column.id, content: '', align: 'center' }))
    if (numbered) top.forEach((cell, i) => { cell.content = String(i + 1) })
  }
  ;(block.customRows || []).forEach(row => {
    if (Array.isArray(row.cells) && row.cells.length && rowSpanTotal(row.cells) === oldCount) {
      insertRowSlot(row.cells, index, () => blankCell(column, true))
    }
  })
  ;(block.groups || []).forEach(group => {
    const cells = group.headerCells
    // Ô tự gộp dàn theo số cột lúc in nên không cần chèn.
    if (!Array.isArray(cells) || !cells.length || cells.some(cell => cell?.autoColspan) || rowSpanTotal(cells) !== oldCount) return
    insertRowSlot(cells, index, () => blankCell(column, false))
  })
}

// ---- Bảng tự nhập: mỗi hàng luôn có đủ ô theo số cột, ô bị ô gộp che vẫn nằm trong dữ liệu ----

const staticAnchors = block => block.rows.flatMap((row, r) => row.cells.map((cell, c) => ({
  cell, r, c, rows: cellSpan(cell, 'rowspan'), cols: cellSpan(cell)
}))).filter(item => item.rows > 1 || item.cols > 1)

export const insertStaticColumn = (block, index, createCell) => {
  staticAnchors(block).forEach(item => { if (item.c < index && index < item.c + item.cols) item.cell.colspan = item.cols + 1 })
  const column = { width: 'auto' }
  makeRoomForColumn(block.columns, column)
  block.columns.splice(index, 0, column)
  block.rows.forEach(row => row.cells.splice(index, 0, createCell()))
}

export const insertStaticRow = (block, index, createRow) => {
  staticAnchors(block).forEach(item => { if (item.r < index && index < item.r + item.rows) item.cell.rowspan = item.rows + 1 })
  block.rows.splice(index, 0, createRow())
}

export const removeStaticColumn = (block, index) => {
  staticAnchors(block).forEach(item => {
    if (item.cols === 1 || index < item.c || index >= item.c + item.cols) return
    if (index === item.c) {
      // Xóa cột chứa ô gộp: chuyển nội dung và phần gộp còn lại sang ô bên phải.
      Object.assign(block.rows[item.r].cells[item.c + 1], item.cell, { colspan: item.cols - 1 })
    } else item.cell.colspan = item.cols - 1
  })
  const percents = block.columns.map(column => parsePercent(column.width))
  const [removed] = percents.splice(index, 1)
  block.columns.splice(index, 1)
  const rest = percents.reduce((sum, value) => sum + (value || 0), 0)
  if (removed && rest && percents.every(value => value !== null)) {
    applyColumnPercents(block.columns, percents.map(value => round2(value * ((rest + removed) / rest))))
  }
  block.rows.forEach(row => row.cells.splice(index, 1))
}

export const removeStaticRow = (block, index) => {
  staticAnchors(block).forEach(item => {
    if (item.rows === 1 || index < item.r || index >= item.r + item.rows) return
    if (index === item.r) Object.assign(block.rows[item.r + 1].cells[item.c], item.cell, { rowspan: item.rows - 1 })
    else item.cell.rowspan = item.rows - 1
  })
  block.rows.splice(index, 1)
}

// ---- Kích thước khối ----

/** Hướng kéo được của từng loại khối: e = cạnh phải (độ rộng), s = cạnh dưới (chiều cao), se = góc ảnh. */
export const blockResizeAxes = block => {
  if (!block || block.locked || block.isNew) return []
  return {
    text: ['e', 's'], divider: ['e'], shape: ['e', 's'], spacer: ['s'], image: ['e', 'se'],
    table: ['e'], 'static-table': ['e'], columns: ['e'], 'page-break': []
  }[block.type] || []
}

export const widthPercent = (px, parentPx) => {
  const value = Math.round((px / parentPx) * 1000) / 10
  return value >= 99 ? 100 : Math.max(5, value)
}

/** Vị trí chèn (0..n) theo tọa độ X của chuột; rects = [{ left, right }] của các cột. */
export const dropIndexAt = (rects, x) => {
  const index = rects.findIndex(rect => x < (rect.left + rect.right) / 2)
  return index === -1 ? rects.length : index
}

/** Cột nằm dưới chuột (kẹp trong biên bảng). */
export const columnIndexAt = (rects, x) => {
  const index = rects.findIndex(rect => x < rect.right)
  return index === -1 ? rects.length - 1 : index
}
