import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { BOOKING_PRINT_TEMPLATES, printExportFileName } from '../src/utils/booking-print-export.js'

const modal = readFileSync(new URL('../src/pages/reservation/components/BookingPrintPreviewModal.vue', import.meta.url), 'utf8')

test('dòng 444: danh sách mẫu in không hiển thị tên đơn vị (Galliot) / (Sales Tulip)', () => {
  const labels = BOOKING_PRINT_TEMPLATES.map(t => t.label)
  assert.deepEqual(BOOKING_PRINT_TEMPLATES.map(t => t.value), ['confirmation_vn', 'confirmation_eng', 'registration_card', 'proforma_invoice', 'receipt'])
  for (const label of labels) assert.doesNotMatch(label, /Galliot|Tulip/i)
  assert.doesNotMatch(modal, /Galliot\)|Sales Tulip/)
  assert.match(modal, /v-for="tpl in BOOKING_PRINT_TEMPLATES"/)
})

test('dòng 444: tên file = tên mẫu + BK + số BK, không kèm tên đơn vị', () => {
  assert.equal(printExportFileName('confirmation_vn', 'GAL18'), 'Xac_nhan_dat_phong_VN_BK_GAL18')
  assert.equal(printExportFileName('confirmation_eng', 'GAL18'), 'Xac_nhan_dat_phong_ENG_BK_GAL18')
  assert.equal(printExportFileName('registration_card', 'GAL7'), 'Phieu_dang_ky_khach_BK_GAL7')
  assert.equal(printExportFileName('proforma_invoice', 'GAL7'), 'Bang_ke_dich_vu_BK_GAL7')
  assert.equal(printExportFileName('receipt', 'GAL7'), 'Phieu_thu_BK_GAL7')
  // Không lặp tiền tố _BK_BK khi mã đặt phòng đã bắt đầu bằng BK
  assert.equal(printExportFileName('confirmation_vn', 'BK18'), 'Xac_nhan_dat_phong_VN_BK18')
  assert.equal(printExportFileName('confirmation_vn', 'BK_18'), 'Xac_nhan_dat_phong_VN_BK_18')
  assert.equal(printExportFileName('confirmation_vn', 'BK-18'), 'Xac_nhan_dat_phong_VN_BK-18')
  // Không có mã BK thì chỉ lấy tên mẫu
  assert.equal(printExportFileName('receipt', ''), 'Phieu_thu')
})

test('dòng 444: màn xem trước có nút xuất PDF / Excel / Word gọi API xuất mẫu in và nút PNG', () => {
  assert.match(modal, /@click="handleExport\(fmt\.key\)"/)
  assert.match(modal, /{ key: .pdf., label: .PDF. }, { key: .xlsx., label: .Excel. }, { key: .docx., label: .Word. }/)
  assert.match(modal, /http\.post\('\/booking-print-exports'/)
  assert.match(modal, /printExportFileName\(currentType\.value, booking\.value\.booking_code\)/)
  assert.match(modal, /data-testid="print-export-png"/)
  assert.match(modal, /@click="handleExportPng"/)
  assert.match(modal, /toPng/)
})

test('dòng 444: xem trước mẫu in không hiện tên mẫu do đơn vị đặt', () => {
  const modal = readFileSync(new URL('../src/pages/reservation/components/BookingPrintPreviewModal.vue', import.meta.url), 'utf8')
  const template = modal.slice(modal.indexOf('<template>'))
  assert.doesNotMatch(template, /slotTemplateName/)
})
