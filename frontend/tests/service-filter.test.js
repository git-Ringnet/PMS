import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

import { deletedServiceBills, filterDeletedPayments, filterServiceItems } from '../src/utils/service-filter.js'

const read = path => readFileSync(new URL(path, import.meta.url), 'utf8')

const services = [
  { id: 1, serviceCode: 'MB', department: 'FO', folio: 3, serviceDate: '2026-08-30 07:52:00', isPaid: false },
  { id: 2, serviceCode: 'DO', department: 'FO', folio: 3, serviceDate: '2026-08-31 07:42:00', isPaid: false },
  { id: 3, serviceCode: 'DN', department: 'FO', folio: 2, serviceDate: '2026-09-04', isPaid: true, paymentCode: '34' },
  { id: 4, serviceCode: 'MB', department: 'HK', folio: 1, serviceDate: '2026-09-01', isPaid: false },
]
const ids = list => list.map(service => service.id)

test('lọc dịch vụ: tick nhiều dịch vụ, mỗi dịch vụ có folio riêng', () => {
  assert.deepEqual(ids(filterServiceItems(services, { displayFilter: 'all', services: [{ code: 'MB', folio: '' }] })), [1, 4])
  assert.deepEqual(ids(filterServiceItems(services, { displayFilter: 'all', services: [{ code: 'mb', folio: '3' }, { code: 'DO', folio: '' }] })), [1, 2])
})

test('lọc dịch vụ: theo bộ phận, ngày và trạng thái thanh toán', () => {
  assert.deepEqual(ids(filterServiceItems(services, { displayFilter: 'all', departments: ['HK'] })), [4])
  assert.deepEqual(ids(filterServiceItems(services, { displayFilter: 'paid' })), [3])
  assert.deepEqual(ids(filterServiceItems(services, { displayFilter: 'unpaid', startDate: '2026-08-31', endDate: '2026-09-01' })), [2, 4])
  // Không tick dịch vụ/bộ phận nào thì không lọc theo mục đó.
  assert.deepEqual(ids(filterServiceItems(services, { displayFilter: 'unpaid', services: [], departments: [] })), [1, 2, 4])
  assert.equal(filterServiceItems(services, null), services)
})

test('lọc theo ngày: ngày dạng UTC của Laravel tính theo giờ VN', () => {
  process.env.TZ = 'Asia/Ho_Chi_Minh'
  const rows = [{ id: 9, serviceCode: 'EB', serviceDate: '2026-09-01T17:00:00.000000Z' }]
  assert.deepEqual(ids(filterServiceItems(rows, { displayFilter: 'all', startDate: '2026-09-02', endDate: '2026-09-02' })), [9])
  assert.deepEqual(ids(filterServiceItems(rows, { displayFilter: 'all', startDate: '2026-09-01', endDate: '2026-09-01' })), [])
})

test('lọc "Đã xoá": lấy bill Edit=1 Status=3, bỏ dòng âm đối trừ và bill đã chuyển', () => {
  const bills = [
    { Ma: 10, Edit: 1, Status: 3, Amount: 200000 },
    { Ma: 11, Edit: 1, Status: 3, Amount: -200000, Pack1: '10' },
    { Ma: 12, Edit: 1, Status: 4, Amount: 50000 },
    { Ma: 13, Edit: 0, Status: 1, Amount: 50000 },
  ]
  assert.deepEqual(deletedServiceBills(bills).map(bill => bill.Ma), [10])
})

// Dòng 494 (note 18/12): khi xóa, backend ghi Pack1 hai chiều (bill gốc <-> dòng âm).
test('lọc "Đã xoá": bill gốc và dòng âm trỏ Pack1 qua lại vẫn hiện bill gốc', () => {
  const bills = [
    { Ma: 329, Edit: 1, Status: 3, Amount: -700000, Pack1: '328' },
    { Ma: 328, Edit: 1, Status: 3, Amount: 700000, Pack1: '329' },
    { Ma: 99, Edit: 1, Status: 3, Amount: 0, Pack1: '100' },
    { Ma: 100, Edit: 1, Status: 3, Amount: 0, Pack1: '99' },
  ]
  assert.deepEqual(deletedServiceBills(bills).map(bill => bill.Ma), [328, 99])
})

test('modal Lọc dịch vụ không còn dòng dịch vụ/bộ phận cố định', () => {
  const modal = read('../src/pages/frontdesk/components/FilterServiceModal.vue')
  assert.doesNotMatch(modal, />Minibar\/Phí Minibar</)
  assert.doesNotMatch(modal, />Reception\/ Lễ Tân</)
  assert.match(modal, /v-for="row in serviceRows"/)
  assert.match(modal, /v-for="row in departmentRows"/)
})

test('modal Lọc dịch vụ: ngày bắt đầu / kết thúc dùng lịch chung SingleDatePicker', () => {
  const modal = read('../src/pages/frontdesk/components/FilterServiceModal.vue')
  assert.doesNotMatch(modal, /type="date"/)
  assert.match(modal, /<SingleDatePicker v-model="startDate"/)
  assert.match(modal, /<SingleDatePicker v-model="endDate"/)
})

test('lọc VAT: "In VAT" = đã có VAT, "Hoá đơn chưa in VAT" = có hóa đơn nhưng chưa có VAT', () => {
  const rows = [
    { id: 1, invoiceCode: '12', vatNo: '' },
    { id: 2, invoiceCode: '13', vatNo: '0000123' },
    { id: 3, invoiceCode: '14', vatNo: '', vatId: 5 },
    { id: 4, invoiceCode: '', vatNo: '' },
  ]
  assert.deepEqual(ids(filterServiceItems(rows, { displayFilter: 'vat' })), [2, 3])
  assert.deepEqual(ids(filterServiceItems(rows, { displayFilter: 'unprinted_vat' })), [1])
})

test('màn Hóa đơn lấy số VAT từ bill để lọc, folio gồm cả bill đã xóa', () => {
  const page = read('../src/pages/frontdesk/CheckoutPage.vue')
  assert.match(page, /vatNo: s\.vat_no \|\| linkedBill\?\.VATNumber \|\| ''/)
  assert.match(page, /vatNo: sb\.VATNumber \|\| ''/)
  assert.match(page, /serviceFolioOptions = computed\(\(\) => \[\.\.\.new Set\(\[\.\.\.servicesList\.value, \.\.\.deletedServicesList\.value\]/)
})

// Dòng 494 (note 21/12): lọc "Đã xoá" áp dụng cả bảng Thanh toán.
test('lọc "Đã xoá": thanh toán đã xóa theo ngày và bộ phận', () => {
  const payments = [
    { id: 1, department: 'FO', rawPayment: { date: '2026-09-02' } },
    { id: 2, department: 'AC', rawPayment: { date: '2026-09-03' } },
  ]
  assert.deepEqual(ids(filterDeletedPayments(payments, { displayFilter: 'deleted' })), [1, 2])
  assert.deepEqual(ids(filterDeletedPayments(payments, { startDate: '2026-09-03', endDate: '2026-09-03' })), [2])
  assert.deepEqual(ids(filterDeletedPayments(payments, { departments: ['fo'] })), [1])
  assert.deepEqual(ids(filterDeletedPayments(payments, { services: [{ code: 'MB', folio: '1' }] })), [1, 2])
})
