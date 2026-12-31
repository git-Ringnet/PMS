// Sửa thẳng trên HTML đang dùng của mẫu báo cáo.
// Mỗi thao tác chỉ thay đúng đoạn ký tự liên quan; phần còn lại (điều kiện, kiểu số cho Excel, dòng tổng...) giữ nguyên từng ký tự.
// Hàm thuần: nhận HTML, trả về HTML mới. Phần tử được gọi tên bằng số thứ tự của thẻ mở.

const VOID_TAG = /^(?:br|hr|img|col|input|meta|link|wbr)$/
const TAG = /<!--[\s\S]*?-->|<(style|script)\b[^>]*>[\s\S]*?<\/\1>|<\/([a-z][\w-]*)\s*>|<([a-z][\w-]*)((?:"[^"]*"|'[^']*'|[^>"'])*)>/gi

const cache = new Map()
/** Cây phần tử kèm vị trí ký tự. HTML không đóng mở đúng cặp thì trả về null để không sửa nhầm. */
export const parseSource = html => {
  const source = String(html || '')
  if (cache.has(source)) return cache.get(source)
  const root = { tag: '#root', start: 0, open: 0, close: source.length, end: source.length, kids: [] }
  const nodes = []
  const stack = [root]
  let valid = true
  for (const match of source.matchAll(TAG)) {
    const parent = stack[stack.length - 1]
    const start = match.index
    const end = start + match[0].length
    if (match[0].startsWith('<!--')) { parent.kids.push({ tag: '#comment', start, end, kids: [], parent }); continue }
    if (match[1]) { parent.kids.push({ tag: `#${match[1].toLowerCase()}`, start, end, kids: [], parent }); continue }
    if (match[2]) {
      if (parent.tag !== match[2].toLowerCase()) { valid = false; break }
      Object.assign(parent, { close: start, end })
      stack.pop()
      continue
    }
    const node = { i: nodes.length, tag: match[3].toLowerCase(), attrs: match[4], start, open: end, close: end, end, kids: [], parent }
    nodes.push(node)
    parent.kids.push(node)
    if (!VOID_TAG.test(node.tag) && !/\/\s*$/.test(node.attrs)) stack.push(node)
  }
  const result = valid && stack.length === 1 ? { html: source, root, nodes } : null
  if (cache.size > 60) cache.delete(cache.keys().next().value)
  cache.set(source, result)
  return result
}

const escapeAttribute = value => String(value).replace(/&/g, '&amp;').replace(/"/g, '&quot;')
const attributePattern = name => new RegExp(`(\\s${name}\\s*=\\s*)(?:"([^"]*)"|'([^']*)')`, 'i')
export const attributeOf = (node, name) => {
  const match = attributePattern(name).exec(node?.attrs || '')
  return match ? (match[2] ?? match[3] ?? '') : null
}

// Sửa danh sách đoạn { start, end, text } từ cuối lên đầu để vị trí phía trước không đổi.
const splice = (html, edits) => [...edits].sort((a, b) => b.start - a.start || b.end - a.end)
  .reduce((text, edit) => text.slice(0, edit.start) + edit.text + text.slice(edit.end), html)

const openTag = (node, attrs) => `<${node.tag}${attrs}>`
const withAttribute = (attrs, name, value) => {
  const pattern = attributePattern(name)
  if (value === null || value === '') return attrs.replace(pattern, '')
  const text = escapeAttribute(value)
  if (pattern.test(attrs)) return attrs.replace(pattern, (_, head) => `${head}"${text}"`)
  return `${attrs.replace(/\s*\/?\s*$/, '')} ${name}="${text}"${/\/\s*$/.test(attrs) ? ' /' : ''}`
}
// Sửa thuộc tính của một thẻ mở, trả về đoạn cần thay.
const tagEdit = (html, node, change) => {
  const attrs = change(node.attrs)
  const name = html.slice(node.start + 1, node.start + 1 + node.tag.length)
  return { start: node.start, end: node.open, text: `<${name}${attrs}>` }
}

const splitDeclarations = style => {
  const parts = []
  let depth = 0
  let quote = ''
  let current = ''
  for (const char of String(style || '').replace(/&quot;/g, '"').replace(/&#0?39;/g, "'").replace(/&amp;/g, '&')) {
    if (quote) { if (char === quote) quote = '' } else if (char === '"' || char === "'") quote = char
    else if (char === '(') depth += 1
    else if (char === ')') depth -= 1
    if (char === ';' && !quote && depth === 0) { parts.push(current); current = '' } else current += char
  }
  return [...parts, current].map(part => part.trim()).filter(Boolean)
}
const declarationName = declaration => declaration.slice(0, declaration.indexOf(':')).trim().toLowerCase()
const styledAttrs = (attrs, styles) => {
  const names = Object.keys(styles)
  const match = attributePattern('style').exec(attrs)
  const kept = splitDeclarations(match ? (match[2] ?? match[3]) : '').filter(part => !names.includes(declarationName(part)))
  const added = names.filter(name => styles[name] !== '' && styles[name] !== null).map(name => `${name}: ${styles[name]}`)
  const next = [...kept, ...added]
  return withAttribute(attrs, 'style', next.length ? `${next.join('; ')};` : null)
}

/** `changes`: Map số thứ tự → { 'font-size': '12px', ... }; giá trị rỗng là bỏ thuộc tính đó. */
export const setSourceStyles = (html, changes) => {
  const parsed = parseSource(html)
  return splice(html, [...changes].filter(([, styles]) => Object.keys(styles).length)
    .map(([index, styles]) => tagEdit(html, parsed.nodes[index], attrs => styledAttrs(attrs, styles))))
}
export const setSourceContent = (html, index, inner) => {
  const node = parseSource(html).nodes[index]
  return splice(html, [{ start: node.open, end: node.close, text: inner }])
}
export const setSourceAttribute = (html, index, name, value) => splice(html, [tagEdit(html, parseSource(html).nodes[index], attrs => withAttribute(attrs, name, value))])
export const removeSourceElement = (html, index) => {
  const node = parseSource(html).nodes[index]
  return splice(html, [{ start: node.start, end: node.end, text: '' }])
}

// ---------------------------------------------------------------- Bảng
const closest = (node, test) => { let current = node; while (current && !test(current)) current = current.parent; return current || null }
export const tableOf = (html, index) => closest(parseSource(html).nodes[index], node => node.tag === 'table')?.i ?? null
const hasClass = (node, name) => (attributeOf(node, 'class') || '').split(/\s+/).includes(name)

/** Lưới ô của bảng: { columns, cols, head, rows: [{ node, section, detail, cells: [{ node, row, col, colspan, rowspan }] }] }. */
export const tableGrid = (html, tableIndex) => {
  const table = parseSource(html).nodes[tableIndex]
  const rows = []
  const cols = []
  const collect = (node, section) => node.kids.forEach(kid => {
    if (kid.tag === 'tr') rows.push({ node: kid, section, cells: [], detail: hasClass(kid, 'pms-detail-row') })
    else if (kid.tag === 'col') cols.push(kid)
    else if (['thead', 'tbody', 'tfoot', 'colgroup'].includes(kid.tag)) collect(kid, kid.tag)
  })
  collect(table, 'tbody')
  const taken = rows.map(() => [])
  let columns = 0
  rows.forEach((row, r) => {
    let col = 0
    row.node.kids.filter(kid => kid.tag === 'td' || kid.tag === 'th').forEach(node => {
      while (taken[r][col]) col += 1
      const colspan = Math.max(1, parseInt(attributeOf(node, 'colspan'), 10) || 1)
      const rowspan = Math.max(1, parseInt(attributeOf(node, 'rowspan'), 10) || 1)
      const cell = { node, row: r, col, colspan, rowspan }
      row.cells.push(cell)
      for (let y = r; y < Math.min(rows.length, r + rowspan); y += 1) for (let x = col; x < col + colspan; x += 1) taken[y][x] = cell
      col += colspan
    })
  })
  // Số cột thật lấy từ hàng dữ liệu hoặc hàng tiêu đề; hàng nhóm có thể ghi colspan dư.
  const firm = rows.filter(row => row.detail || row.section === 'thead')
  ;(firm.length ? firm : rows).forEach(row => { columns = Math.max(columns, taken[rows.indexOf(row)].length) })
  const head = rows.reduce((last, row, r) => (row.section === 'thead' ? r : last), -1)
  return { node: table, rows, cols, columns, head, at: (row, col) => taken[row]?.[col] || null }
}

const percentOf = value => { const match = /^\s*([\d.]+)%\s*$/.exec(value || ''); return match ? Number(match[1]) : null }
const styleValue = (node, name) => {
  const found = splitDeclarations(attributeOf(node, 'style')).find(part => declarationName(part) === name)
  return found ? found.slice(found.indexOf(':') + 1).trim() : ''
}
const round = value => Math.round(value * 100) / 100

// data-merge-cols ghi số thứ tự cột (từ 0) cần gộp ô; thêm/bớt/chuyển cột thì phải đổi theo.
const mergeColumnEdits = (html, grid, remap) => grid.node.kids.filter(kid => kid.tag === 'tbody' && attributeOf(kid, 'data-merge-cols')).map(node => {
  const next = attributeOf(node, 'data-merge-cols').split(',').map(part => remap(Number(part.trim()))).filter(value => value !== null)
  return tagEdit(html, node, attrs => withAttribute(attrs, 'data-merge-cols', next.sort((a, b) => a - b).join(',')))
})
// Độ rộng % của các cột còn lại được chia lại theo tỉ lệ cũ để tổng không đổi.
const widthHolders = (grid, col) => [grid.cols[col], ...new Set(grid.rows.filter(row => row.section === 'thead' || row.detail)
  .map(row => grid.at(grid.rows.indexOf(row), col)).filter(cell => cell && cell.colspan === 1).map(cell => cell.node))].filter(Boolean)
const scaleWidths = (html, grid, factor, skip = -1) => {
  const edits = []
  for (let col = 0; col < grid.columns; col += 1) {
    if (col === skip) continue
    widthHolders(grid, col).forEach(node => {
      const width = percentOf(styleValue(node, 'width'))
      if (width !== null) edits.push(tagEdit(html, node, attrs => styledAttrs(attrs, { width: `${round(width * factor)}%` })))
    })
  }
  return edits
}
const totalPercent = grid => {
  let total = 0
  for (let col = 0; col < grid.columns; col += 1) {
    const width = widthHolders(grid, col).map(node => percentOf(styleValue(node, 'width'))).find(value => value !== null)
    if (width === undefined) return null
    total += width
  }
  return total
}

/** Thêm cột trước vị trí `at`. `value` là trường của hàng dữ liệu, ví dụ `row.Note`. */
export const insertSourceColumn = (html, tableIndex, at, { header = '', value = '' } = {}) => {
  const grid = tableGrid(html, tableIndex)
  const edits = []
  const done = new Set()
  const total = totalPercent(grid)
  const share = total ? Math.min(10, total / (grid.columns + 1)) : 0
  grid.rows.forEach((row, r) => {
    const before = at > 0 ? grid.at(r, at - 1) : null
    const after = grid.at(r, at)
    const plain = row.detail || r === grid.head
    // Ô gộp phủ qua vị trí chèn, hoặc ô gộp nằm ở mép bảng, thì nới rộng thêm một cột.
    const wide = before && before === after ? before
      : !plain && !after && before && before.colspan > 1 ? before
        : !plain && !before && after && after.colspan > 1 ? after : null
    if (wide) {
      if (!done.has(wide.node)) edits.push(tagEdit(html, wide.node, attrs => withAttribute(attrs, 'colspan', String(wide.colspan + 1))))
      done.add(wide.node)
      return
    }
    const model = before || after
    if (!model || model.row !== r) return // ô gộp hàng: đã thêm ở hàng đầu của nó
    const last = r + model.rowspan - 1 >= grid.head && row.section === 'thead'
    const content = row.detail && value ? `{{${value}}}` : last ? header : ''
    let attrs = model.node.attrs.replace(/\s(?:colspan|data-[\w-]+|id)\s*=\s*(?:"[^"]*"|'[^']*')/gi, '')
    attrs = styledAttrs(attrs, { width: share && (last || row.detail) && styleValue(model.node, 'width') ? `${round(share)}%` : '' })
    const text = `${openTag(model.node, attrs)}${content}</${model.node.tag}>`
    // Ô liền sau trong cùng hàng; nếu không có thì đặt ngay sau ô liền trước.
    const nextCell = row.cells.find(cell => cell.col >= at)
    const previousCell = [...row.cells].reverse().find(cell => cell.col < at)
    const place = previousCell ? previousCell.node.end : nextCell.node.start
    edits.push({ start: place, end: place, text })
  })
  if (grid.cols.length === grid.columns) {
    const node = grid.cols[at] || grid.cols[at - 1]
    const place = grid.cols[at] ? node.start : node.end
    edits.push({ start: place, end: place, text: share ? `<col style="width: ${round(share)}%;">` : '<col>' })
  }
  if (share) edits.push(...scaleWidths(html, grid, (total - share) / total))
  edits.push(...mergeColumnEdits(html, grid, index => (index >= at ? index + 1 : index)))
  return splice(html, mergeTagEdits(html, edits))
}

// Một thẻ có thể bị sửa hai lần (nới ô gộp và đổi độ rộng): gộp lại để không ghi đè nhau.
const mergeTagEdits = (html, edits) => {
  const tags = new Map()
  const others = []
  edits.forEach(edit => {
    if (edit.start === edit.end || !edit.text) { others.push(edit); return }
    const key = `${edit.start}:${edit.end}`
    if (!tags.has(key)) { tags.set(key, edit); return }
    const original = html.slice(edit.start, edit.end)
    const attrsOf = tag => /^<[a-z][\w-]*((?:"[^"]*"|'[^']*'|[^>"'])*)>$/i.exec(tag)[1]
    let attrs = attrsOf(tags.get(key).text)
    ;['colspan', 'style', 'data-merge-cols'].forEach(name => {
      const value = attributeOf({ attrs: attrsOf(edit.text) }, name)
      if (value !== attributeOf({ attrs: attrsOf(original) }, name)) attrs = withAttribute(attrs, name, value)
    })
    tags.set(key, { ...edit, text: `${/^<[a-z][\w-]*/i.exec(original)[0]}${attrs}>` })
  })
  return [...tags.values(), ...others]
}

export const deleteSourceColumn = (html, tableIndex, col) => {
  const grid = tableGrid(html, tableIndex)
  if (grid.columns <= 1) return html
  const edits = []
  const done = new Set()
  const total = totalPercent(grid)
  const removed = total ? widthHolders(grid, col).map(node => percentOf(styleValue(node, 'width'))).find(value => value !== null) : 0
  grid.rows.forEach((row, r) => {
    const cell = grid.at(r, col)
    if (!cell || done.has(cell.node)) return
    done.add(cell.node)
    if (cell.colspan > 1) edits.push(tagEdit(html, cell.node, attrs => withAttribute(attrs, 'colspan', cell.colspan > 2 ? String(cell.colspan - 1) : null)))
    else edits.push({ start: cell.node.start, end: cell.node.end, text: '' })
  })
  if (grid.cols.length === grid.columns) edits.push({ start: grid.cols[col].start, end: grid.cols[col].end, text: '' })
  if (total && removed && total > removed) edits.push(...scaleWidths(html, grid, total / (total - removed), col))
  edits.push(...mergeColumnEdits(html, grid, index => (index === col ? null : index > col ? index - 1 : index)))
  return splice(html, mergeTagEdits(html, edits))
}

/** Chuyển cột. Trả về null khi có ô gộp nằm vắt qua chỗ chuyển (không tự xếp lại được). */
export const moveSourceColumn = (html, tableIndex, from, to) => {
  const grid = tableGrid(html, tableIndex)
  if (from === to || to < 0 || to >= grid.columns) return html
  const low = Math.min(from, to)
  const high = Math.max(from, to)
  const edits = []
  const reorder = (items, keyOf) => {
    const order = items.map(keyOf)
    const [moved] = order.splice(from - low, 1)
    order.splice(to - low, 0, moved)
    items.forEach((item, i) => { const source = order[i]; if (source !== keyOf(item)) edits.push({ start: keyOf(item).start, end: keyOf(item).end, text: html.slice(source.start, source.end) }) })
  }
  for (let r = 0; r < grid.rows.length; r += 1) {
    const cells = []
    for (let col = low; col <= high; col += 1) cells.push(grid.at(r, col))
    const first = cells[0]
    if (first && cells.every(cell => cell === first)) continue // cả đoạn nằm trong một ô gộp
    if (cells.every(cell => !cell)) continue
    if (cells.some(cell => !cell || cell.colspan > 1)) return null
    const own = cells.filter(cell => cell.row === r)
    if (own.length && own.length !== cells.length) return null // có ô gộp hàng xen giữa
    if (own.length) reorder(own, cell => cell.node)
  }
  if (grid.cols.length === grid.columns) reorder(grid.cols.slice(low, high + 1), node => node)
  edits.push(...mergeColumnEdits(html, grid, index => (index === from ? to : from < to && index > from && index <= to ? index - 1 : from > to && index >= to && index < from ? index + 1 : index)))
  return splice(html, edits)
}

/** `widths`: Map cột → '12.5%'. Ghi vào thẻ col (nếu có) và ô tiêu đề. */
export const setSourceColumnWidths = (html, tableIndex, widths) => {
  const grid = tableGrid(html, tableIndex)
  const changes = new Map()
  widths.forEach((width, col) => {
    const cells = grid.rows.map((row, r) => ({ row, cell: grid.at(r, col) })).filter(({ row, cell }) => cell && cell.colspan === 1 && (row.section === 'thead' || row.detail))
    const headCell = cells.find(({ row }) => row.section === 'thead')?.cell || cells[0]?.cell || grid.rows.map((row, r) => grid.at(r, col)).find(cell => cell?.colspan === 1)
    const holders = new Set([grid.cols.length === grid.columns ? grid.cols[col] : null, headCell?.node, ...widthHolders(grid, col).filter(node => styleValue(node, 'width'))])
    holders.forEach(node => { if (node) changes.set(node.i, { width }) })
  })
  return setSourceStyles(html, changes)
}

const canEditRow = (grid, r) => {
  const row = grid.rows[r]
  return Boolean(row) && !row.detail && row.cells.every(cell => cell.rowspan === 1) && !grid.rows.some((other, y) => y < r && other.cells.some(cell => y + cell.rowspan > r))
}
/** Hàng được phép xóa: không phải hàng dữ liệu, không phải tiêu đề cột, không dính ô gộp hàng. */
export const canDeleteSourceRow = (html, tableIndex, r) => {
  const grid = tableGrid(html, tableIndex)
  return canEditRow(grid, r) && r !== grid.head && grid.rows.length > 1
}
export const deleteSourceRow = (html, tableIndex, r) => {
  const node = tableGrid(html, tableIndex).rows[r].node
  return splice(html, [{ start: node.start, end: node.end, text: '' }])
}
/** Thêm một hàng trống ở cuối bảng (phần tổng), mỗi cột một ô, dùng lại kiểu chữ của ô ở hàng cuối. */
export const appendSourceRow = (html, tableIndex) => {
  const grid = tableGrid(html, tableIndex)
  const lastRow = grid.rows.length - 1
  const foot = grid.node.kids.find(kid => kid.tag === 'tfoot')
  const isData = grid.rows.some(row => row.detail)
  let cells = ''
  for (let col = 0; col < grid.columns; col += 1) {
    const model = grid.at(lastRow, col)
    const style = model ? attributeOf(model.node, 'style') : ''
    cells += `<td${style ? ` style="${escapeAttribute(style.replace(/&quot;/g, '"').replace(/&amp;/g, '&'))}"` : ''}></td>`
  }
  const row = `<tr${isData ? ' class="pms-custom-row"' : ''}>${cells}</tr>`
  if (foot) return splice(html, [{ start: foot.close, end: foot.close, text: `${row}\n` }])
  if (isData) return splice(html, [{ start: grid.node.close, end: grid.node.close, text: `<tfoot>${row}</tfoot>\n` }])
  const end = grid.rows[lastRow].node.end
  return splice(html, [{ start: end, end, text: `\n${row}` }])
}

// ---------------------------------------------------------------- Trường dữ liệu của cột
const ONE_TOKEN = /\{\{\s*([\w.]+)(?:\|([^}]*))?\s*\}\}/g
/** Ô dữ liệu của cột và trường đang gắn ở đó; `editable` = false khi ô ghép nhiều trường. */
export const sourceColumnField = (html, tableIndex, col) => {
  const grid = tableGrid(html, tableIndex)
  const r = grid.rows.findIndex((row, y) => row.detail && grid.at(y, col)?.colspan === 1)
  if (r < 0) return null
  const { node } = grid.at(r, col)
  const inner = html.slice(node.open, node.close)
  const tokens = [...inner.matchAll(ONE_TOKEN)]
  return { index: node.i, field: tokens.length === 1 ? tokens[0][1] : '', format: tokens.length === 1 ? tokens[0][2] || '' : '', editable: tokens.length === 1 || (!tokens.length && !inner.trim()) }
}
/** Gắn trường cho cột; chữ và thẻ khác quanh trường được giữ nguyên. */
export const setSourceColumnField = (html, tableIndex, col, field, format = '') => {
  const current = sourceColumnField(html, tableIndex, col)
  if (!current?.editable) return html
  const node = parseSource(html).nodes[current.index]
  const token = field ? `{{${field}${format ? `|${format}` : ''}}}` : ''
  const inner = html.slice(node.open, node.close)
  const next = setSourceContent(html, current.index, current.field ? inner.replace(ONE_TOKEN, () => token) : token)
  // Kiểu số dành cho file Excel phải đi theo định dạng mới.
  const type = ['number', 'percent'].includes(format) ? format : attributeOf(node, 'data-pms-value-type') !== null ? 'string' : ''
  return type ? setSourceAttribute(next, current.index, 'data-pms-value-type', type) : next
}
/** Các trường đang dùng trong dòng dữ liệu của bảng. */
export const sourceRowFields = (html, tableIndex) => {
  const grid = tableGrid(html, tableIndex)
  return [...new Set(grid.rows.filter(row => row.detail).flatMap(row => [...html.slice(row.node.open, row.node.close).matchAll(ONE_TOKEN)].map(match => match[1])))]
}

// ---------------------------------------------------------------- Hiện lên trang thiết kế
export const SOURCE_ATTRIBUTE = 'data-source-index'

/** Nguồn dữ liệu của từng bảng, để lấy dữ liệu mẫu. */
export const sourceDataNames = html => [...new Set((parseSource(html)?.nodes || []).map(node => attributeOf(node, 'data-source')).filter(Boolean))]

/** Khối chứa gì, để gọi tên trong danh sách. */
export const sourceKind = html => {
  const nodes = parseSource(html)?.nodes || []
  const table = nodes.some(node => node.tag === 'table')
  if (table && nodes.some(node => attributeOf(node, 'data-source'))) return 'data'
  if (table) return 'table'
  if (sourceSummary(html)) return 'text'
  return nodes.some(node => node.tag === 'img') ? 'image' : 'line'
}
/** Mấy chữ đầu của khối; chỉ có trường dữ liệu thì lấy tên trường. */
export const sourceSummary = html => {
  const text = String(html || '').replace(/<!--[\s\S]*?-->|<(style|script)\b[\s\S]*?<\/\1>/gi, '').replace(/<[^>]+>/g, ' ').replace(/&nbsp;/g, ' ')
  const words = value => value.replace(/\s+/g, ' ').trim().slice(0, 60)
  return words(text.replace(/\{\{[^}]*\}\}/g, ' ')) || words(text.replace(/\{\{\s*([^}|]*)[^}]*\}\}/g, '$1'))
}

/** HTML để hiện: gắn số thứ tự cho từng thẻ; `fill(text, source, rowIndex)` thay trường bằng dữ liệu mẫu. */
export const annotateSource = (html, fill = null, extraRows = () => 0) => {
  const parsed = parseSource(html)
  if (!parsed) return html
  const mark = (node, tracked) => {
    const name = html.slice(node.start, node.start + 1 + node.tag.length)
    return tracked ? `${name} ${SOURCE_ATTRIBUTE}="${node.i}"${html.slice(node.start + name.length, node.open)}` : html.slice(node.start, node.open)
  }
  // Trường chưa có dữ liệu: trong bảng chỉ hiện tên gọn và cho xuống dòng, để tên dài không đẩy bảng tràn khỏi trang.
  const text = (value, source, row, inTable) => {
    const shown = fill ? fill(value, source, row) : value
    if (!inTable) return shown
    return shown.replace(/\{\{\s*([\w.]+)(?:\|[^}]*)?\s*\}\}/g, (token, name) => `<span class="source-token" title="${escapeAttribute(token)}">${name.replace(/^(?:row|item|totals|aggregate|group)\./, '')}</span>`)
  }
  const write = (parent, source, row, tracked, inTable = false) => {
    const cell = inTable || parent.tag === 'td' || parent.tag === 'th'
    let result = ''
    let position = parent.open
    parent.kids.forEach(node => {
      result += text(html.slice(position, node.start), source, row, cell)
      position = node.end
      if (node.tag.startsWith('#')) { result += html.slice(node.start, node.end); return }
      const own = attributeOf(node, 'data-source') || (node.tag === 'table' ? '' : source)
      const inner = index => (node.open === node.end ? '' : write(node, own, index, index === row && tracked, cell) + html.slice(node.close, node.end))
      result += mark(node, tracked) + inner(row)
      if (fill && tracked && hasClass(node, 'pms-detail-row')) {
        for (let index = 1; index <= extraRows(own); index += 1) result += `<tr${node.attrs}>${write(node, own, index, false)}</tr>`
      }
    })
    return result + text(html.slice(position, parent.close), source, row, cell)
  }
  return write(parsed.root, '', 0, true)
}

