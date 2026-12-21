import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { filterSearchOptions } from '../src/utils/search-select.js'

const page = readFileSync(new URL('../src/pages/reservation/CreateRegistrationPage.vue', import.meta.url), 'utf8')

// Task 638 (18/12): các ô công ty, thị trường, nguồn khách, người bán, hình thức thanh toán, người đặt phòng
// phải cho gõ để tìm thay vì <select> chỉ cuộn chọn.
for (const model of ['companyId', 'paymentMethodId', 'marketId', 'customerSourceId', 'salesPerson', 'bookerId']) {
  test(`Task 638: modalForm.${model} dùng SearchSelect (gõ để tìm), không dùng <select>`, () => {
    assert.match(page, new RegExp(`<SearchSelect[^>]*v-model="modalForm\\.${model}"`), `${model} chưa dùng SearchSelect`)
    assert.doesNotMatch(page, new RegExp(`<select\\s+v-model="modalForm\\.${model}"`), `${model} vẫn còn <select>`)
  })
}

test('Task 638: chọn công ty / người đặt vẫn gọi đúng hàm xử lý khi đổi', () => {
  assert.match(page, /<SearchSelect[^>]*v-model="modalForm\.companyId"[^>]*@change="handleCompanyChange"/)
  assert.match(page, /<SearchSelect[^>]*v-model="modalForm\.bookerId"[^>]*@change="handleBookerChange"/)
})

test('Task 638: gõ mã công ty hoặc tên, không dấu, ra đúng công ty; không khớp nhầm theo id', () => {
  const companies = [
    { value: 10, label: '[CTY0010] TĂNG CẢNG', matchValue: false },
    { value: 1, label: '[CTY0001] Công ty TNHH Du lịch HKT', matchValue: false },
    { value: 6, label: '[CTY0006] BOOKING.COM', matchValue: false },
  ]
  assert.deepEqual(filterSearchOptions(companies, 'tang cang').map(o => o.value), [10])
  assert.deepEqual(filterSearchOptions(companies, 'cty0006').map(o => o.value), [6])
  assert.deepEqual(filterSearchOptions(companies, 'du lich').map(o => o.value), [1])
  assert.deepEqual(filterSearchOptions(companies, '10').map(o => o.value), [10]) // khớp mã CTY0010, không phải id
  assert.deepEqual(filterSearchOptions(companies, 'zzz').map(o => o.value), [])
})

const roomPlan = readFileSync(new URL('../src/pages/reservation/RoomPlanPage.vue', import.meta.url), 'utf8')
for (const model of ['marketId', 'customerSourceId']) {
  test(`Task 638: form đặt nhanh ở Kế hoạch phòng, quickBookingForm.${model} gõ để tìm`, () => {
    assert.match(roomPlan, new RegExp(`<SearchSelect[^>]*v-model="quickBookingForm\\.${model}"`))
    assert.doesNotMatch(roomPlan, new RegExp(`<select\\s+v-model="quickBookingForm\\.${model}"`))
  })
}
