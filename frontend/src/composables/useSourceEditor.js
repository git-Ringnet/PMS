import { computed, nextTick, ref } from 'vue'
import {
  SOURCE_ATTRIBUTE,
  appendSourceRow,
  canDeleteSourceRow,
  deleteSourceColumn,
  deleteSourceRow,
  insertSourceColumn,
  moveSourceColumn,
  parseSource,
  removeSourceElement,
  setSourceColumnField,
  setSourceColumnWidths,
  setSourceContent,
  setSourceStyles,
  sourceColumnField,
  tableGrid,
  tableOf,
} from '@/utils/report-designer-source'
import { dropIndexAt } from '@/utils/report-designer-direct-edit'
import { PX_PER_MM } from '@/utils/report-designer-page'

const UNIT = 'td, th, p, h1, h2, h3, h4, h5, h6, li, hr, img, div, section'
const TEXT_STYLES = ['font-size', 'font-weight', 'font-style', 'font-family', 'color', 'text-decoration-line', 'line-height', 'text-align']
// Những nét phải giữ khi thêm/bớt/chuyển cột, vì CSS của mẫu có thể tính theo thứ tự cột.
const KEPT_LOOK = ['text-align', 'vertical-align', 'color', 'background-color', 'font-size', 'font-weight', 'white-space', 'padding-left', 'padding-right']
const MIN_COLUMN_PX = 12
const NEW_COLUMN = 'Cột mới'
const toHex = color => {
  const parts = /rgba?\(([^)]+)\)/.exec(color)?.[1].split(',').map(Number)
  if (!parts || parts[3] === 0) return ''
  return `#${parts.slice(0, 3).map(part => Math.round(part).toString(16).padStart(2, '0')).join('')}`
}
const oneDecimal = value => Math.round(value * 10) / 10

/**
 * Chỉnh sửa trên khối gốc (HTML đang dùng của mẫu). Thông số đọc từ hình đang hiện trên trang;
 * mỗi thao tác chèn thay đổi vào đúng thẻ liên quan rồi gọi `commit` một lần (một bước hoàn tác).
 */
