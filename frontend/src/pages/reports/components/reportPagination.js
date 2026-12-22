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
const SPLIT_TABLE_ATTR = 'data-pms-split-table'
const SPLIT_SECTION_ATTR = 'data-pms-split-section'
const KEEP_TOGETHER_ATTR = 'data-pms-keep-together'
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
const BLOCK_SELECTOR = 'tr, table, div, p, h1, h2, h3, h4, h5, h6, ul, ol, section, hr'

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

const isHeaderRow = row => row.parentElement?.tagName === 'THEAD'
  || (row.cells.length > 0 && [...row.cells].every(cell => cell.tagName === 'TH'))

function headerRowsFor(row) {
  const table = row.closest('table')
  if (!table || isHeaderRow(row)) return []
  const rows = [...table.rows].filter(item => item.closest('table') === table)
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
    if (child.tagName === 'TR') {
      output.push(child)
    } else if (child.hasAttribute?.(KEEP_TOGETHER_ATTR) && (child.getBoundingClientRect?.().height ?? 0) <= usableHeight) {
      output.push(child)
    } else if (TABLE_SECTION_TAGS.has(child.tagName)) {
      collectBreakCandidates(child, view, output, usableHeight)
    } else if (!['flex', 'inline-flex', 'grid', 'inline-grid'].includes(style.display) && child.querySelector(BLOCK_SELECTOR)) {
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

  const rowBg = view.getComputedStyle(header)?.getPropertyValue('background-color')?.trim()
  const sectionBg = header.parentElement ? view.getComputedStyle(header.parentElement)?.getPropertyValue('background-color')?.trim() : ''
  const fallbackBg = !isTransparentColor(rowBg) ? rowBg : (!isTransparentColor(sectionBg) ? sectionBg : '')

  const sourceCells = [...(header.cells || [])]
  const cloneCells = [...(clone.cells || [])]
  for (let index = 0; index < Math.min(sourceCells.length, cloneCells.length); index += 1) {
    const computed = view.getComputedStyle(sourceCells[index])
    if (!computed) continue
    for (const property of HEADER_STYLE_PROPERTIES) {
      let value = computed.getPropertyValue(property)?.trim()
      if (property === 'background-color' && isTransparentColor(value) && fallbackBg) {
        value = fallbackBg
      }
      if (value) cloneCells[index].style.setProperty(property, value)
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

    const cell = doc.createElement('td')
    cell.colSpan = Math.max(1, ...[...(table?.rows || [])].map(row => [...row.cells].reduce((sum, item) => sum + (item.colSpan || 1), 0)))
    cell.style.setProperty('padding', '0', 'important')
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

/**
 * Chèn khoảng đệm trước dòng/khối bị tràn để mỗi trang bắt đầu ở bội số của
 * (chiều cao giấy + gap); lặp lại tiêu đề bảng ở đầu trang mới.
 */
export function paginateReportDocument(doc, paper, gap = PAGE_GAP) {
  const view = doc.defaultView
  const body = doc.body
  if (!view || !body) return { pageCount: 1, gap }

  doc.querySelectorAll(`.${SPACER_CLASS}, .${REPEAT_CLASS}`).forEach(node => node.remove())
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
  for (const element of candidates) {
    if (!element.isConnected) continue
    const rect = element.getBoundingClientRect()
    if (rect.height <= 0) continue
    const top = rect.top + view.scrollY
    const bottom = rect.bottom + view.scrollY
    while (top >= page * pitch + paper.height - marginBottom) page += 1
    const pageStart = page * pitch + marginTop
    if (bottom <= page * pitch + paper.height - marginBottom + 0.5 || top <= pageStart + 1) continue

    let breakTarget = element
    if (element.tagName === 'TR' && element.hasAttribute('data-pms-merged-continuation')) {
      let groupHead = element.previousElementSibling
      while (groupHead && groupHead.tagName === 'TR' && groupHead.hasAttribute('data-pms-merged-continuation')) {
        groupHead = groupHead.previousElementSibling
      }
      if (!groupHead || groupHead.tagName !== 'TR') continue
      const headTop = documentTop(groupHead, view)
      if (headTop <= pageStart + 1) continue
      breakTarget = groupHead
    }

    const breakTop = documentTop(breakTarget, view)
    const nextStart = (page + 1) * pitch + marginTop
    const spacer = createSpacer(doc, breakTarget, nextStart - breakTop)
    const drift = nextStart - documentTop(breakTarget, view)
    if (Math.abs(drift) > 0.5) setSpacerHeight(spacer, nextStart - breakTop + drift)

    if (breakTarget.tagName === 'TR') {
      for (const header of headerRowsFor(breakTarget)) {
        breakTarget.parentNode.insertBefore(cloneHeaderRow(header, view), breakTarget)
      }
    }
    page += 1
  }

  const pageCount = pageCountFor(doc.documentElement.scrollHeight, paper, gap)
  body.style.setProperty('min-height', `${pageCount * pitch - gap}px`, 'important')
  return { pageCount, gap, marginTop, marginBottom }
}

export function viewerStyles(paper, gap = PAGE_GAP) {
  const height = paper.height
  return `
    html { background: repeating-linear-gradient(to bottom, #ffffff 0, #ffffff ${height}px, transparent ${height}px, transparent ${height + gap}px) !important; overflow: hidden !important; }
    body { background: transparent !important; box-sizing: border-box !important; margin: 0 !important; }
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
      html, body { background: #ffffff !important; }
      body { margin: 0 !important; min-height: 0 !important; box-sizing: border-box !important; padding: ${padding.top}px ${padding.right}px ${padding.bottom}px ${padding.left}px !important; }
      tr { page-break-inside: auto !important; }
      thead { display: table-row-group !important; }
      ${singlePage}
    }
  `
}
