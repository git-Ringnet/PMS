// Tính toán cho khung trang của trình thiết kế báo cáo: thước, lề, vạch hết trang và dữ liệu mẫu.
// Hàm thuần, không đụng tới phần dựng HTML của mẫu.

export const PX_PER_MM = 96 / 25.4
const MIN_CONTENT_MM = 30

/** Lề mới (mm, số nguyên vì bảng templates lưu số nguyên), luôn chừa vùng in tối thiểu. */
export const clampMargin = (value, paperMm, oppositeMm) => {
  const max = Math.max(0, Math.floor(paperMm - (Number(oppositeMm) || 0) - MIN_CONTENT_MM))
  return Math.min(max, Math.max(0, Math.round(Number(value) || 0)))
}

/** Vạch thước: thu nhỏ thì bớt vạch và bớt số để không dính nhau. */
export const rulerTicks = (lengthMm, zoom = 1) => {
  const step = zoom >= 0.6 ? 1 : 5
  const labelStep = zoom >= 0.45 ? 10 : 20
  const ticks = []
  for (let mm = 0; mm <= Math.floor(lengthMm); mm += step) {
    ticks.push({ mm, size: mm % 10 === 0 ? 9 : mm % 5 === 0 ? 6 : 3, label: mm > 0 && mm % labelStep === 0 ? String(mm) : '' })
  }
  return ticks
}

/** Vị trí (mm từ mép trên) nơi mỗi trang giấy hết chỗ, khi nội dung chạy liền một mạch. */
export const pageEndPositions = (contentHeightMm, paperHeightMm, marginTop, marginBottom) => {
  const capacity = paperHeightMm - marginTop - marginBottom
  if (capacity <= 0) return []
  const contentEnd = contentHeightMm - marginBottom
  const ends = []
  for (let end = marginTop + capacity; end < contentEnd - 0.5 && ends.length < 50; end += capacity) ends.push(end)
  return ends
}

// ---------------------------------------------------------------- Dữ liệu mẫu
const TOKEN = /\{\{\s*([a-zA-Z0-9_.]+(?:\|[^}]*)?)\s*\}\}/g
const ROW_TOKEN = /^(row|item|service|room|payment)\./
// Giá trị theo nhóm chỉ tính được khi dựng cả báo cáo, nên trên trang vẫn hiện tên trường.
const GROUP_TOKEN = /^group\./

export const tokensIn = text => [...new Set([...String(text || '').matchAll(TOKEN)].map(match => match[1]))]

const tableBlocks = blocks => (blocks || []).flatMap(block => [
  ...(block.type === 'table' && !block.isNew ? [block] : []),
  ...(block.columns || []).flatMap(column => tableBlocks(column.blocks)),
])

/**
 * Lấy giá trị mẫu bằng chính chức năng xem trước: gửi một trang chỉ gồm các trường đang dùng,
 * nên số tiền, ngày, logo được định dạng y như bản in và không cần thêm API.
 */
export const buildSampleProbe = (contentHtml, blocks) => {
  const tokens = tokensIn(contentHtml)
  const single = tokens.filter(token => !ROW_TOKEN.test(token) && !GROUP_TOKEN.test(token))
  const sources = [...new Set(tableBlocks(blocks).map(block => block.dataSource).filter(Boolean))]
  const rowTokens = tokens.filter(token => ROW_TOKEN.test(token))
  const html = single.map((token, i) => `<div data-sample="${i}">{{${token}}}</div>`).join('')
    + (rowTokens.length ? sources.map((source, i) => `<table data-sample-source="${i}"><tbody><tr class="pms-detail-row" data-source="${source}">${
      rowTokens.map((token, t) => `<td data-sample-row="${t}">{{${token}}}</td>`).join('')}</tr></tbody></table>`).join('') : '')
  return { html, single, sources, rowTokens }
}

// Dữ liệu được chèn thẳng vào trang thiết kế nên bỏ mọi thứ có thể chạy lệnh.
const cleanElement = root => {
  root.querySelectorAll('script, iframe, object, embed, link, meta, style').forEach(element => element.remove())
  root.querySelectorAll('*').forEach(element => [...element.attributes].forEach(({ name, value }) => {
    if (/^on/i.test(name) || /^(srcdoc|action|formaction)$/i.test(name) || /^\s*(javascript|vbscript):/i.test(value)) element.removeAttribute(name)
  }))
}

