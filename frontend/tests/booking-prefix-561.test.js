import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { bookingCodePlaceholder } from '../src/utils/booking-prefix.js'

// Dòng 561 (note 01/12): xóa/đổi tiền tố mã đăng ký thì màn hình không được quay về "GAL".
const registration = readFileSync(new URL('../src/pages/reservation/CreateRegistrationPage.vue', import.meta.url), 'utf8')

test('row 561: the auto booking code label follows the configured prefix', () => {
  assert.equal(bookingCodePlaceholder({ prefix_booking_id: 'abc' }), 'ABC (Tự động)')
  assert.equal(bookingCodePlaceholder({ prefix_booking_id: '' }), '(Tự động)')
  assert.equal(bookingCodePlaceholder({ prefix_booking_id: null }), '(Tự động)')
  // chưa tải được cấu hình khách sạn: dùng mặc định GAL như backend
  assert.equal(bookingCodePlaceholder(null), 'GAL (Tự động)')
  assert.equal(bookingCodePlaceholder({}), 'GAL (Tự động)')
})

test('row 561: the registration page no longer hard-codes GAL', () => {
  assert.doesNotMatch(registration, /prefix_booking_id \|\| 'GAL'/)
  assert.match(registration, /bookingCodePlaceholder\(hotelSettings\)/)
})
