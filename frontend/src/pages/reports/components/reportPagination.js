// Phân trang HTML báo cáo trong iframe xem trước để hiển thị/in theo từng trang giấy.
export const PIXELS_PER_MILLIMETRE = 96 / 25.4
export const PAGE_GAP = 16
export const DEFAULT_ZOOM_SETTING = '120'
export const ZOOM_STEP = 5
export const ZOOM_LEVELS = [50, 75, 100, 120, 125, 150, 200]
export const MIN_ZOOM_PERCENT = 50
export const MAX_ZOOM_PERCENT = 300

export function normalizeZoomSetting(val) {
  if (val === null || val === undefined || typeof val === 'boolean') return DEFAULT_ZOOM_SETTING
  const raw = String(val).trim().toLowerCase()
  if (!raw) return DEFAULT_ZOOM_SETTING
  if (raw === 'width' || raw === 'page') return raw
  const numeric = Number(raw)
  if (!Number.isFinite(numeric) || numeric < MIN_ZOOM_PERCENT || numeric > MAX_ZOOM_PERCENT) {
    return DEFAULT_ZOOM_SETTING
  }
  return String(Math.round(numeric))
}

const PAPER_SIZES = {
  A3: [297, 420],
  A4: [210, 297],
  A5: [148, 210],
  Letter: [215.9, 279.4],
  Legal: [215.9, 355.6],
}

const SPACER_CLASS = 'pms-page-spacer'
const REPEAT_CLASS = 'pms-page-repeat'
const REPEATED_HEADER_ALT_CLASS = 'pms-repeated-header'
const PAGE_BREAK_CLASS = 'pms-page-break'
const SPLIT_TABLE_ATTR = 'data-pms-split-table'
const SPLIT_SECTION_ATTR = 'data-pms-split-section'
const KEEP_TOGETHER_ATTR = 'data-pms-keep-together'
const PAGE_BEFORE_ATTR = 'data-pms-page-before'
const ROWSPAN_CLONE_ATTR = 'data-pms-rowspan-clone'
const ORIG_ROWSPAN_ATTR = 'data-pms-orig-rowspan'

const HEADER_STYLE_PROPERTIES = [
  'background-color',
  'color',
  'font-family',
  'font-size',
  'font-weight',
  'font-style',
  'line-height',
  'text-align',
  'text-transform',
  'vertical-align',
  'white-space',
  'word-break',
  'overflow-wrap',
  'box-sizing',
  'width',
  'min-width',
  'max-width',
  'padding',
  'padding-top',
  'padding-right',
  'padding-bottom',
  'padding-left',
  'border-top-width',
  'border-top-style',
  'border-top-color',
  'border-right-width',
  'border-right-style',
  'border-right-color',
  'border-bottom-width',
  'border-bottom-style',
  'border-bottom-color',
  'border-left-width',
  'border-left-style',
  'border-left-color',
]

// COLGROUP/COL có chiều cao bằng cả bảng nhưng không phải khối hiển thị; nếu coi là khối lá sẽ bị đẩy sang trang sau, để trống các trang đầu.
const SKIPPED_TAGS = new Set(['STYLE', 'SCRIPT', 'TEMPLATE', 'LINK', 'META', 'TITLE', 'COLGROUP', 'COL'])
const TABLE_SECTION_TAGS = new Set(['TABLE', 'THEAD', 'TBODY', 'TFOOT'])
const BLOCK_SELECTOR = 'tr, table, div, p, h1, h2, h3, h4, h5, h6, ul, ol, section, hr, .pms-page-break'
const BLOCK_TAGS = new Set(['TR', 'TABLE', 'DIV', 'P', 'H1', 'H2', 'H3', 'H4', 'H5', 'H6', 'UL', 'OL', 'SECTION', 'HR'])
const HEADING_TAGS = new Set(['H1', 'H2', 'H3', 'H4', 'H5', 'H6'])

const HEADER_ROW_CLASSES = [
  'pms-group-header',
  'pms-subgroup-header',
  'pms-subsubgroup-header',
  'pms-subsubgroup-note',
]
const HEADER_ROW_ROLES = new Set([
  'group-header',
  'subgroup-header',
  'subsubgroup-header',
  'subsubgroup-note',
])
const GROUP_CELL_CLASSES = [
  'date-group',
  'company-group',
  'charge-group',
  'date-row',
  'group-title-cell',
  'pms-group-header',
  'booking-group-cell',
]

export function paperMetrics(template) {
  const [shortSide, longSide] = PAPER_SIZES[template?.page_size] || PAPER_SIZES.A4
  const landscape = template?.page_orientation === 'landscape'
  const [widthMm, heightMm] = landscape ? [longSide, shortSide] : [shortSide, longSide]

  return {
    widthMm,
    heightMm,
    width: widthMm * PIXELS_PER_MILLIMETRE,
    height: heightMm * PIXELS_PER_MILLIMETRE,
  }
}

export const pagePitch = (paper, gap) => paper.height + gap