export const useSourceEditor = ({ canvas, zoom, commit, toast }) => {
  const block = ref(null)
  const index = ref(null)
  const scope = ref('part')
  const look = ref(null)
  const editing = ref(false)
  const version = ref(0) // tăng lên để dựng lại phần hiển thị từ HTML

  const rootOf = target => canvas()?.querySelector(`[data-source-block="${target?.id}"]`)
  const elementOf = i => rootOf(block.value)?.querySelector(`[${SOURCE_ATTRIBUTE}="${i}"]`) || null
  const indexOf = element => Number(element.getAttribute(SOURCE_ATTRIBUTE))

  /** Ô đang chọn nằm ở đâu trong bảng. */
  const cellInfo = computed(() => {
    if (!block.value || index.value === null) return null
    const html = block.value.html
    const node = parseSource(html)?.nodes[index.value]
    let cellNode = node
    while (cellNode && cellNode.tag !== 'td' && cellNode.tag !== 'th') cellNode = cellNode.parent
    if (!cellNode) return null
    const table = tableOf(html, cellNode.i)
    if (table === null) return null
    const grid = tableGrid(html, table)
    for (let row = 0; row < grid.rows.length; row += 1) {
      const cell = grid.rows[row].cells.find(item => item.node.i === cellNode.i)
      if (cell) return { table, grid, row, col: cell.col, cell, isHead: grid.rows[row].section === 'thead', isDetail: grid.rows[row].detail }
    }
    return null
  })

  const targets = computed(() => {
    if (!block.value || index.value === null) return []
    const info = cellInfo.value
    if (!info || scope.value === 'part') return [index.value]
    const cells = info.grid.rows.flatMap((row, r) => row.cells.map(cell => ({ ...cell, r })))
    if (scope.value === 'row') return cells.filter(cell => cell.r === info.row).map(cell => cell.node.i)
    if (scope.value === 'column') return cells.filter(cell => cell.colspan === 1 && cell.col === info.col).map(cell => cell.node.i)
    return cells.map(cell => cell.node.i)
  })

  const readLook = () => {
    const element = index.value === null ? null : elementOf(index.value)
    if (!element) { look.value = null; return }
    const style = getComputedStyle(element)
    // Chữ có thể nằm trong thẻ con có cỡ riêng: lấy theo chữ đầu tiên đang nhìn thấy.
    const walker = document.createTreeWalker(element, NodeFilter.SHOW_TEXT)
    let text = element
    while (walker.nextNode()) if (walker.currentNode.data.trim()) { text = walker.currentNode.parentElement; break }
    const textStyle = getComputedStyle(text)
    const info = cellInfo.value
    const cell = info ? elementOf(info.cell.node.i) : null
    look.value = {
      tag: element.tagName.toLowerCase(),
      kind: info ? (info.isHead ? 'head' : info.isDetail ? 'detail' : 'cell') : element.tagName === 'HR' ? 'line' : element.tagName === 'IMG' ? 'image' : 'text',
      fontSize: oneDecimal(parseFloat(textStyle.fontSize)),
      bold: Number(textStyle.fontWeight) >= 600,
      italic: textStyle.fontStyle === 'italic',
      underline: textStyle.textDecorationLine.includes('underline'),
      color: toHex(textStyle.color) || '#000000',
      background: toHex(style.backgroundColor),
      align: ({ start: 'left', end: 'right', '-webkit-center': 'center', '-webkit-right': 'right', '-webkit-left': 'left' })[style.textAlign] || style.textAlign,
      valign: style.verticalAlign,
      paddingX: oneDecimal(parseFloat(style.paddingLeft) || 0),
      paddingY: oneDecimal(parseFloat(style.paddingTop) || 0),
      columnMm: cell && info.cell.colspan === 1 ? oneDecimal(cell.getBoundingClientRect().width / zoom() / PX_PER_MM) : null,
    }
  }

  const clear = () => { block.value = null; index.value = null; look.value = null; scope.value = 'part'; editing.value = false }
  const select = (target, i) => {
    if (block.value?.id !== target.id || index.value !== i) scope.value = 'part'
    block.value = target
    index.value = i
    readLook()
  }
  const pick = (target, event) => {
    const element = event.target.closest?.(`[${SOURCE_ATTRIBUTE}]`)
    if (!element) return false
    let unit = element.closest(UNIT) || element
    if (!unit.hasAttribute(SOURCE_ATTRIBUTE)) unit = element
    select(target, indexOf(unit))
    return true
  }
  const setScope = value => { scope.value = value }

  const write = async (html, done = true) => {
    if (html === block.value.html) return
    block.value.html = html
    await nextTick()
    readLook()
    if (done) commit()
  }
  const locked = () => {
    if (!block.value?.locked) return false
    toast('Khối đang khóa. Bấm Mở khóa để sửa.')
    return true
  }

  // Ghi thử lên màn hình để biết CSS của mẫu có chặn không; chỉ thêm !important khi cần.
  const force = (element, name, value) => {
    element.style.setProperty(name, value)
    const plain = getComputedStyle(element).getPropertyValue(name)
    element.style.setProperty(name, value, 'important')
    return getComputedStyle(element).getPropertyValue(name) === plain ? value : `${value} !important`
  }
  const styleChanges = (indexes, styles) => {
    const changes = new Map()
    const add = (element, name, value) => {
      const i = indexOf(element)
      changes.set(i, { ...(changes.get(i) || {}), [name]: value })
    }
    indexes.forEach(i => {
      const element = elementOf(i)
      if (!element) return
      Object.entries(styles).forEach(([name, value]) => {
        if (value === '') { add(element, name, ''); return }
        add(element, name, force(element, name, value))
        if (!TEXT_STYLES.includes(name)) return
        const wanted = getComputedStyle(element).getPropertyValue(name)
        element.querySelectorAll(`[${SOURCE_ATTRIBUTE}]`).forEach(child => {
          if (getComputedStyle(child).getPropertyValue(name) === wanted) return
          // Gạch chân không kế thừa nhưng vẫn vẽ xuyên thẻ con, chỉ phải tắt ở thẻ con khi bỏ gạch chân.
          if (name === 'text-decoration-line' && value !== 'none') return
          add(child, name, force(child, name, value))
        })
      })
    })
    return changes
  }
  const setStyle = styles => {
    if (!look.value || locked()) return
    return write(setSourceStyles(block.value.html, styleChanges(targets.value, styles)))
  }
  const setPadding = (axis, px) => {
    const value = `${Math.max(0, Number(px) || 0)}px`
    return setStyle(axis === 'x' ? { 'padding-left': value, 'padding-right': value } : { 'padding-top': value, 'padding-bottom': value })
  }

  // ---------------------------------------------------------------- Sửa chữ
  const editText = (target, i) => {
    if (target.locked) return
    select(target, i)
    const element = elementOf(i)
    if (!element || ['HR', 'IMG', 'TABLE'].includes(element.tagName) || element.querySelector('table')) return
    const node = parseSource(target.html).nodes[i]
    element.innerHTML = target.html.slice(node.open, node.close) // hiện tên trường thật, không phải dữ liệu mẫu
    const before = element.innerHTML
    element.contentEditable = 'true'
    editing.value = true
    element.focus()
    const range = document.createRange()
    range.selectNodeContents(element)
    getSelection().removeAllRanges()
    getSelection().addRange(range)
    let finished = false
    let next = null // điểm bấm chuột kết thúc việc sửa
    const onPointer = event => { if (!element.contains(event.target)) next = { clientX: event.clientX, clientY: event.clientY } }
    document.addEventListener('pointerdown', onPointer, true)
    const finish = async accept => {
      if (finished) return
      finished = true
      element.removeEventListener('keydown', onKey)
      document.removeEventListener('pointerdown', onPointer, true)
      element.contentEditable = 'false'
      editing.value = false
      const inner = element.innerHTML
      version.value += 1
      if (accept && inner !== before) await write(setSourceContent(target.html, i, inner))
      else { await nextTick(); readLook() }
      // Trang vừa dựng lại giữa lúc nhấn và nhả chuột nên trình duyệt bỏ mất cú bấm: chọn giúp phần vừa bấm vào.
      const chosen = next && document.elementFromPoint(next.clientX, next.clientY)
      if (chosen?.closest('.source-view')) chosen.dispatchEvent(new MouseEvent('click', { bubbles: true, ...next }))
    }
    const onKey = event => {
      event.stopPropagation()
      if (event.key === 'Escape') { event.preventDefault(); finish(false) }
      if (event.key === 'Enter') {
        event.preventDefault()
        if (event.shiftKey) document.execCommand('insertLineBreak')
        else finish(true)
      }
    }
    element.addEventListener('keydown', onKey)
    element.addEventListener('blur', () => finish(true), { once: true })
  }
  const clearContent = () => {
    if (!block.value || index.value === null || locked()) return
    const node = parseSource(block.value.html).nodes[index.value]
    if (['td', 'th'].includes(node.tag)) return write(setSourceContent(block.value.html, index.value, ''))
    const html = removeSourceElement(block.value.html, index.value)
    index.value = null
    return write(html)
  }

  // ---------------------------------------------------------------- Cột và hàng
  const columnRects = (target, table) => {
    const grid = tableGrid(target.html, table)
    const root = rootOf(target)
    return Array.from({ length: grid.columns }, (_, col) => {
      const cell = grid.rows.map((row, r) => grid.at(r, col)).find(item => item?.colspan === 1)
      return cell ? root?.querySelector(`[${SOURCE_ATTRIBUTE}="${cell.node.i}"]`)?.getBoundingClientRect() || null : null
    })
  }
  const columnWidths = (target, table) => {
    const rects = columnRects(target, table)
    return rects.every(Boolean) ? rects.map(rect => rect.width / zoom()) : null
  }
  const asPercents = (widths, columns = widths.map((_, i) => i)) => {
    const total = widths.reduce((sum, width) => sum + width, 0)
    return new Map(columns.map(col => [col, `${Math.round((widths[col] / total) * 10000) / 100}%`]))
  }
  // Đặt độ rộng rồi đo lại; trình duyệt chia khác ý muốn thì ghi rõ độ rộng của mọi cột.
  const settleWidths = async (table, wanted) => {
    const actual = columnWidths(block.value, table)
    if (!actual || !wanted || actual.length !== wanted.length) return
    const total = actual.reduce((sum, width) => sum + width, 0)
    const wantedTotal = wanted.reduce((sum, width) => sum + width, 0)
    if (actual.every((width, col) => Math.abs(width - (wanted[col] / wantedTotal) * total) <= 1.5)) return
    await write(setSourceColumnWidths(block.value.html, table, asPercents(wanted)), false)
  }
  const resizeColumn = async (target, table, col, deltaPx) => {
    const widths = columnWidths(target, table)
    if (!widths || col >= widths.length - 1) return
    const delta = Math.max(MIN_COLUMN_PX - widths[col], Math.min(widths[col + 1] - MIN_COLUMN_PX, deltaPx))
    widths[col] += delta
    widths[col + 1] -= delta
    block.value = target
    await write(setSourceColumnWidths(target.html, table, asPercents(widths, [col, col + 1])), false)
    await settleWidths(table, widths)
    commit()
  }
  const setColumnMm = mm => {
    const info = cellInfo.value
    if (!info || locked()) return
    const widths = columnWidths(block.value, info.table)
    if (!widths) return
    const wanted = Number(mm) * PX_PER_MM
    if (!(wanted > 0)) return
    // Cột cuối thì lấy chỗ của cột bên trái.
    return info.col < widths.length - 1
      ? resizeColumn(block.value, info.table, info.col, wanted - widths[info.col])
      : resizeColumn(block.value, info.table, info.col - 1, widths[info.col] - wanted)
  }
  const equalize = async (target, table) => {
    block.value = target
    if (locked()) return
    const count = tableGrid(target.html, table).columns
    await write(setSourceColumnWidths(target.html, table, asPercents(Array(count).fill(1))), false)
    commit()
  }

  const isTooWide = table => {
    const element = elementOf(table)
    const page = element?.closest('.source-view')
    return Boolean(page) && element.getBoundingClientRect().right > page.getBoundingClientRect().right + 1
  }
  // Dồn mọi cột vào khổ giấy: chia lại theo tỷ lệ đang có và cho chữ dài xuống dòng.
  const squeeze = async (table, widths) => {
    await write(setSourceStyles(block.value.html, styleChanges([table], { width: '100%', 'overflow-wrap': 'anywhere' })), false)
    await write(setSourceColumnWidths(block.value.html, table, asPercents(widths)), false)
    if (!isTooWide(table)) return
    const { rows } = tableGrid(block.value.html, table)
    const cells = rows.flatMap(row => row.cells.map(cell => cell.node.i)).filter(i => elementOf(i) && getComputedStyle(elementOf(i)).whiteSpace === 'nowrap')
    await write(setSourceStyles(block.value.html, styleChanges(cells, { 'white-space': 'normal' })), false)
  }
  const fitPage = async (target, table) => {
    block.value = target
    if (locked()) return
    const widths = columnWidths(target, table)
    if (!widths) return
    await squeeze(table, widths)
    commit()
  }

  // ---------------------------------------------------------------- Trường dữ liệu của cột
  const columnField = computed(() => (cellInfo.value && cellInfo.value.cell.colspan === 1 && (cellInfo.value.isHead || cellInfo.value.isDetail)
    ? sourceColumnField(block.value.html, cellInfo.value.table, cellInfo.value.col) : null))
  /** `label` thay cho tiêu đề "Cột mới" chưa đặt tên. */
  const setColumnField = (field, format = '', label = '') => {
    const info = cellInfo.value
    if (!columnField.value || locked()) return
    if (!columnField.value.editable) { toast('Ô này ghép nhiều trường, hãy nhấp đúp vào ô để sửa'); return }
    let html = setSourceColumnField(block.value.html, info.table, info.col, field, format)
    const grid = tableGrid(html, info.table)
    const head = grid.head >= 0 ? grid.at(grid.head, info.col) : null
    if (label && head && html.slice(head.node.open, head.node.close).trim() === NEW_COLUMN) html = setSourceContent(html, head.node.i, label)
    return write(html)
  }
  /** Bấm một trường ở danh sách bên trái: gắn cho cột đang chọn, hoặc nối vào đoạn chữ đang chọn. */
  const insertField = (field, format = '') => {
    if (index.value === null) { toast('Hãy bấm chọn ô hoặc đoạn chữ trên trang trước'); return }
    if (columnField.value && /^(row|item)\./.test(field)) return setColumnField(field, format, field.replace(/^\w+\./, ''))
    if (locked()) return
    return appendField(block.value, field)
  }

  // Chạy một thao tác đổi cột, sau đó trả lại đúng nét của từng ô. `from(col)`: cột mới lấy nét từ cột cũ nào.
  const changeColumns = async (target, table, html, from, wanted) => {
    if (html === null) { toast('Bảng có ô gộp vắt qua chỗ này nên không chuyển cột được'); return false }
    const root = rootOf(target)
    const grid = tableGrid(target.html, table)
    const looks = grid.rows.map((row, r) => Array.from({ length: grid.columns }, (_, col) => {
      const cell = grid.at(r, col)
      const element = cell && root?.querySelector(`[${SOURCE_ATTRIBUTE}="${cell.node.i}"]`)
      if (!element) return null
      const style = getComputedStyle(element)
      return Object.fromEntries(KEPT_LOOK.map(name => [name, style.getPropertyValue(name)]))
    }))
    block.value = target
    index.value = null
    await write(html, false)
    const changes = new Map()
    tableGrid(html, table).rows.forEach((row, r) => row.cells.forEach(cell => {
      const kept = looks[r]?.[from(cell.col)]
      const element = kept && elementOf(cell.node.i)
      if (!element) return
      const style = getComputedStyle(element)
      const different = KEPT_LOOK.filter(name => style.getPropertyValue(name) !== kept[name])
      if (different.length) changes.set(cell.node.i, Object.fromEntries(different.map(name => [name, force(element, name, kept[name])])))
    }))
    if (changes.size) await write(setSourceStyles(html, changes), false)
    await settleWidths(table, wanted)
    if (wanted && isTooWide(table)) await squeeze(table, wanted)
    commit()
    return true
  }
  const insertColumn = async (target, table, at, content = {}) => {
    if (target.locked) return
    const widths = columnWidths(target, table)
    const total = widths?.reduce((sum, width) => sum + width, 0)
    const share = widths ? Math.min(total * 0.1, total / (widths.length + 1)) : 0
    const wanted = widths && [...widths.slice(0, at), share, ...widths.slice(at)].map((width, col) => (col === at ? share : width * (1 - share / total)))
    const html = insertSourceColumn(target.html, table, at, { header: NEW_COLUMN, ...content })
    if (await changeColumns(target, table, html, col => (col < at ? col : col === at ? Math.max(0, at - 1) : col - 1), wanted)) {
      const grid = tableGrid(target.html, table)
      const cell = grid.at(Math.max(0, grid.head), at)
      if (cell) select(target, cell.node.i)
    }
  }
  const deleteColumn = async (target, table, col) => {
    if (target.locked) return
    const widths = columnWidths(target, table)
    const done = await changeColumns(target, table, deleteSourceColumn(target.html, table, col), next => (next < col ? next : next + 1), widths && widths.filter((_, i) => i !== col))
    if (!done) return
    // Chọn cột kế bên để bấm xóa tiếp không trúng cả bảng.
    const grid = tableGrid(target.html, table)
    const cell = grid.at(Math.max(0, grid.head), Math.min(col, grid.columns - 1))
    if (cell) select(target, cell.node.i)
  }
  const moveColumn = (target, table, from, to) => {
    if (target.locked) return
    const order = Array.from({ length: tableGrid(target.html, table).columns }, (_, i) => i)
    const [moved] = order.splice(from, 1)
    order.splice(to, 0, moved)
    const widths = columnWidths(target, table)
    return changeColumns(target, table, moveSourceColumn(target.html, table, from, to), col => order[col], widths && order.map(col => widths[col]))
  }
  const appendRow = (target, table) => { block.value = target; index.value = null; return write(appendSourceRow(target.html, table)) }
  const deleteRow = (target, table, row) => { block.value = target; index.value = null; return write(deleteSourceRow(target.html, table, row)) }

  /** Xóa sẽ trúng phần nào của khối: cột, hàng, chữ trong ô, một phần; 'block' là cả khối. */
  const deleteKind = target => {
    if (block.value?.id !== target?.id || index.value === null) return 'block'
    const info = cellInfo.value
    if (!info) return index.value === 0 ? 'block' : 'part'
    if (scope.value === 'table') return 'block'
    if (scope.value === 'row') return 'row'
    return info.cell.colspan === 1 && info.grid.columns > 1 && (info.isHead || info.isDetail || scope.value === 'column') ? 'column' : 'text'
  }
  const deletePart = target => {
    const kind = deleteKind(target)
    if (kind === 'block' || locked()) return
    const info = cellInfo.value
    if (kind === 'column') return deleteColumn(target, info.table, info.col)
    if (kind !== 'row') return clearContent()
    if (canDeleteSourceRow(target.html, info.table, info.row)) return deleteRow(target, info.table, info.row)
    toast('Hàng dữ liệu và hàng tiêu đề cột không xóa được')
  }

  /** Menu chuột phải của phần đang chọn. */
  const menuItems = target => {
    const info = cellInfo.value
    const items = [{ label: 'Sửa chữ', disabled: target.locked, action: () => editText(target, index.value) }]
    if (info) {
      const { table, row, col, grid } = info
      const last = col + info.cell.colspan
      items.push(
        { label: 'Xóa chữ trong ô', disabled: target.locked, action: clearContent },
        { separator: true },
        { label: 'Chèn cột bên trái', disabled: target.locked, action: () => insertColumn(target, table, col) },
        { label: 'Chèn cột bên phải', disabled: target.locked, action: () => insertColumn(target, table, last) },
        { label: 'Chuyển cột sang trái', disabled: target.locked || col === 0 || info.cell.colspan > 1, action: () => moveColumn(target, table, col, col - 1) },
        { label: 'Chuyển cột sang phải', disabled: target.locked || last >= grid.columns || info.cell.colspan > 1, action: () => moveColumn(target, table, col, col + 1) },
        { label: 'Xóa cột', danger: true, disabled: target.locked || grid.columns <= 1 || info.cell.colspan > 1, action: () => deleteColumn(target, table, col) },
        { label: 'Chia đều độ rộng cột', disabled: target.locked, action: () => equalize(target, table) },
        { label: 'Vừa khổ giấy (tổng 100%)', disabled: target.locked, action: () => fitPage(target, table) },
        { separator: true },
        { label: 'Thêm hàng ở cuối bảng', disabled: target.locked, action: () => appendRow(target, table) },
        { label: 'Xóa hàng', danger: true, disabled: target.locked || !canDeleteSourceRow(target.html, table, row), action: () => deleteRow(target, table, row) },
      )
    } else {
      items.push({ label: 'Xóa phần này', danger: true, disabled: target.locked, action: clearContent })
    }
    return items
  }

  /** Thả trường dữ liệu: vào bảng lặp thì thành cột mới, vào chỗ khác thì nối vào cuối phần chữ đó. */
  const dropField = (target, event, field) => {
    if (target.locked || !pick(target, event)) return
    const info = cellInfo.value
    if (info && /^(row|item)\./.test(field) && info.grid.rows.some(row => row.detail)) {
      const rects = columnRects(target, info.table)
      if (rects.every(Boolean)) return insertColumn(target, info.table, dropIndexAt(rects, event.clientX), { header: field.replace(/^\w+\./, ''), value: field })
    }
    return appendField(target, field)
  }
  const appendField = (target, field) => {
    const node = parseSource(target.html).nodes[index.value]
    if (node.open === node.end) return
    const inner = target.html.slice(node.open, node.close)
    return write(setSourceContent(target.html, index.value, `${inner.trimEnd()}${inner.trim() ? ' ' : ''}{{${field}}}`))
  }

  return {
    block, index, scope, look, editing, version, targets, cellInfo,
    select, pick, clear, setScope, setStyle, setPadding, readLook, editText, clearContent,
    columnRects, columnWidths, resizeColumn, setColumnMm, insertColumn, deleteColumn, moveColumn, appendRow, fitPage, deleteKind, deletePart, columnField, setColumnField, insertField, menuItems, dropField,
  }
}