// ---------------------------------------------------------------- Tách mẫu thành các khối
const BANDS = ['header', 'detail', 'footer']
const isData = node => hasClass(node, 'pms-detail-row') || hasClass(node, 'pms-grouped-rows') || node.kids.some(isData)

/**
 * Tách HTML thành khối theo ba vùng. Ghép `frame` và các khối lại thì được đúng HTML ban đầu, từng ký tự.
 * Trả về null nếu không tách được chắc chắn.
 */
export const splitSource = html => {
  const parsed = parseSource(html)
  if (!parsed || !parsed.nodes.length) return null
  // Gom thẻ style đứng trước và ghi chú đứng sau vào khối chính.
  const pieces = (kids, start, end) => {
    const found = []
    let begin = start
    let main = null
    kids.forEach(kid => {
      if (kid.tag === '#comment' && !main && found.length && !html.slice(begin, kid.start).trim()) { found[found.length - 1].end = kid.end; begin = kid.end; return }
      if (kid.tag.startsWith('#')) return
      main = kid
      found.push({ start: begin, end: kid.end, node: kid })
      begin = kid.end
      main = null
    })
    return { found, rest: [begin, end] }
  }
  const top = parsed.root.kids
  const bandOf = node => BANDS.find(band => hasClass(node, `report-${band}-band`)) || null
  const bands = top.filter(node => !node.tag.startsWith('#') && bandOf(node))
  if (new Set(bands.map(bandOf)).size !== bands.length) return null
  const order = bands.map(node => BANDS.indexOf(bandOf(node)))
  if (order.some((value, i) => i && value < order[i - 1])) return null

  const list = pieces(top, 0, html.length)
  const lastData = list.found.reduce((last, piece, i) => (isData(piece.node) ? i : last), -1)
  const firstData = list.found.findIndex(piece => isData(piece.node))
  const has = Object.fromEntries(bands.map(node => [bandOf(node), node]))
  const result = { header: [], detail: [], footer: [] }
  const frame = { header: ['', ''], detail: ['', ''], footer: ['', ''], tail: '' }
  let stage = 0
  let pending = ''
  const push = (stageIndex, piece) => {
    if (stageIndex < stage) return false
    stage = stageIndex
    const text = pending + html.slice(piece.start, piece.end)
    pending = ''
    result[BANDS[stageIndex]].push(text)
    return true
  }
  for (let i = 0; i < list.found.length; i += 1) {
    const piece = list.found[i]
    const band = bandOf(piece.node)
    if (band) {
      const index = BANDS.indexOf(band)
      if (result[band].length || index < stage) return null
      stage = index
      const inside = pieces(piece.node.kids, piece.node.open, piece.node.close)
      // Vùng có chữ đứng ngoài thẻ (vd {{horizontal_table_html}}): cũng phải thấy và chọn được trên trang.
      const [begin, close] = inside.rest
      if (html.slice(begin, close).replace(/<!--[\s\S]*?-->/g, '').trim()) {
        if (inside.found.length) inside.found[inside.found.length - 1].end = close
        else inside.found.push({ start: begin, end: close })
        inside.rest = [close, close]
      }
      frame[band] = [pending + html.slice(piece.start, piece.node.open), html.slice(inside.rest[0], piece.node.end)]
      pending = ''
      result[band] = inside.found.map(part => html.slice(part.start, part.end))
      continue
    }
    const before = has.header && top.indexOf(piece.node) < top.indexOf(has.header)
    let target = firstData < 0 ? (has.header ? 1 : 0) : i < firstData ? 0 : i <= lastData ? 1 : 2
    if (target === 0 && has.header && !before) target = 1
    if (target === 1 && has.detail) target = top.indexOf(piece.node) < top.indexOf(has.detail) ? 0 : 2
    if (target === 0 && has.header) { pending += html.slice(piece.start, piece.end); continue }
    if (target === 2 && has.footer) { pending += html.slice(piece.start, piece.end); continue }
    if (!push(target, piece)) return null
  }
  frame.tail = pending + html.slice(list.rest[0])
  const joined = joinSource(frame, result)
  return joined === html ? { frame, blocks: result } : null
}

export const joinSource = (frame, blocks) => BANDS.map(band => frame[band][0] + blocks[band].join('') + frame[band][1]).join('') + frame.tail
