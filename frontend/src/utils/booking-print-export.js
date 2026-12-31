// Dòng 444: danh sách mẫu in của đăng ký. Không ghi tên đơn vị (Galliot, Sales Tulip...) vì mẫu dùng chung
// cho nhiều khách sạn. fileName dùng để đặt tên file khi xuất: tên mẫu + BK + số BK.
export const BOOKING_PRINT_TEMPLATES = [
  { value: 'confirmation_vn', label: 'In xác nhận đặt phòng VN', fileName: 'Xac_nhan_dat_phong_VN' },
  { value: 'confirmation_eng', label: 'In xác nhận đặt phòng ENG', fileName: 'Xac_nhan_dat_phong_ENG' },
  { value: 'registration_card', label: 'Phiếu đăng ký khách (Registration Card)', fileName: 'Phieu_dang_ky_khach' },
  { value: 'proforma_invoice', label: 'Bảng kê dịch vụ / Hóa đơn tạm (Temporary Invoice)', fileName: 'Bang_ke_dich_vu' },
  { value: 'receipt', label: 'Phiếu thu / Biên nhận (Receipt)', fileName: 'Phieu_thu' },
]

export function printExportFileName(type, bookingCode) {
  const tpl = BOOKING_PRINT_TEMPLATES.find(t => t.value === type) || BOOKING_PRINT_TEMPLATES[0]
  const code = String(bookingCode || '').trim().replace(/[\\/:*?"<>|\s]+/g, '')
  if (!code) return tpl.fileName
  return /^BK[_-]?\d/i.test(code) ? `${tpl.fileName}_${code}` : `${tpl.fileName}_BK_${code}`
}

// Thuộc tính hiển thị cần giữ khi chuyển tờ in (đang dùng class Tailwind) sang HTML có style trực tiếp để xuất file
const EXPORT_STYLE_PROPS = [
  'font-size', 'font-weight', 'font-style', 'text-align', 'vertical-align', 'text-transform', 'text-decoration-line',
  'color', 'background-color', 'padding-top', 'padding-right', 'padding-bottom', 'padding-left', 'white-space',
]
const BORDER_SIDES = ['top', 'right', 'bottom', 'left']

// Tailwind v4 trả màu dạng oklch(): trình xuất PDF / Word / Excel không đọc được (mất viền, mất nền) nên đổi về rgb
const colorCache = new Map()
let colorCtx = null
function toRgb(value) {
  if (!/oklch|oklab|lab\(|lch\(|color\(/.test(value)) return value
  if (colorCache.has(value)) return colorCache.get(value)
  let out = value
  try {
    colorCtx = colorCtx || Object.assign(document.createElement('canvas'), { width: 1, height: 1 }).getContext('2d', { willReadFrequently: true })
    colorCtx.clearRect(0, 0, 1, 1)
    colorCtx.fillStyle = value
    colorCtx.fillRect(0, 0, 1, 1)
    const [r, g, b, a] = colorCtx.getImageData(0, 0, 1, 1).data
    out = a === 0 ? 'transparent' : `rgb(${r}, ${g}, ${b})`
  } catch {
    // giữ nguyên
  }
  colorCache.set(value, out)
  return out
}

function inlineStyle(source, target) {
  const cs = window.getComputedStyle(source)
  const parts = []
  for (const prop of EXPORT_STYLE_PROPS) {
    let value = cs.getPropertyValue(prop)
    if (!value) continue
    if (prop.includes('color')) value = toRgb(value)
    if (prop === 'background-color' && /rgba\(0, 0, 0, 0\)|transparent/.test(value)) continue
    if (prop === 'text-decoration-line' && value === 'none') continue
    parts.push(`${prop}:${value}`)
  }
  for (const side of BORDER_SIDES) {
    const width = cs.getPropertyValue(`border-${side}-width`)
    const style = cs.getPropertyValue(`border-${side}-style`)
    if (style && style !== 'none' && parseFloat(width) > 0) {
      parts.push(`border-${side}:${width} ${style} ${toRgb(cs.getPropertyValue(`border-${side}-color`))}`)
    }
  }
  const tag = source.tagName
  if (tag === 'TABLE') parts.push('border-collapse:collapse', 'width:100%')
  if (tag === 'TD' || tag === 'TH') {
    const width = source.getAttribute('width') || source.style.width
    if (width) parts.push(`width:${width}`)
  }
  target.setAttribute('style', parts.join(';'))
  target.removeAttribute('class')
}

async function imageToDataUrl(img) {
  try {
    if (!img.complete || !img.naturalWidth) return ''
    const canvas = document.createElement('canvas')
    const ratio = Math.min(1, 65 / img.naturalHeight)
    canvas.width = Math.max(1, Math.round(img.naturalWidth * ratio))
    canvas.height = Math.max(1, Math.round(img.naturalHeight * ratio))
    canvas.getContext('2d').drawImage(img, 0, 0, canvas.width, canvas.height)
    return canvas.toDataURL('image/png')
  } catch {
    return ''
  }
}

// Sao chép tờ in đang xem, gắn style trực tiếp, bỏ phần không in (no-print) và chuyển logo sang data URL
export async function buildPrintExportHtml(paper) {
  const clone = paper.cloneNode(true)
  const sources = [paper, ...paper.querySelectorAll('*')]
  const targets = [clone, ...clone.querySelectorAll('*')]
  const removals = []
  const rowLayouts = []
  for (let i = 0; i < sources.length; i++) {
    const src = sources[i]
    const dst = targets[i]
    if (src.classList?.contains('no-print') || window.getComputedStyle(src).display === 'none') {
      removals.push(dst)
      continue
    }
    if (src.tagName === 'IMG') {
      const dataUrl = await imageToDataUrl(src)
      if (!dataUrl) { removals.push(dst); continue }
      dst.setAttribute('src', dataUrl)
      dst.setAttribute('height', '65')
    }
    inlineStyle(src, dst)
    const cs = window.getComputedStyle(src)
    const visibleChildren = [...src.children].filter(c => window.getComputedStyle(c).display !== 'none' && !c.classList.contains('no-print'))
    const isRow = (/flex/.test(cs.display) && !cs.flexDirection.startsWith('column')) || (/grid/.test(cs.display) && cs.gridTemplateColumns.split(' ').length > 1)
    if (isRow && visibleChildren.length > 1 && src.children.length === visibleChildren.length && !['TR', 'TD', 'TH', 'TABLE'].includes(src.tagName)) {
      const total = src.getBoundingClientRect().width || 1
      const tops = new Set(visibleChildren.map(c => Math.round(c.getBoundingClientRect().top)))
      // Chỉ đổi khi các phần tử con thực sự nằm trên cùng một hàng
      if (tops.size === 1) rowLayouts.push({ dst, widths: visibleChildren.map(c => Math.round(c.getBoundingClientRect().width / total * 100)) })
    }
  }
  removals.forEach(el => el.remove())
  // Khối flex / grid xếp ngang (vd 2 khung Thông tin chuyển khoản / xuất hóa đơn) đổi thành bảng 1 dòng
  // vì trình xuất PDF / Word không hỗ trợ flex
  for (const { dst, widths } of rowLayouts) {
    if (!dst.isConnected && !clone.contains(dst)) continue
    const table = document.createElement('table')
    table.setAttribute('style', 'width:100%;border-collapse:separate;border-spacing:0')
    const tr = document.createElement('tr')
    const tbody = document.createElement('tbody')
    const children = [...dst.children]
    children.forEach((child, idx) => {
      const td = document.createElement('td')
      const gap = idx < children.length - 1 ? 'padding-right:12px;' : ''
      td.setAttribute('style', `vertical-align:top;${gap}width:${widths[idx] || Math.round(100 / children.length)}%`)
      td.appendChild(child)
      tr.appendChild(td)
    })
    tbody.appendChild(tr)
    table.appendChild(tbody)
    dst.appendChild(table)
  }
  clone.removeAttribute('style')
  return clone.innerHTML
}
