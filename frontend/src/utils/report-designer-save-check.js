// Mẫu đang dùng có thể chứa nội dung mà trình thiết kế không dựng lại được (HTML được sửa bằng migration, không qua trình thiết kế).
// Bấm lưu là HTML đó bị ghi đè, nên cần chỉ ra phần sẽ mất trước khi lưu. Hàm thuần, chỉ đọc.

const BLOCK_TAG = /<\/?(?:div|p|td|th|tr|table|thead|tbody|tfoot|h[1-6]|br|hr|li|ul|ol|section|header|footer)\b[^>]*>/gi
const PART = /\{\{.*?\}\}|[\p{L}\p{N}%]+/gu
const CONTROL_FIELD = /^\{\{\{?(?:[#/^!>]|else\b)/
const ENTITIES = { nbsp: ' ', amp: '&', lt: '<', gt: '>', quot: '"' }

/** Các dòng chữ in ra được trong HTML, gồm cả trường dữ liệu {{...}}. */
export const printedLines = html => String(html || '')
  .replace(/<style\b[\s\S]*?<\/style>|<script\b[\s\S]*?<\/script>|<!--[\s\S]*?-->/gi, ' ')
  .replace(/\{\{[\s\S]*?\}\}/g, field => (CONTROL_FIELD.test(field.replace(/\s+/g, '')) ? ' ' : field.replace(/\s+/g, '')))
  .replace(BLOCK_TAG, '\n')
  .replace(/<[^>]+>/g, '')
  .replace(/&(nbsp|amp|lt|gt|quot);/g, (_, name) => ENTITIES[name])
  .replace(/&#(\d+);/g, (_, code) => String.fromCodePoint(Number(code)))
  .split('\n').map(line => line.replace(/\s+/g, ' ').trim()).filter(line => line.match(PART))

const countOf = values => values.reduce((counts, value) => counts.set(value, (counts.get(value) || 0) + 1), new Map())
const partsOf = lines => lines.flatMap(line => line.match(PART))

/** Dòng có trong `savedHtml` nhưng có chữ hoặc trường bị thiếu trong `nextHtml`. Đổi cách chia dòng không tính là mất. */
export const findLostLines = (savedHtml, nextHtml) => {
  const saved = printedLines(savedHtml)
  const next = printedLines(nextHtml)
  const nextParts = countOf(partsOf(next))
  const short = new Set([...countOf(partsOf(saved))].filter(([part, count]) => (nextParts.get(part) || 0) < count).map(([part]) => part))
  const matched = countOf(next)
  const lost = saved.filter(line => {
    const left = matched.get(line) || 0
    if (left) matched.set(line, left - 1)
    return !left && line.match(PART).some(part => short.has(part))
  })
  return [...new Set(lost)]
}

/** Bỏ giá trị rỗng: bấm chọn một ô sẽ thêm các thuộc tính rỗng vào ô đó, không phải là người dùng đã sửa. */
export const withoutEmptyValues = value => {
  if (Array.isArray(value)) return value.map(item => withoutEmptyValues(item) ?? null)
  if (!value || typeof value !== 'object') return value === '' || value === null ? undefined : value
  const entries = Object.entries(value).map(([key, item]) => [key, withoutEmptyValues(item)]).filter(([, item]) => item !== undefined)
  return entries.length ? Object.fromEntries(entries.sort(([a], [b]) => (a < b ? -1 : 1))) : undefined
}

const readTextLook = async (html, css, width) => {
  const frame = document.createElement('iframe')
  frame.setAttribute('sandbox', 'allow-same-origin') // chỉ đo, không chạy script trong mẫu
  frame.style.cssText = `position:fixed;left:-99999px;top:0;border:0;visibility:hidden;width:${width}px;height:1200px`
  try {
    await new Promise(resolve => {
      frame.onload = resolve
      frame.srcdoc = `<!doctype html><html><head><style>${css || ''}</style></head><body>${html || ''}</body></html>`
      document.body.append(frame)
    })
    const doc = frame.contentDocument
    const walker = doc.createTreeWalker(doc.body, NodeFilter.SHOW_TEXT)
    const look = []
    while (walker.nextNode()) {
      const node = walker.currentNode
      const text = node.data.replace(/\s+/g, ' ').trim()
      if (!text || ['STYLE', 'SCRIPT'].includes(node.parentElement.tagName)) continue
      const range = doc.createRange()
      range.selectNodeContents(node)
      const rect = range.getBoundingClientRect()
      const style = frame.contentWindow.getComputedStyle(node.parentElement)
      look.push({ text, x: rect.left, y: rect.top, font: [style.fontSize, style.fontWeight, style.fontStyle, style.color].join() })
    }
    return look
  } finally {
    frame.remove()
  }
}

/** Hai bản HTML có hiển thị khác nhau (vị trí, cỡ chữ, đậm nhạt, màu) khi dựng trên trình duyệt không. */
export const looksDifferent = async (savedHtml, nextHtml, css, width) => {
  const [saved, next] = await Promise.all([readTextLook(savedHtml, css, width), readTextLook(nextHtml, css, width)])
  return saved.length !== next.length || saved.some((item, i) => item.text !== next[i].text || item.font !== next[i].font
    || Math.abs(item.x - next[i].x) > 1.5 || Math.abs(item.y - next[i].y) > 1.5)
}