export function pageCountFor(contentHeight, paper, gap) {
  return Math.max(1, Math.ceil((contentHeight + gap - 0.5) / pagePitch(paper, gap)))
}

export function clampPage(page, pageCount) {
  return Math.min(Math.max(1, Math.round(Number(page) || 1)), Math.max(1, pageCount))
}

export function nextZoom(current, direction, step = ZOOM_STEP) {
  const minZoom = ZOOM_LEVELS[0]
  const maxZoom = ZOOM_LEVELS[ZOOM_LEVELS.length - 1]
  const numeric = Number.isFinite(Number(current)) ? Math.round(Number(current)) : Number(DEFAULT_ZOOM_SETTING)
  const delta = direction > 0 ? step : direction < 0 ? -step : 0
  return Math.min(maxZoom, Math.max(minZoom, numeric + delta))
}

export function scopeExportCss(cssText, scopeClass) {
  const cleaned = String(cssText || '').replace(/@page\s*\{[^}]*\}/gi, '')
  return cleaned.replace(/(^|[}{\s])([^{}@]+)\{/g, (full, prefix, rawSelectors) => {
    if (/^\s*(from|to|\d+%)\s*$/i.test(rawSelectors)) return full
    const scopedList = []
    const seen = new Set()
    for (const selector of rawSelectors.split(',')) {
      let s = selector.trim()
      if (!s) continue
      // Gom nhóm `html body`, `html > body`, `:root body`, `:root > body` về `body` để tránh sinh `.scope .scope`.
      s = s.replace(/^(?:html|:root)(?:\s*>\s*|\s+)body(?=$|[\s>+~.:#\[])/i, 'body')
      let result
      if (/^(?:html|body|:root)$/i.test(s)) {
        result = `.${scopeClass}`
      } else if (/^(?:html|body|:root)(?=[\s>+~.:#\[])/i.test(s)) {
        result = s.replace(/^(?:html|body|:root)/i, `.${scopeClass}`)
      } else if (s.startsWith(`.${scopeClass}`)) {
        result = s
      } else {
        result = `.${scopeClass} ${s}`
      }
      if (!seen.has(result)) {
        seen.add(result)
        scopedList.push(result)
      }
    }
    return `${prefix}${scopedList.join(', ')}{`
  })
}

const isHeaderRow = row => row.parentElement?.tagName === 'THEAD'
  || (row.cells.length > 0 && [...row.cells].every(cell => cell.tagName === 'TH'))

const isExplicitPageBreak = element => Boolean(element?.classList?.contains(PAGE_BREAK_CLASS))
const isPageBefore = element => Boolean(element?.hasAttribute?.(PAGE_BEFORE_ATTR))

const isPageBreakMarkerRow = row => Boolean(
  row?.classList?.contains(SPACER_CLASS)
  || row?.classList?.contains(REPEAT_CLASS)
  || row?.classList?.contains(REPEATED_HEADER_ALT_CLASS),
)

function prevElementSibling(el) {
  if (!el) return null
  if ('previousElementSibling' in el) return el.previousElementSibling
  const siblings = el.parentElement?.children
  if (!siblings) return null
  const idx = siblings.indexOf(el)
  return idx > 0 ? siblings[idx - 1] : null
}

function nextElementSibling(el) {
  if (!el) return null
  if ('nextElementSibling' in el) return el.nextElementSibling
  const siblings = el.parentElement?.children
  if (!siblings) return null
  const idx = siblings.indexOf(el)
  return idx >= 0 && idx < siblings.length - 1 ? siblings[idx + 1] : null
}

const isPrecededByPageBreakMarker = element => isPageBreakMarkerRow(prevElementSibling(element))

function hasAnyClass(element, classNames) {
  if (!element?.classList) return false
  return classNames.some(name => element.classList.contains(name))
}

function readComputedProp(style, cssProp, camelProp) {
  if (!style) return ''
  const fromGetter = style.getPropertyValue?.(cssProp)?.trim()
  if (fromGetter) return fromGetter
  const fromCamel = camelProp ? style[camelProp] : undefined
  return typeof fromCamel === 'string' ? fromCamel.trim() : ''
}

function cssPropToCamel(cssProp) {
  return cssProp.replace(/-([a-z])/g, (_, ch) => ch.toUpperCase())
}

function hasCssBreakInsideAvoid(style) {
  const breakInside = readComputedProp(style, 'break-inside', 'breakInside').toLowerCase()
  const pageBreakInside = readComputedProp(style, 'page-break-inside', 'pageBreakInside').toLowerCase()
  return breakInside === 'avoid' || breakInside === 'avoid-page' || pageBreakInside === 'avoid'
}

function hasCssBreakAfterAvoid(style) {
  const breakAfter = readComputedProp(style, 'break-after', 'breakAfter').toLowerCase()
  const pageBreakAfter = readComputedProp(style, 'page-break-after', 'pageBreakAfter').toLowerCase()
  return breakAfter === 'avoid' || breakAfter === 'avoid-page' || pageBreakAfter === 'avoid'
}

const isFlexOrGridDisplay = display => typeof display === 'string' && (display.includes('flex') || display.includes('grid'))

function directTableRows(table) {
  const rows = []
  for (const child of table?.children || []) {
    if (child.tagName === 'TR') {
      rows.push(child)
    } else if (child.tagName === 'THEAD' || child.tagName === 'TBODY' || child.tagName === 'TFOOT') {
      for (const row of child.children || []) {
        if (row.tagName === 'TR') rows.push(row)
      }
    }
  }
  return rows
}

function getCellColSpan(cell) {
  const attr = cell?.getAttribute?.('colspan')
  if (attr !== null && attr !== undefined && attr !== '') {
    const parsed = parseInt(attr, 10)
    if (Number.isFinite(parsed) && parsed > 0) return parsed
  }
  const prop = Number(cell?.colSpan)
  return Number.isFinite(prop) && prop > 0 ? prop : 1
}

function getCellRowSpan(cell) {
  const attr = cell?.getAttribute?.('rowspan')
  if (attr !== null && attr !== undefined && attr !== '') {
    const parsed = parseInt(attr, 10)
    if (Number.isFinite(parsed) && parsed > 0) return parsed
  }
  const prop = Number(cell?.rowSpan)
  return Number.isFinite(prop) && prop > 0 ? prop : 1
}

function setCellRowSpan(cell, span) {
  const value = Math.max(1, span)
  if (value === 1) {
    cell.removeAttribute?.('rowspan')
  } else {
    cell.setAttribute?.('rowspan', String(value))
  }
  if ('rowSpan' in cell) {
    try { cell.rowSpan = value } catch { /* noop */ }
  }
}

function directTableColCount(table) {
  if (!table) return 1
  const rows = directTableRows(table)
  let maxCols = 1
  for (const row of rows) {
    if (row.classList?.contains(SPACER_CLASS)) continue
    let sum = 0
    for (const child of row.children || []) {
      if (child.tagName === 'TD' || child.tagName === 'TH') {
        sum += getCellColSpan(child)
      }
    }
    if (sum > maxCols) maxCols = sum
  }
  return maxCols
}

function hasTableBodyRows(element) {
  if (element.querySelector?.('table tbody tr')) return true
  const stack = [...(element.children || [])]
  while (stack.length) {
    const node = stack.pop()
    if (!node || SKIPPED_TAGS.has(node.tagName)) continue
    if (node.tagName === 'TABLE') {
      for (const sec of node.children || []) {
        if (sec.tagName === 'TBODY') {
          for (const row of sec.children || []) {
            if (row.tagName === 'TR') return true
          }
        }
      }
    }
    if (node.children?.length) {
      for (const ch of node.children) stack.push(ch)
    }
  }
  return false
}

function hasNestedMultiRowTable(element) {
  const stack = [...(element.children || [])]
  while (stack.length) {
    const node = stack.pop()
    if (!node || SKIPPED_TAGS.has(node.tagName)) continue
    if (node.tagName === 'TABLE') {
      const rows = directTableRows(node)
      const bodyRows = rows.filter(r => r.parentElement?.tagName !== 'THEAD')
      if (bodyRows.length > 1 || rows.length > 2) return true
    }
    if (node.children?.length) {
      for (const ch of node.children) stack.push(ch)
    }
  }
  return false
}

function isLayoutRowWrappingMultiRowTable(row, usableHeight) {
  const cells = row.cells || []
  if (!cells.length) return false
  const rowHeight = row.getBoundingClientRect?.().height ?? 0
  if (cells.length !== 1 && rowHeight <= usableHeight) return false
  return hasNestedMultiRowTable(row)
}

function hasBlockChild(element) {
  if (element.querySelector?.(BLOCK_SELECTOR)) return true
  const stack = [...(element.children || [])]
  while (stack.length) {
    const node = stack.pop()
    if (!node || SKIPPED_TAGS.has(node.tagName)) continue
    if (BLOCK_TAGS.has(node.tagName) || isExplicitPageBreak(node)) return true
    if (node.children?.length) {
      for (const ch of node.children) stack.push(ch)
    }
  }
  return false
}

function isKeepWithNextHeader(element, view) {
  if (!element || isExplicitPageBreak(element)) return false
  if (HEADING_TAGS.has(element.tagName)) return true
  if (element.classList?.contains('cashier-shift-section-title')) return true

  if (element.tagName === 'TR') {
    if (isHeaderRow(element)) return false
    if (hasAnyClass(element, HEADER_ROW_CLASSES)) return true
    const role = element.getAttribute?.('data-pms-row-role')
    if (role && HEADER_ROW_ROLES.has(role)) return true
    // Hỗ trợ mẫu cũ chỉ giữ class nhóm trên ô <td> duy nhất của dòng tiêu đề nhóm trong <tbody>.
    if (element.parentElement?.tagName === 'TBODY') {
      const cells = element.cells || []
      if (cells.length === 1 && cells[0].tagName === 'TD' && hasAnyClass(cells[0], GROUP_CELL_CLASSES)) {
        return true
      }
    }
  }

  const style = view?.getComputedStyle?.(element)
  return hasCssBreakAfterAvoid(style)
}

function headerRowsFor(row) {
  const table = row.closest('table')
  if (!table || isHeaderRow(row) || row.closest?.('tfoot')) return []
  const rows = directTableRows(table)
  const leading = []
  for (const item of rows) {
    if (!isHeaderRow(item)) break
    leading.push(item)
  }
  return leading.includes(row) ? [] : leading
}

// Các phần tử không được cắt ngang khi sang trang: dòng bảng, khối lá và khối keep-together vừa 1 trang.
function collectBreakCandidates(element, view, output, usableHeight = Infinity) {
  for (const child of element.children) {
    if (SKIPPED_TAGS.has(child.tagName) || child.classList.contains(SPACER_CLASS)) continue
    const style = view.getComputedStyle(child)
    if (style.display === 'none' || style.position === 'absolute' || style.position === 'fixed') continue

    if (isExplicitPageBreak(child)) {
      output.push(child)
      continue
    }

    const height = child.getBoundingClientRect?.().height ?? 0
    const hasKeepTogetherAttr = Boolean(child.hasAttribute?.(KEEP_TOGETHER_ATTR))

    if (child.tagName === 'TR') {
      if (!hasKeepTogetherAttr && isLayoutRowWrappingMultiRowTable(child, usableHeight)) {
        for (const cell of child.cells || []) {
          collectBreakCandidates(cell, view, output, usableHeight)
        }
      } else {
        output.push(child)
      }
      continue
    }

    if (hasKeepTogetherAttr && height <= usableHeight) {
      output.push(child)
      continue
    }

    if (child.tagName === 'TABLE' && hasCssBreakInsideAvoid(style) && height > 0 && height <= usableHeight) {
      output.push(child)
      continue
    }

    if (TABLE_SECTION_TAGS.has(child.tagName)) {
      collectBreakCandidates(child, view, output, usableHeight)
      continue
    }

    if (hasCssBreakInsideAvoid(style) && height <= usableHeight) {
      output.push(child)
      continue
    }

    if (isFlexOrGridDisplay(style.display)) {
      const atomicFlexGrid = (hasKeepTogetherAttr && height <= usableHeight)
        || (!hasTableBodyRows(child) && height <= usableHeight * 0.85)
      if (!atomicFlexGrid && hasBlockChild(child)) {
        collectBreakCandidates(child, view, output, usableHeight)
      } else {
        output.push(child)
      }
      continue
    }

    if (hasBlockChild(child)) {
      collectBreakCandidates(child, view, output, usableHeight)
    } else {
      output.push(child)
    }
  }
}

function isTransparentColor(value) {
  if (!value) return true
  const normalized = value.replace(/\s+/g, '').toLowerCase()
  return normalized === 'transparent' || normalized === 'rgba(0,0,0,0)' || normalized === 'hsla(0,0%,0%,0)'
}

// Giữ nguyên style đã tính toán của <thead> th khi nhân bản dòng tiêu đề vào <tbody> ở trang sau.
function cloneHeaderRow(header, view) {
  const clone = header.cloneNode(true)
  clone.classList.add(REPEAT_CLASS)
  if (!view?.getComputedStyle) return clone

  const rowBg = readComputedProp(view.getComputedStyle(header), 'background-color', 'backgroundColor')
  const sectionBg = header.parentElement
    ? readComputedProp(view.getComputedStyle(header.parentElement), 'background-color', 'backgroundColor')
    : ''
  const fallbackBg = !isTransparentColor(rowBg) ? rowBg : (!isTransparentColor(sectionBg) ? sectionBg : '')

  const sourceCells = [...(header.cells || [])]
  const cloneCells = [...(clone.cells || [])]
  for (let index = 0; index < Math.min(sourceCells.length, cloneCells.length); index += 1) {
    const computed = view.getComputedStyle(sourceCells[index])
    if (!computed) continue
    for (const property of HEADER_STYLE_PROPERTIES) {
      let value = readComputedProp(computed, property, cssPropToCamel(property))
      if (property === 'background-color' && isTransparentColor(value) && fallbackBg) {
        value = fallbackBg
      }
      if (property === 'width' && value === 'auto') continue
      if (value) cloneCells[index].style.setProperty(property, value, 'important')
    }
  }
  return clone
}

function createSpacer(doc, before, height) {
  let spacer
  if (before.tagName === 'TR') {
    const table = before.closest('table')
    const section = before.parentElement
    if (table) table.setAttribute(SPLIT_TABLE_ATTR, '1')
    if (section && TABLE_SECTION_TAGS.has(section.tagName)) section.setAttribute(SPLIT_SECTION_ATTR, '1')

    spacer = doc.createElement('tr')
    spacer.style.setProperty('background', 'transparent', 'important')
    spacer.style.setProperty('border', '0', 'important')
    spacer.style.setProperty('font-size', '0', 'important')
    spacer.style.setProperty('line-height', '0', 'important')

    const cell = doc.createElement('td')
    cell.colSpan = directTableColCount(table)
    cell.style.setProperty('padding', '0', 'important')
    cell.style.setProperty('font-size', '0', 'important')
    cell.style.setProperty('line-height', '0', 'important')
    cell.style.setProperty('overflow', 'hidden', 'important')
    cell.style.setProperty('background', 'transparent', 'important')
    // Giữ top/bottom = none để bảo toàn viền đáy dòng cuối trang trước và viền đỉnh dòng đầu trang sau;
    // dùng hidden ở trái/phải để thắng viền ngoài của <table> trong border-collapse (cả khi xem lẫn khi in).
    cell.style.setProperty('border-top', '0 none transparent', 'important')
    cell.style.setProperty('border-bottom', '0 none transparent', 'important')
    cell.style.setProperty('border-left', '0 hidden transparent', 'important')
    cell.style.setProperty('border-right', '0 hidden transparent', 'important')
    cell.style.setProperty('box-shadow', 'none', 'important')
    spacer.appendChild(cell)
  } else {
    spacer = doc.createElement('div')
    spacer.style.setProperty('font-size', '0', 'important')
    spacer.style.setProperty('line-height', '0', 'important')
    spacer.style.setProperty('overflow', 'hidden', 'important')
  }
  spacer.className = SPACER_CLASS
  spacer.setAttribute('aria-hidden', 'true')
  setSpacerHeight(spacer, height)
  before.parentNode.insertBefore(spacer, before)
  return spacer
}

function setSpacerHeight(spacer, height) {
  const target = spacer.tagName === 'TR' ? spacer.firstElementChild : spacer
  const value = `${Math.max(0, height)}px`
  target.style.setProperty('height', value, 'important')
  target.style.setProperty('min-height', value, 'important')
  target.style.setProperty('margin', '0', 'important')
}

const documentTop = (element, view) => element.getBoundingClientRect().top + view.scrollY

function findActiveRowSpansAt(targetRow) {
  const section = targetRow?.parentElement
  if (!section) return []
  const rows = [...(section.children || [])].filter(
    r => r.tagName === 'TR' && !isPageBreakMarkerRow(r),
  )
  const targetIdx = rows.indexOf(targetRow)
  if (targetIdx <= 0) return []

  const active = new Map()
  for (let rowIdx = 0; rowIdx < targetIdx; rowIdx += 1) {
    const row = rows[rowIdx]
    let col = 0
    for (const cell of row.cells || []) {
      while (active.has(col)) col += 1
      const cSpan = getCellColSpan(cell)
      const rSpan = getCellRowSpan(cell)
      if (rSpan > 1) {
        const entry = {
          cell,
          ownerRow: row,
          ownerRowIdx: rowIdx,
          gridCol: col,
          colSpan: cSpan,
          originalRowSpan: rSpan,
          endRowIdx: rowIdx + rSpan - 1,
        }
        for (let c = col; c < col + cSpan; c += 1) active.set(c, entry)
      }
      col += cSpan
    }
    for (const [c, entry] of active.entries()) {
      if (entry.endRowIdx <= rowIdx) active.delete(c)
    }
  }

  const seen = new Set()
  const result = []
  for (const entry of active.values()) {
    if (seen.has(entry)) continue
    seen.add(entry)
    const rowsBefore = targetIdx - entry.ownerRowIdx
    const maxRemaining = rows.length - targetIdx
    const rowsRemaining = Math.min(entry.originalRowSpan - rowsBefore, maxRemaining)
    if (rowsRemaining > 0) {
      result.push({
        ...entry,
        rowsBefore,
        rowsRemaining,
        lastCoveredRow: rows[Math.min(rows.length - 1, entry.endRowIdx)],
      })
    }
  }
  result.sort((a, b) => a.gridCol - b.gridCol)
  return result
}

function findGroupHeadRow(element, activeSpans) {
  let groupHead = null
  if (activeSpans.length > 0) {
    groupHead = activeSpans.reduce(
      (earliest, span) => (span.ownerRowIdx < earliest.ownerRowIdx ? span : earliest),
      activeSpans[0],
    ).ownerRow
  } else if (element.hasAttribute?.('data-pms-merged-continuation')) {
    let cursor = prevElementSibling(element)
    while (cursor && cursor.tagName === 'TR') {
      if (isPageBreakMarkerRow(cursor)) return null
      if (!cursor.hasAttribute?.('data-pms-merged-continuation')) {
        groupHead = cursor
        break
      }
      cursor = prevElementSibling(cursor)
    }
  }
  if (!groupHead || groupHead === element) return null

  let guard = 0
  while (guard < 500) {
    guard += 1
    const parentSpans = findActiveRowSpansAt(groupHead)
    if (parentSpans.length > 0) {
      const earlier = parentSpans.reduce(
        (earliest, span) => (span.ownerRowIdx < earliest.ownerRowIdx ? span : earliest),
        parentSpans[0],
      ).ownerRow
      if (earlier && earlier !== groupHead) {
        groupHead = earlier
        continue
      }
    }
    if (groupHead.hasAttribute?.('data-pms-merged-continuation')) {
      const prev = prevElementSibling(groupHead)
      if (prev && prev.tagName === 'TR' && !isPageBreakMarkerRow(prev)) {
        groupHead = prev
        continue
      }
    }
    break
  }
  return groupHead
}

function findGroupEndBottom(groupHead, currentRow, activeSpans, view) {
  let maxBottom = currentRow.getBoundingClientRect().bottom + view.scrollY
  for (const span of activeSpans) {
    const rect = span.lastCoveredRow?.getBoundingClientRect?.()
    if (rect && rect.height > 0) {
      maxBottom = Math.max(maxBottom, rect.bottom + view.scrollY)
    }
  }
  let cursor = nextElementSibling(currentRow)
  while (cursor && cursor.tagName === 'TR' && cursor.hasAttribute?.('data-pms-merged-continuation')) {
    const rect = cursor.getBoundingClientRect?.()
    if (rect && rect.height > 0) {
      maxBottom = Math.max(maxBottom, rect.bottom + view.scrollY)
    }
    cursor = nextElementSibling(cursor)
  }
  return maxBottom
}

function createRowSpanClone(span) {
  const cloned = span.cell.cloneNode(true)
  cloned.removeAttribute?.(ORIG_ROWSPAN_ATTR)
  cloned.setAttribute?.(ROWSPAN_CLONE_ATTR, '1')
  setCellRowSpan(cloned, span.rowsRemaining)

  if (!span.cell.hasAttribute?.(ORIG_ROWSPAN_ATTR) && !span.cell.hasAttribute?.(ROWSPAN_CLONE_ATTR)) {
    span.cell.setAttribute?.(ORIG_ROWSPAN_ATTR, String(span.originalRowSpan))
  }
  setCellRowSpan(span.cell, span.rowsBefore)
  return cloned
}

function splitActiveRowSpansAt(targetRow, activeSpans) {
  if (!activeSpans?.length) return
  const spanByCol = new Map(activeSpans.map(span => [span.gridCol, span]))
  const existingCells = [...(targetRow.cells || [])]
  let domIdx = 0
  let col = 0

  while (domIdx < existingCells.length && spanByCol.size > 0) {
    const span = spanByCol.get(col)
    if (span) {
      targetRow.insertBefore(createRowSpanClone(span), existingCells[domIdx])
      spanByCol.delete(col)
      col += span.colSpan
    } else {
      const existing = existingCells[domIdx]
      domIdx += 1
      col += getCellColSpan(existing)
    }
  }

  if (spanByCol.size > 0) {
    const trailing = [...spanByCol.values()].sort((a, b) => a.gridCol - b.gridCol)
    for (const span of trailing) {
      targetRow.appendChild(createRowSpanClone(span))
    }
  }
}

function findFirstFollowingContent(candidates, startIndex, headerEl, view) {
  const isTableRow = headerEl.tagName === 'TR'
  const headerTable = headerEl.closest?.('table') || null
  const headerSection = headerEl.closest?.('section') || null

  for (let j = startIndex + 1; j < candidates.length; j += 1) {
    const cand = candidates[j]
    if (!cand.isConnected) continue
    if (isExplicitPageBreak(cand)) return null
    const rect = cand.getBoundingClientRect()
    if (rect.height <= 0) continue

    if (isTableRow) {
      if (cand.tagName !== 'TR' || cand.closest?.('table') !== headerTable) return null
      if (isKeepWithNextHeader(cand, view)) continue
      return cand
    }

    if ((cand.closest?.('section') || null) !== headerSection) return null
    if (headerTable && cand.closest?.('table') !== headerTable) return null
    if (isKeepWithNextHeader(cand, view)) continue
    if (cand.tagName === 'TR' && isHeaderRow(cand)) continue
    return cand
  }
  return null
}

function pullBackPrecedingHeaderChain(targetRow, currentBottom, pageStart, usableHeight, view) {
  if (targetRow.tagName !== 'TR') return targetRow
  let earliest = targetRow
  let cursor = prevElementSibling(targetRow)
  while (cursor && cursor.tagName === 'TR' && !isPageBreakMarkerRow(cursor) && isKeepWithNextHeader(cursor, view)) {
    const cursorTop = documentTop(cursor, view)
    if (cursorTop <= pageStart + 1 || isPrecededByPageBreakMarker(cursor)) break
    if ((currentBottom - cursorTop) > usableHeight * 0.85) break
    earliest = cursor
    cursor = prevElementSibling(cursor)
  }
  return earliest
}

/**
 * Chèn khoảng đệm trước dòng/khối bị tràn để mỗi trang bắt đầu ở bội số của
 * (chiều cao giấy + gap); lặp lại tiêu đề bảng ở đầu trang mới.
 */
export function paginateReportDocument(doc, paper, gap = PAGE_GAP) {
  const view = doc.defaultView
  const body = doc.body
  if (!view || !body) return { pageCount: 1, gap }

  doc.querySelectorAll(`.${SPACER_CLASS}, .${REPEAT_CLASS}`).forEach(node => node.remove())
  doc.querySelectorAll(`[${ROWSPAN_CLONE_ATTR}]`).forEach(node => node.remove())
  doc.querySelectorAll(`[${ORIG_ROWSPAN_ATTR}]`).forEach(node => {
    const orig = parseInt(node.getAttribute(ORIG_ROWSPAN_ATTR), 10)
    node.removeAttribute(ORIG_ROWSPAN_ATTR)
    if (Number.isFinite(orig) && orig > 1) setCellRowSpan(node, orig)
  })
  doc.querySelectorAll(`[${SPLIT_TABLE_ATTR}]`).forEach(node => node.removeAttribute(SPLIT_TABLE_ATTR))
  doc.querySelectorAll(`[${SPLIT_SECTION_ATTR}]`).forEach(node => node.removeAttribute(SPLIT_SECTION_ATTR))

  const bodyStyle = view.getComputedStyle(body)
  const marginTop = parseFloat(bodyStyle.paddingTop) || 0
  const marginBottom = parseFloat(bodyStyle.paddingBottom) || 0
  const pitch = pagePitch(paper, gap)
  const usableHeight = Math.max(0, paper.height - marginTop - marginBottom)
  const candidates = []
  collectBreakCandidates(body, view, candidates, usableHeight)

  let page = 0
  for (let i = 0; i < candidates.length; i += 1) {
    const element = candidates[i]
    if (!element.isConnected) continue

    const isPageBreak = isExplicitPageBreak(element)
    const rect = element.getBoundingClientRect()
    if (!isPageBreak && rect.height <= 0) continue

    const top = rect.top + view.scrollY
    const bottom = rect.bottom + view.scrollY

    // ENGINE-01: Chỉ tăng số trang khi phần tử thực sự đã sang vùng in của trang tiếp theo,
    // không nhảy qua vùng chết [contentEnd, nextPageStart) khiến dòng đè lên PAGE_GAP.
    while (pitch > 0 && top >= (page + 1) * pitch + marginTop - 0.5) page += 1

    const pageStart = page * pitch + marginTop
    const contentEnd = page * pitch + paper.height - marginBottom

    // ENGINE-13: Phần tử ngắt trang tường minh (.pms-page-break), kể cả khi height === 0.
    if (isPageBreak) {
      if (top > pageStart + 1) {
        const nextPage = page + 1
        const nextStart = nextPage * pitch + marginTop
        const initialHeight = nextStart - top
        const spacer = createSpacer(doc, element, initialHeight)
        const drift = nextStart - documentTop(element, view)
        if (Math.abs(drift) > 0.5) setSpacerHeight(spacer, initialHeight + drift)
        page = nextPage
      }
      continue
    }

    // Task 595: khối có data-pms-page-before luôn bắt đầu trang mới nếu không đứng sẵn ở đầu trang.
    const forcePageBefore = isPageBefore(element) && top > pageStart + 1 && !isPrecededByPageBreakMarker(element)
    const inDeadZone = top >= contentEnd - 0.5
    const overflows = bottom > contentEnd + 0.1
    let needsBreak = forcePageBefore || inDeadZone || overflows
    let breakTarget = element

    // ENGINE-04: Không để tiêu đề nhóm / mục đứng mồ côi cuối trang khi dòng nội dung đầu tiên bị đẩy sang trang sau.
    if (!needsBreak && top > pageStart + 1 && !isPrecededByPageBreakMarker(element) && isKeepWithNextHeader(element, view)) {
      const firstContent = findFirstFollowingContent(candidates, i, element, view)
      if (firstContent) {
        const firstBottom = firstContent.getBoundingClientRect().bottom + view.scrollY
        if (firstBottom > contentEnd + 0.1 && (firstBottom - top) <= usableHeight * 0.85) {
          needsBreak = true
          breakTarget = element
        }
      }
    }

    if (!needsBreak) continue

    // Chặn vòng lặp vô hạn với phần tử đơn lẻ cao hơn usableHeight đang đứng sẵn ở đầu trang.
    if (!inDeadZone && (top <= pageStart + 1 || isPrecededByPageBreakMarker(element))) continue

    // ENGINE-06: Xử lý cả data-pms-merged-continuation lẫn <td rowspan="N"> thô.
    if (breakTarget === element && element.tagName === 'TR') {
      const activeSpans = findActiveRowSpansAt(element)
      const groupHead = findGroupHeadRow(element, activeSpans)
      if (groupHead) {
        const headTop = documentTop(groupHead, view)
        const headers = headerRowsFor(groupHead)
        const repeatedHeaderHeight = headers.reduce((sum, row) => sum + (row.getBoundingClientRect?.().height ?? 0), 0)
        const headAtTop = headTop <= pageStart + 1 || isPrecededByPageBreakMarker(groupHead)
        const groupEndBottom = findGroupEndBottom(groupHead, element, activeSpans, view)
        const totalGroupHeight = Math.max(bottom - headTop, groupEndBottom - headTop)
        const maxSinglePageSpan = Math.max(0, usableHeight - repeatedHeaderHeight)
        const exceedsOnePage = totalGroupHeight > maxSinglePageSpan + 0.5

        if (!headAtTop && !exceedsOnePage) {
          breakTarget = groupHead
          breakTarget = pullBackPrecedingHeaderChain(breakTarget, bottom, pageStart, usableHeight, view)
        } else {
          // Nhóm đã ở đầu trang hoặc lớn hơn 1 trang: tách sạch tại `element`, cắt và nhân bản các ô rowspan sang trang mới.
          if (activeSpans.length > 0) splitActiveRowSpansAt(element, activeSpans)
          breakTarget = element
        }
      }
    }

    const breakTop = documentTop(breakTarget, view)
    const nextPage = page + 1
    const nextStart = nextPage * pitch + marginTop
    const initialSpacerHeight = nextStart - breakTop
    const spacer = createSpacer(doc, breakTarget, initialSpacerHeight)

    // ENGINE-11: Không chèn bản sao <thead> vào bên trong <tfoot>.
    const repeatedHeaders = []
    if (breakTarget.tagName === 'TR' && !breakTarget.closest?.('tfoot')) {
      for (const header of headerRowsFor(breakTarget)) {
        const clone = cloneHeaderRow(header, view)
        breakTarget.parentNode.insertBefore(clone, breakTarget)
        repeatedHeaders.push(clone)
      }
    }

    // ENGINE-12: Đo drift SAU khi đã chèn cả spacer lẫn dòng <thead> lặp lại.
    const sumHeaderHeights = repeatedHeaders.reduce((sum, row) => sum + (row.getBoundingClientRect?.().height ?? 0), 0)
    const measuredHeaderSpan = repeatedHeaders.length > 0
      ? documentTop(breakTarget, view) - documentTop(repeatedHeaders[0], view)
      : 0
    const repeatedHeaderHeight = repeatedHeaders.length > 0
      ? (measuredHeaderSpan > 0 ? measuredHeaderSpan : sumHeaderHeights)
      : 0
    const drift = (nextStart + repeatedHeaderHeight) - documentTop(breakTarget, view)
    if (Math.abs(drift) > 0.5) setSpacerHeight(spacer, initialSpacerHeight + drift)

    page = nextPage
  }

  const pageCount = pageCountFor(doc.documentElement.scrollHeight, paper, gap)
  body.style.setProperty('min-height', `${pageCount * pitch - gap}px`, 'important')
  return { pageCount, gap, marginTop, marginBottom }
}

export function viewerStyles(paper, gap = PAGE_GAP) {
  const height = paper.height
  return `
    html { background: repeating-linear-gradient(to bottom, #ffffff 0, #ffffff ${height}px, transparent ${height}px, transparent ${height + gap}px) !important; overflow: hidden !important; overflow-x: clip !important; }
    body { background: transparent !important; box-sizing: border-box !important; margin: 0 !important; max-width: 100% !important; overflow-x: clip !important; }
    table[${SPLIT_TABLE_ATTR}], [${SPLIT_SECTION_ATTR}], tr.${SPACER_CLASS} { background: transparent !important; box-shadow: none !important; }
    .pms-booking-ref[data-pms-booking]:not([data-pms-booking=""]) { cursor: pointer; }
    .pms-booking-ref[data-pms-booking]:not([data-pms-booking=""]):hover { color: #0369a1; text-decoration: underline; }
    .pms-drill-ref[data-pms-drill]:not([data-pms-drill=""]) { cursor: pointer; }
    .pms-drill-ref[data-pms-drill]:not([data-pms-drill=""]):hover { color: #0369a1; text-decoration: underline; }
  `
}

/** CSS in theo đúng phân trang xem trước; pageIndex chỉ in một trang. */
export function printStyles(paper, padding, pageIndex = null) {
  const singlePage = pageIndex === null ? '' : `
      html { height: ${paper.height}px !important; overflow: hidden !important; }
      body { height: ${(pageIndex + 1) * paper.height}px !important; overflow: hidden !important; margin-top: -${pageIndex * paper.height}px !important; }
  `
  return `
    @page { size: ${paper.widthMm}mm ${paper.heightMm}mm; margin: 0; }
    @media print {
      html, body { background: #ffffff !important; max-width: 100% !important; overflow: visible !important; overflow-x: clip !important; }
      body { margin: 0 !important; min-height: 0 !important; box-sizing: border-box !important; padding: ${padding.top}px ${padding.right}px ${padding.bottom}px ${padding.left}px !important; }
      tr { page-break-inside: auto !important; }
      thead { display: table-row-group !important; }
      tfoot { display: table-row-group !important; }
      .${PAGE_BREAK_CLASS} { break-after: auto !important; page-break-after: auto !important; break-before: auto !important; page-break-before: auto !important; }
      ${singlePage}
    }
  `
}