export const readSampleProbe = (html, probe, maxRows = 5) => {
  const doc = new DOMParser().parseFromString(html, 'text/html')
  cleanElement(doc.body)
  const values = {}
  doc.querySelectorAll('[data-sample]').forEach(element => { values[probe.single[Number(element.dataset.sample)]] = element.innerHTML })
  const rows = {}
  probe.sources.forEach((source, i) => {
    const table = doc.querySelector(`[data-sample-source="${i}"]`)
    rows[source] = [...(table?.rows || [])].slice(0, maxRows).map(row => Object.fromEntries(
      [...row.querySelectorAll('[data-sample-row]')].map(cell => [probe.rowTokens[Number(cell.dataset.sampleRow)], cell.innerHTML]),
    ))
  })
  return { values, rows }
}

/** Thay {{trường}} bằng giá trị mẫu; trường chưa có giá trị thì giữ nguyên tên để còn nhận ra. */
export const fillSample = (text, sample, source = '', rowIndex = 0) => {
  const value = String(text ?? '')
  if (!sample) return value
  const row = sample.rows[source]?.[rowIndex]
  return value.replace(TOKEN, (raw, token) => {
    const found = ROW_TOKEN.test(token) ? row?.[token] : sample.values[token]
    return found === undefined ? raw : found
  })
}

// ---------------------------------------------------------------- Khung nhìn giống bản in
/** Kiểu ô gốc của bảng khi in, trùng với phần dựng bảng trong trình thiết kế. */
export const printCellBase = (block, isHeader) => {
  if (block.tableClassName) return 'padding: 4px 6px; border: 1px solid #718096;'
  const style = block.tableStyle || 'grid'
  const bottom = isHeader ? '2px solid #cbd5e1' : '1px solid #e2e8f0'
  if (style === 'grid') return `padding: 6px 8px; border-bottom: ${bottom}; border-right: 1px solid ${isHeader ? '#cbd5e1' : '#e2e8f0'};`
  if (style === 'horizontal') return `padding: 6px 8px; border-bottom: ${bottom};`
  return 'padding: 6px 8px; border: none;'
}

/** CSS nền của bản in, đặt trước CSS của mẫu để mẫu vẫn ghi đè được như khi in. */
export const PRINT_VIEW_BASE_CSS = `
/* Khối gốc: bỏ CSS chung của phần mềm (độ ưu tiên 0 nên CSS của mẫu vẫn thắng). */
:where(.source-view), :where(.source-view *) { all: revert; }
.template-preview-canvas { font-family: "Segoe UI", Roboto, Helvetica, Arial, sans-serif; color: #1e293b; font-size: 13px; line-height: 1.5; }
.template-preview-canvas table { width: 100%; border-collapse: collapse; margin: 0; }
.template-preview-canvas th, .template-preview-canvas td { padding: 8px 10px; text-align: left; border-bottom: 1px solid #e2e8f0; font-size: inherit; color: inherit; font-weight: inherit; }
.template-preview-canvas th { background-color: #f8fafc; font-weight: bold; color: #475569; }
.template-preview-canvas h1 { font-size: 2em; font-weight: bold; margin: 0.67em 0; }
.template-preview-canvas h2 { font-size: 1.5em; font-weight: bold; margin: 0.83em 0; }
.template-preview-canvas h3 { font-size: 1.17em; font-weight: bold; margin: 1em 0; }
.template-preview-canvas h4 { font-weight: bold; margin: 1.33em 0; }
.template-preview-canvas p { margin: 1em 0; }
.template-preview-canvas img { display: inline; vertical-align: baseline; }
/* Tên trường trong ô được xuống dòng ở bất kỳ chỗ nào để bảng luôn nằm gọn trong trang. */
.template-preview-canvas .source-view .source-token { white-space: normal; word-break: break-all; }
/* Bản in chừa 10px trên và dưới bảng, trừ bảng nằm trong ba vùng của báo cáo; khối gốc hiện HTML thật nên phải theo đúng như vậy. */
.template-preview-canvas table:where(.source-view table) { margin-top: 10px; margin-bottom: 10px; }
.template-preview-canvas :is(.report-header-band, .report-detail-band, .report-footer-band) table:where(.source-view table) { margin-top: 0; margin-bottom: 0; }
`
