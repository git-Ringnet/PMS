// Đổi vị trí cột của bảng lặp trong trình thiết kế báo cáo.
// Cột đổi chỗ thì các hàng phụ thuộc vị trí cột (hàng đánh số cột, hàng tùy chỉnh
// như "Tổng", ô tiêu đề nhóm) cũng đổi theo để không bị lệch.

const cellSpan = cell => Math.max(1, Number(cell?.colspan) || 1)

// Trải các ô của một hàng ra từng vị trí cột: slots[i] = ô đang phủ cột i (null nếu trống).
const expandRowSlots = (cells, columnCount) => {
  const slots = []
  cells.forEach(cell => {
    for (let i = 0; i < cellSpan(cell); i += 1) slots.push(cell)
  })
  while (slots.length < columnCount) slots.push(null)
  return slots
}

// Trả về mảng ô mới sau khi chuyển cột from -> to, hoặc null nếu hàng có ô gộp
// bị cắt ngang (không thể tự sắp xếp mà giữ nguyên ô gộp).
const reorderRowCells = (cells, columnCount, from, to, columns, createBlankCell) => {
  if (!Array.isArray(cells) || !cells.length) return cells
  // Ô "Tự gộp theo số cột đang hiển thị" tự dàn lúc xuất báo cáo, không phụ thuộc vị trí cột.
  if (cells.some(cell => cell?.autoColspan)) return cells
  const slots = expandRowSlots(cells, columnCount)
  const maxIndex = Math.max(from, to)
  if (maxIndex >= slots.length) return cells
  const [moved] = slots.splice(from, 1)
  slots.splice(to, 0, moved)

  const next = []
  let index = 0
  while (index < slots.length) {
    const cell = slots[index]
    let span = 1
    while (index + span < slots.length && slots[index + span] === cell && cell !== null) span += 1
    if (cell === null) {
      next.push({ cell: null, start: index, span: 1 })
    } else {
      if (next.some(item => item.cell === cell)) return null
      next.push({ cell, start: index, span })
    }
    index += span
  }

  while (next.length && next[next.length - 1].cell === null) next.pop()

  return next.map(({ cell, start, span }) => {
    if (cell === null) return createBlankCell(columns[start])
    if (cellSpan(cell) !== span) cell.colspan = span
    if ('columnId' in cell) {
      const coveredIds = columns.slice(start, start + span).map(column => column?.id)
      if (!coveredIds.includes(cell.columnId)) cell.columnId = columns[start]?.id || ''
    }
    return cell
  })
}

const blankCell = (column, withColumnId) => {
  const cell = {
    id: `custom_cell_${Date.now()}_${Math.random().toString(36).slice(2, 7)}`,
    type: 'text',
    content: '',
    binding: '',
    aggregateField: '',
    colspan: 1,
    align: column?.align || 'left',
    format: '',
    className: '',
    backgroundColor: '',
    color: '',
    borderColor: '',
    fontSize: '',
    fontWeight: ''
  }
  if (withColumnId) cell.columnId = column?.id || ''
  return cell
}

/**
 * Chuyển cột ở vị trí `from` sang vị trí `to` (sửa trực tiếp `block`).
 * @returns {{ moved: boolean, skippedRows: string[] }} skippedRows: tên các hàng có ô gộp
 *   bị cắt ngang nên giữ nguyên, người dùng cần kiểm tra lại.
 */
export const moveTableColumn = (block, from, to) => {
  const columns = Array.isArray(block?.columns) ? block.columns : []
  if (from === to || from < 0 || to < 0 || from >= columns.length || to >= columns.length) {
    return { moved: false, skippedRows: [] }
  }

  const [column] = columns.splice(from, 1)
  columns.splice(to, 0, column)

  const skippedRows = []

  if (Array.isArray(block.topHeader) && block.topHeader.length) {
    const reordered = reorderRowCells(block.topHeader, columns.length, from, to, columns, col => ({
      id: `top_header_${Date.now()}`,
      columnId: col?.id || '',
      content: '',
      align: 'center'
    }))
    if (reordered) block.topHeader.splice(0, block.topHeader.length, ...reordered)
    else skippedRows.push('Hàng đánh số cột')
  }

  ;(Array.isArray(block.customRows) ? block.customRows : []).forEach((row, rowIndex) => {
    const reordered = reorderRowCells(row.cells, columns.length, from, to, columns, col => blankCell(col, true))
    if (reordered) row.cells = reordered
    else skippedRows.push(`Hàng tùy chỉnh ${rowIndex + 1}`)
  })

  ;(Array.isArray(block.groups) ? block.groups : []).forEach((group, groupIndex) => {
    if (!Array.isArray(group.headerCells) || !group.headerCells.length) return
    const reordered = reorderRowCells(group.headerCells, columns.length, from, to, columns, col => blankCell(col, false))
    if (reordered) group.headerCells = reordered
    else skippedRows.push(`Tiêu đề nhóm cấp ${groupIndex + 1}`)
  })

  return { moved: true, skippedRows }
}

const parsePercent = width => {
  const match = /^\s*(\d+(?:\.\d+)?)\s*%\s*$/.exec(String(width ?? ''))
  return match ? Number(match[1]) : null
}

const roundWidth = value => `${Math.round(value * 100) / 100}%`

/**
 * Thêm cột vào cuối bảng lặp (sửa trực tiếp `block`).
 * - Các cột đang đặt độ rộng % được thu nhỏ theo tỉ lệ để nhường chỗ cho cột mới,
 *   tránh cột mới "auto" bị co về 0 khi tổng % đã đủ 100%.
 * - Hàng tùy chỉnh (Tổng...) đang phủ đủ số cột được thêm một ô trống cho cột mới;
 *   tiêu đề nhóm (không tự gộp) đang phủ đủ số cột thì ô cuối được nới thêm 1 cột.
 */
export const appendTableColumn = (block, column) => {
  block.columns = Array.isArray(block.columns) ? block.columns : []
  const columns = block.columns
  const oldCount = columns.length

  const percentColumns = columns.filter(col => parsePercent(col.width) !== null)
  if (percentColumns.length && parsePercent(column.width) === null) {
    const total = percentColumns.reduce((sum, col) => sum + parsePercent(col.width), 0)
    const newWidth = total / (percentColumns.length + 1)
    const factor = (total - newWidth) / total
    percentColumns.forEach(col => { col.width = roundWidth(parsePercent(col.width) * factor) })
    column.width = roundWidth(newWidth)
  }

  columns.push(column)

  const rowSpan = cells => (cells || []).reduce((sum, cell) => sum + cellSpan(cell), 0)

  ;(Array.isArray(block.customRows) ? block.customRows : []).forEach(row => {
    if (!Array.isArray(row.cells) || !row.cells.length || rowSpan(row.cells) !== oldCount) return
    row.cells.push(blankCell(column, true))
  })

  ;(Array.isArray(block.groups) ? block.groups : []).forEach(group => {
    const cells = group.headerCells
    if (!Array.isArray(cells) || !cells.length || cells.some(cell => cell?.autoColspan)) return
    if (rowSpan(cells) !== oldCount) return
    const last = cells[cells.length - 1]
    last.colspan = cellSpan(last) + 1
  })

  return column
}
