import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { formatThousands, parseMoneyInput, defaultBreakfastOn } from '../src/utils/money-input.js'

const src = readFileSync(new URL('../src/pages/reservation/components/QuickAssignModal.vue', import.meta.url), 'utf8')

test('Task 577: định dạng tiền có dấu , hàng nghìn và đọc lại thành số', () => {
  assert.equal(formatThousands(650000), '650,000')
  assert.equal(formatThousands(0), '0')
  assert.equal(formatThousands(''), '')
  assert.equal(parseMoneyInput('1,250,000'), 1250000)
  assert.equal(parseMoneyInput(''), 0)
})

test('Task 577: ăn sáng mặc định theo thông số DefaultBreakfast', () => {
  assert.equal(defaultBreakfastOn({ DefaultBreakfast: 1 }), true)
  assert.equal(defaultBreakfastOn({ DefaultBreakfast: 0 }), false)
  assert.equal(defaultBreakfastOn({ DefaultBreakfast: '0' }), false)
  assert.equal(defaultBreakfastOn({}), true)
})

test('Task 577: Nhận phòng nhanh có công tắc Ăn sáng, gửi breakfast, tên khách mặc định Guest 1', () => {
  assert.match(src, /data-testid="quick-breakfast-toggle"/)
  assert.match(src, /breakfast: breakfast\.value/)
  assert.match(src, /breakfast\.value = defaultBreakfastOn\(props\.hotelSettings\)/)
  assert.match(src, /guestName: 'Guest 1'/)
  assert.doesNotMatch(src, /Khách lẻ/)
})

test('Task 577: giá phòng, tăng/giảm giá, giá thêm giường dùng ô có dấu ,', () => {
  assert.equal((src.match(/data-money-input/g) || []).length, 3)
})

test('Task 577 (note 10/12): tên đăng ký mặc định là Walkin Guest, tên khách trong phòng vẫn là Guest 1', () => {
  assert.match(src, /booking_name: 'Walkin Guest'/)
  assert.doesNotMatch(src, /booking_name: 'Guest 1'/)
  assert.match(src, /guestName: 'Guest 1'/)
})
