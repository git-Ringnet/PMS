/**
 * Dòng 301: copy vùng dữ liệu từ Excel rồi dán (Ctrl+V) vào bảng Thông tin khách trong phòng.
 * Dán từ ô đang chọn: mỗi dòng Excel điền vào một khách kế tiếp, mỗi cột Excel điền sang cột đang hiển thị kế tiếp.
 */

/** Đọc dữ liệu clipboard dạng TSV của Excel (hỗ trợ ô có xuống dòng / dấu nháy kép). */
export function parseClipboardTable(text) {
  const src = String(text ?? '').replace(/\r\n?/g, '\n')
  const rows = []
  let row = []
  let cell = ''
  let i = 0
  let quoted = false
  while (i < src.length) {
    const ch = src[i]
    if (quoted) {
      if (ch === '"' && src[i + 1] === '"') { cell += '"'; i += 2; continue }
      if (ch === '"') { quoted = false; i++; continue }
      cell += ch; i++; continue
    }
    if (ch === '"' && cell === '') { quoted = true; i++; continue }
    if (ch === '\t') { row.push(cell); cell = ''; i++; continue }
    if (ch === '\n') { row.push(cell); rows.push(row); row = []; cell = ''; i++; continue }
    cell += ch; i++
  }
  if (cell !== '' || row.length) { row.push(cell); rows.push(row) }
  return rows
}

/** Chỉ xử lý dán nhiều ô; dán một ô đơn lẻ để trình duyệt dán bình thường vào ô đang nhập. */
export function isMultiCellPaste(text) {
  const t = String(text ?? '').replace(/\r\n?/g, '\n').replace(/\n+$/, '')
  return t.includes('\t') || t.includes('\n')
}

const DATE_KEYS = ['dob', 'id_issue_date', 'passport_expiry', 'temp_residence_to', 'entry_date', 'visa_expiry_date']
const READONLY_KEYS = ['room_number']

function fold(value) {
  return String(value ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/đ/g, 'd').replace(/Đ/g, 'D')
    .toLowerCase().replace(/\s+/g, ' ').trim()
}

function bare(value) {
  return fold(value).replace(/[.\s]/g, '')
}

function toIsoDate(raw) {
  const s = String(raw).trim()
  let y, m, d
  let match = s.match(/^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$/)
  if (match) { d = +match[1]; m = +match[2]; y = +match[3] }
  match = match || null
  const iso = s.match(/^(\d{4})-(\d{1,2})-(\d{1,2})/)
  if (!y && iso) { y = +iso[1]; m = +iso[2]; d = +iso[3] }
  if (!y) return null
  const dt = new Date(Date.UTC(y, m - 1, d))
  if (dt.getUTCFullYear() !== y || dt.getUTCMonth() !== m - 1 || dt.getUTCDate() !== d) return null
  return `${y}-${String(m).padStart(2, '0')}-${String(d).padStart(2, '0')}`
}

function matchOption(options, raw) {
  const key = fold(raw)
  return (options || []).find(o => [o.value, o.label, o.code, ...(o.names || [])].some(v => v !== undefined && v !== null && fold(v) === key))
}

/**
 * Chuẩn hóa giá trị một ô dán theo loại cột.
 * @returns {{ok: true, value: string} | {ok: false, empty?: boolean}}
 */
export function normalizePastedValue(key, raw, catalogs = {}) {
  const text = String(raw ?? '').trim()
  if (text === '') return { ok: false, empty: true }
  if (READONLY_KEYS.includes(key)) return { ok: false, readonly: true }
  if (DATE_KEYS.includes(key)) {
    const iso = toIsoDate(text)
    return iso ? { ok: true, value: iso } : { ok: false }
  }
  if (key === 'title') {
    const found = (catalogs.titles || []).find(t => bare(t) === bare(text))
    return found ? { ok: true, value: found } : { ok: false }
  }
  if (key === 'nationality_code') {
    const k = fold(text)
    const list = catalogs.nationalities || []
    const found = list.find(n => fold(n.code) === k || fold(n.asm_code) === k)
      || list.find(n => fold(n.label) === k || fold(n.name) === k)
      || list.find(n => fold(n.name).includes(`( ${k} )`) || fold(n.name).startsWith(`${k} (`))
    return found ? { ok: true, value: found.code } : { ok: false }
  }
  const optionKeys = {
    id_type: 'idTypes',
    residence_type: 'residenceTypes',
    guest_type: 'guestTypes',
    entry_purpose: 'entryPurposes',
    border_gate: 'borderGates',
  }
  if (optionKeys[key]) {
    const found = matchOption(catalogs[optionKeys[key]], text)
    return found ? { ok: true, value: String(found.value) } : { ok: false }
  }
  return { ok: true, value: text }
}

/**
 * Xác định ô nào nhận giá trị nào.
 * @param {string[]} people khóa các khách theo thứ tự trên bảng (chỉ khách còn sửa được)
 * @param {string} startPerson khóa khách tại ô bắt đầu dán
 * @param {string[]} columns khóa các cột đang hiển thị theo thứ tự
 * @param {string} startCol cột tại ô bắt đầu dán
 * @param {string[][]} matrix dữ liệu dán
 */
export function planGuestPaste(people, startPerson, columns, startCol, matrix) {
  const rowStart = people.indexOf(startPerson)
  const colStart = columns.indexOf(startCol)
  const cells = []
  let extraRows = 0
  let extraCols = 0
  if (rowStart < 0 || colStart < 0) return { cells, extraRows, extraCols }
  matrix.forEach((values, r) => {
    const person = people[rowStart + r]
    if (!person) { extraRows++; return }
    values.forEach((raw, c) => {
      const key = columns[colStart + c]
      if (!key) { if (r === 0) extraCols++; return }
      cells.push({ person, key, raw })
    })
  })
  return { cells, extraRows, extraCols }
}

const GEO_PREFIX = /^(thanh pho|tinh|quan|huyen|thi xa|phuong|xa|thi tran|tp\.?)\s+/

/** Tìm tỉnh / quận / phường theo tên dán vào: không phân biệt hoa thường, dấu, tiền tố (Thành phố, Tỉnh, Quận, Phường...). */
export function matchGeoName(list, name) {
  const key = fold(name)
  if (!key) return null
  const strip = (v) => fold(v).replace(GEO_PREFIX, '')
  return (list || []).find(item => fold(item.name) === key)
    || (list || []).find(item => strip(item.name) === key.replace(GEO_PREFIX, ''))
    || null
}
