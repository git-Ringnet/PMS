import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { parseClipboardTable, normalizePastedValue, planGuestPaste, isMultiCellPaste } from '../src/utils/guest-paste.js'

const modalSource = readFileSync(new URL('../src/pages/reservation/components/GuestInfoModal.vue', import.meta.url), 'utf8')

const CATALOGS = {
  titles: ['Mr.', 'Ms.'],
  nationalities: [
    { code: 'VNM', asm_code: 'VN', name: 'Vietnam ( Việt Nam )', label: 'VNM - Vietnam ( Việt Nam )' },
    { code: 'KOR', asm_code: 'KR', name: 'Korea (South) ( CH Hàn Quốc )', label: 'KOR - Korea (South) ( CH Hàn Quốc )' },
  ],
  idTypes: [{ value: 'CCCD', label: 'Căn cước công dân', code: 'CCCD' }, { value: 'Hộ chiếu', label: 'Hộ chiếu', code: 'Passport' }],
  residenceTypes: [{ value: '1', label: 'Thường trú', names: ['Địa chỉ thường trú', 'Thường trú'] }],
  guestTypes: [{ value: '1', label: 'Khách lẻ' }],
  entryPurposes: [{ value: '2', label: 'Du lịch' }],
  borderGates: [{ value: 'TSN', label: 'Cửa khẩu Tân Sơn Nhất' }],
}

test('dòng 301: đọc vùng copy từ Excel (tab giữa cột, xuống dòng giữa các dòng)', () => {
  assert.deepEqual(parseClipboardTable('A\tB\r\nC\tD\r\n'), [['A', 'B'], ['C', 'D']])
  assert.deepEqual(parseClipboardTable('Nguyen Van A'), [['Nguyen Van A']])
  // Ô Excel có xuống dòng được bọc trong dấu nháy kép
  assert.deepEqual(parseClipboardTable('"12 Lê Lợi\nQ1"\tx\ny\tz'), [['12 Lê Lợi\nQ1', 'x'], ['y', 'z']])
  assert.deepEqual(parseClipboardTable('"Nói ""xin chào"""\tb'), [['Nói "xin chào"', 'b']])
  assert.equal(isMultiCellPaste('chỉ một ô'), false)
  assert.equal(isMultiCellPaste('a\tb'), true)
  assert.equal(isMultiCellPaste('a\nb'), true)
})

test('dòng 301: chuẩn hóa giá trị dán theo loại cột', () => {
  const n = (k, v) => normalizePastedValue(k, v, CATALOGS)
  assert.deepEqual(n('full_name', '  Trần Thị B '), { ok: true, value: 'Trần Thị B' })
  assert.deepEqual(n('dob', '05/03/1990'), { ok: true, value: '1990-03-05' })
  assert.deepEqual(n('dob', '5/3/1990'), { ok: true, value: '1990-03-05' })
  assert.deepEqual(n('passport_expiry', '2030-12-31'), { ok: true, value: '2030-12-31' })
  assert.deepEqual(n('dob', '31/02/1990').ok, false)
  assert.deepEqual(n('nationality_code', 'VNM'), { ok: true, value: 'VNM' })
  assert.deepEqual(n('nationality_code', 'vn'), { ok: true, value: 'VNM' })
  assert.deepEqual(n('nationality_code', 'Việt Nam'), { ok: true, value: 'VNM' })
  assert.deepEqual(n('nationality_code', 'KOR - Korea (South) ( CH Hàn Quốc )'), { ok: true, value: 'KOR' })
  assert.equal(n('nationality_code', 'Atlantis').ok, false)
  assert.deepEqual(n('title', 'mr'), { ok: true, value: 'Mr.' })
  assert.equal(n('title', 'Boy.').ok, false)
  assert.deepEqual(n('id_type', 'Passport'), { ok: true, value: 'Hộ chiếu' })
  assert.deepEqual(n('id_type', 'căn cước công dân'), { ok: true, value: 'CCCD' })
  assert.deepEqual(n('residence_type', 'Địa chỉ thường trú'), { ok: true, value: '1' })
  assert.deepEqual(n('guest_type', 'Khách lẻ'), { ok: true, value: '1' })
  assert.deepEqual(n('entry_purpose', 'du lịch'), { ok: true, value: '2' })
  assert.deepEqual(n('border_gate', 'TSN'), { ok: true, value: 'TSN' })
  // Ô trống: bỏ qua, không xóa dữ liệu đang có
  assert.deepEqual(n('phone', ''), { ok: false, empty: true })
  // Cột Số phòng không cho sửa
  assert.equal(n('room_number', '101').ok, false)
})

test('dòng 301: dán từ ô đang chọn, điền xuống các khách kế tiếp và sang các cột hiển thị kế tiếp', () => {
  const people = ['p1', 'p2', 'p3']
  const cols = ['room_number', 'title', 'full_name', 'dob', 'nationality_code']
  const plan = planGuestPaste(people, 'p2', cols, 'full_name', [['A', '01/01/1990', 'VNM', 'thừa'], ['B'], ['C']])
  assert.deepEqual(plan.cells, [
    { person: 'p2', key: 'full_name', raw: 'A' },
    { person: 'p2', key: 'dob', raw: '01/01/1990' },
    { person: 'p2', key: 'nationality_code', raw: 'VNM' },
    { person: 'p3', key: 'full_name', raw: 'B' },
  ])
  assert.equal(plan.extraRows, 1)
  assert.equal(plan.extraCols, 1)
  assert.equal(planGuestPaste(people, 'x', cols, 'full_name', [['A']]).cells.length, 0)
})

test('dòng 301: bảng Thông tin khách bắt sự kiện dán khi đang chỉnh sửa', () => {
  // Ô chọn (select) không nhận sự kiện dán nên bắt ở cấp document và dán từ ô vừa bấm
  assert.match(modalSource, /document\.addEventListener\('paste', handleTablePaste\)/)
  assert.match(modalSource, /document\.removeEventListener\('paste', handleTablePaste\)/)
  assert.match(modalSource, /@focusin="rememberPasteCell"/)
  assert.match(modalSource, /async function handleTablePaste\(/)
  assert.match(modalSource, /:data-paste-col="col\.key"/)
  assert.match(modalSource, /:data-paste-person="'g-' \+ guest\.id"/)
  assert.match(modalSource, /:data-paste-person="'c-' \+ child\.id"/)
})

test('dòng 301: dán Tỉnh / Quận / Phường không cần đúng tiền tố, dấu hay hoa thường', async () => {
  const { matchGeoName } = await import('../src/utils/guest-paste.js')
  const provinces = [{ name: 'Thành phố Hồ Chí Minh' }, { name: 'Tỉnh Khánh Hòa' }]
  assert.equal(matchGeoName(provinces, 'Thành phố Hồ Chí Minh')?.name, 'Thành phố Hồ Chí Minh')
  assert.equal(matchGeoName(provinces, 'Hồ Chí Minh')?.name, 'Thành phố Hồ Chí Minh')
  assert.equal(matchGeoName(provinces, 'tp ho chi minh')?.name, 'Thành phố Hồ Chí Minh')
  assert.equal(matchGeoName(provinces, 'khanh hoa')?.name, 'Tỉnh Khánh Hòa')
  assert.equal(matchGeoName([{ name: 'Quận 1' }, { name: 'Quận 10' }], 'Quận 1')?.name, 'Quận 1')
  assert.equal(matchGeoName(provinces, 'Hà Nội'), null)
})
