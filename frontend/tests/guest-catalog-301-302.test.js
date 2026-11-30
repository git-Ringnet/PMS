import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import {
  nationalityLabel,
  guestTitleOptions,
  defaultGuestTitle,
  idTypeValue,
  idTypeOptions,
  moveHighlight,
} from '../src/utils/guest-catalog.js'

const roomInfoSource = readFileSync(new URL('../src/components/BookingDetailModal.vue', import.meta.url), 'utf8')
const guestInfoSource = readFileSync(new URL('../src/pages/reservation/components/GuestInfoModal.vue', import.meta.url), 'utf8')
const guestDetailSource = readFileSync(new URL('../src/pages/reservation/components/GuestDetailModal.vue', import.meta.url), 'utf8')

const TITLES = [
  { code: 'Boy', name: 'Boy.', is_adult: 0, is_infant: 0 },
  { code: 'Girl', name: 'Girl.', is_adult: 0, is_infant: 0 },
  { code: 'Inf', name: 'Inf', is_adult: 0, is_infant: 1 },
  { code: 'Kid', name: 'Kid.', is_adult: 0, is_infant: 0 },
  { code: 'Mr', name: 'Mr.', is_adult: 1, is_infant: 0 },
  { code: 'Ms', name: 'Ms.', is_adult: 1, is_infant: 0 },
]

const ID_TYPES = [
  { code: 'CCCD', name: 'Căn cước công dân' },
  { code: 'Passport', name: 'Hộ chiếu' },
  { code: 'GPLX', name: 'Giấy phép lái xe' },
  { code: 'Other', name: 'Khác' },
]

test('dòng 301, 302: quốc tịch hiển thị "mã quốc tịch - nationality_name"', () => {
  const vn = { nationality_id: 'VNM', asm_code: 'VN', nationality_name: 'Vietnam ( Việt Nam )', asm_name: 'Việt Nam' }
  assert.equal(nationalityLabel(vn), 'VNM - Vietnam ( Việt Nam )')
  assert.equal(nationalityLabel({ asm_code: 'VN', asm_name: 'Việt Nam' }), 'VN - Việt Nam')
  assert.equal(nationalityLabel({}), '')
})

test('dòng 301 (27/10), 302: danh xưng lấy từ guest_titles, người lớn is_adult=1, trẻ em is_adult=0', () => {
  assert.deepEqual(guestTitleOptions(TITLES, true), ['Mr.', 'Ms.'])
  assert.deepEqual(guestTitleOptions(TITLES, false), ['Boy.', 'Girl.', 'Inf', 'Kid.'])
  // Giá trị cũ đã lưu không có trong danh mục vẫn hiện để không mất dữ liệu
  assert.deepEqual(guestTitleOptions(TITLES, true, 'Mrs.'), ['Mr.', 'Ms.', 'Mrs.'])
  assert.deepEqual(guestTitleOptions(TITLES, true, 'Mr.'), ['Mr.', 'Ms.'])
  // Danh xưng mặc định khi thêm khách mới
  assert.equal(defaultGuestTitle(TITLES, 'adult'), 'Mr.')
  assert.equal(defaultGuestTitle(TITLES, 'child'), 'Boy.')
  assert.equal(defaultGuestTitle(TITLES, 'baby'), 'Inf')
  assert.equal(defaultGuestTitle([], 'adult'), 'Mr.')
})

test('dòng 302: loại giấy tờ lấy từ bảng id_types, giữ giá trị cũ đã lưu', () => {
  assert.equal(idTypeValue(ID_TYPES[0]), 'CCCD')
  assert.equal(idTypeValue(ID_TYPES[1]), 'Hộ chiếu')
  assert.equal(idTypeValue(ID_TYPES[3]), 'Khác')
  assert.deepEqual(idTypeOptions(ID_TYPES).map(o => o.label), ['Căn cước công dân', 'Hộ chiếu', 'Giấy phép lái xe', 'Khác'])
  const legacy = idTypeOptions(ID_TYPES, 'Passport - Hộ chiếu')
  assert.equal(legacy.length, 5)
  assert.deepEqual(legacy[4], { value: 'Passport - Hộ chiếu', label: 'Passport - Hộ chiếu' })
  assert.equal(idTypeOptions(ID_TYPES, 'Hộ chiếu').length, 4)
})

test('dòng 302: mũi tên lên/xuống di chuyển dòng chọn trong danh sách quốc tịch', () => {
  assert.equal(moveHighlight(-1, 1, 3), 0)
  assert.equal(moveHighlight(2, 1, 3), 2)
  assert.equal(moveHighlight(0, -1, 3), 0)
  assert.equal(moveHighlight(1, -1, 3), 0)
  assert.equal(moveHighlight(0, 1, 0), -1)
})

test('dòng 302: màn Thông tin phòng dùng danh mục từ DB, không ghi cứng danh xưng / loại giấy tờ', () => {
  assert.doesNotMatch(roomInfoSource, /const titlesList = \['Mr\.'/)
  assert.doesNotMatch(roomInfoSource, /<option value="Passport - Hộ chiếu">/)
  assert.match(roomInfoSource, /guestTitleOptions\(/)
  assert.match(roomInfoSource, /idTypeOptions\(/)
})

test('dòng 302: đang Sửa thì khóa Xóa khách, Scan, thêm khách và không cho chọn khách khác', () => {
  assert.match(roomInfoSource, /class="btn-hd delete"[^>]*:disabled="selectedCheckedOut \|\| isEditingMode"/)
  assert.match(roomInfoSource, /class="btn-hd scan"[^>]*:disabled="isEditingMode"/)
  for (const fn of ['doAddAdult', "doAddChild\\('child'\\)", "doAddChild\\('baby'\\)"]) {
    assert.match(roomInfoSource, new RegExp(`@click="${fn}"[^>]*:disabled="isEditingMode"`))
  }
  assert.match(roomInfoSource, /@click="onGuestItemClick\(g, 'adult'\)"/)
  assert.match(roomInfoSource, /function onGuestItemClick\(/)
})

test('dòng 302: ô quốc tịch hỗ trợ phím mũi tên, Enter, Tab', () => {
  assert.match(roomInfoSource, /@keydown="onNationalityKeydown"/)
  assert.match(roomInfoSource, /function onNationalityKeydown\(/)
  for (const key of ['ArrowDown', 'ArrowUp', 'Enter', 'Tab']) assert.match(roomInfoSource, new RegExp(`'${key}'`))
})

test('dòng 301, 302: 3 màn thông tin khách dùng chung nhãn quốc tịch', () => {
  for (const src of [roomInfoSource, guestInfoSource, guestDetailSource]) {
    assert.match(src, /nationalityLabel\(/)
    assert.doesNotMatch(src, /item\.asm_name \|\| item\.nationality_name/)
  }
})
