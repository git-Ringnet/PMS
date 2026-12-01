import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { checkoutServiceDescription } from '../src/utils/checkout-service-description.js'

const page = readFileSync(new URL('../src/pages/frontdesk/CheckoutPage.vue', import.meta.url), 'utf8')

test('dòng 543 (note 30/11): dịch vụ bổ sung đã post hiện đúng mô tả của bill, không hiện "Phòng 306"', () => {
  const d = checkoutServiceDescription({
    service: { service_code: 'EB', service_name: 'Extra Bed', note: null },
    linkedBill: { DescriptionServive: 'Extrabed/Thêm Giường 306' },
    roomNo: '306',
  })
  assert.equal(d, 'Extrabed/Thêm Giường 306')
  assert.equal(checkoutServiceDescription({
    service: { service_code: 'KC', service_name: 'Kid Surcharge/ Phụ thu trẻ em' },
    linkedBill: { DescriptionServive: 'Kid Surcharge/ Phụ thu trẻ em 306' },
    roomNo: '306',
  }), 'Kid Surcharge/ Phụ thu trẻ em 306')
})

test('dòng 543: dịch vụ chưa post hiện "tên dịch vụ đầy đủ + số phòng"', () => {
  assert.equal(checkoutServiceDescription({
    service: { service_code: 'EB', service_name: 'Extra Bed', hotel_service: { name: 'Extrabed/Thêm Giường' } },
    roomNo: '306',
  }), 'Extrabed/Thêm Giường 306')
  assert.equal(checkoutServiceDescription({ service: { service_code: 'EB', service_name: 'Extra Bed' }, roomNo: '306' }), 'Extra Bed 306')
  // Có ghi chú riêng thì giữ ghi chú
  assert.equal(checkoutServiceDescription({ service: { service_code: 'MS', service_name: 'Other', note: 'Giặt ủi gấp' }, roomNo: '306' }), 'Giặt ủi gấp')
})

test('dòng 543: tiền phòng và dịch vụ buồng phòng giữ cách hiển thị cũ', () => {
  assert.equal(checkoutServiceDescription({ service: { service_code: 'RM', note: 'Tiền phòng' }, roomNo: '306' }), 'Dịch vụ phòng nghỉ 306')
  assert.equal(checkoutServiceDescription({ service: { service_code: 'RM' }, linkedBill: { DescriptionServive: 'Dịch vụ phòng nghỉ 306' }, roomNo: '306' }), 'Dịch vụ phòng nghỉ 306')
  assert.equal(checkoutServiceDescription({
    service: { service_code: 'MB', housekeeping_service_bill_id: 9, service_name: 'Minibar' },
    linkedBill: { DescriptionServive: 'Minibar 306', hotel_service: { name: 'Minibar' } },
    roomNo: '306',
  }), 'Minibar')
  assert.equal(checkoutServiceDescription({ service: { service_code: 'EB' }, linkedBill: { DescriptionServive: 'Post bill Extrabed/Thêm Giường 306 (2)' }, roomNo: '306' }), 'Extrabed/Thêm Giường 306')
})

test('dòng 543: màn Hóa đơn dùng hàm mô tả chung', () => {
  assert.match(page, /checkoutServiceDescription\(\{/)
})
