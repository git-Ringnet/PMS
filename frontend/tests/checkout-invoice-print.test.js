import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

import { wrapPrintDocument } from '../src/utils/print-html.js'

const checkout = readFileSync(new URL('../src/pages/frontdesk/CheckoutPage.vue', import.meta.url), 'utf8')
const menuStart = checkout.indexOf('<!-- In hóa đơn: gộp thành một mục')
const menu = checkout.slice(menuStart, checkout.indexOf('<!-- In VAT -->', menuStart))
const optionsStart = checkout.indexOf('const printMenuOptions = computed(')
const options = checkout.slice(optionsStart, checkout.indexOf('\n])', optionsStart))

test('Thanh bên chỉ còn một mục "In hóa đơn", rê chuột hiện danh sách lựa chọn', () => {
  // 08/12: chỉ mở danh sách in khi có quyền chức năng "In hóa đơn / in bill".
  assert.match(menu, /@mouseenter="invoiceCan\('print'\) && openPrintMenu\(\$event\)"[\s\S]*?In hóa đơn/)
  // Note 11/12: thiếu $event thì openPrintMenu lỗi khi đọc event.currentTarget, nút không mở được danh sách.
  assert.match(menu, /@click="invoiceCan\('print'\) && openPrintMenu\(\$event\)"/)
  assert.doesNotMatch(menu, /openPrintMenu\(\)/)
  assert.match(menu, /<Teleport to="body">[\s\S]*?v-for="option in printMenuOptions"/)
  assert.doesNotMatch(menu, /<span v-if="!isSidebarCollapsed" class="truncate">In Bill<\/span>/)
})

test('In Hóa Đơn Folio: lựa chọn in mẫu có hiện giá', () => {
  assert.match(options, /label: 'In Hóa Đơn Folio', run: \(\) => openCheckoutInvoice\(\{ showPrice: true \}\)/)
  assert.match(options, /label: 'In Không Hiện Giá', run: \(\) => openCheckoutInvoice\(\{ showPrice: false \}\)/)
})

test('In Tổng chỉ có khi đứng ở dòng Master', () => {
  assert.match(options, /isMasterRowSelected\.value \? \[\{ key: 'total', label: 'In Tổng', run: \(\) => openCheckoutInvoice\(\{ showPrice: true, total: true \}\) \}\]/)
  assert.match(checkout, /const isMasterRowSelected = computed\(\(\) => Number\(selectedBooking\.value\?\.bookingId\) > 0 && !selectedRoomItem\.value\)/)
})

test('Note 28/11: DisablePrintBillAfterPayment = 1 tự in mẫu hóa đơn folio, không in mẫu bill phiếu thu', () => {
  const start = checkout.indexOf('const handlePaymentSuccess = async')
  const body = checkout.slice(start, checkout.indexOf('\n}\n', start))
  assert.match(body, /shouldAutoPrintAfterPayment\(\)[\s\S]*?openCheckoutInvoice\(\{ showPrice: true \}\)/)
  assert.doesNotMatch(body, /printReceiptForPayments/)
})

test('In phiếu thu mở màn xem trước, không gọi hộp thoại in ngay', () => {
  const start = checkout.indexOf('const printReceiptForPayments = async')
  const body = checkout.slice(start, checkout.indexOf('\n}\n', start))
  assert.match(body, /printPreview\.value = \{ show: true, kind: 'receipt'/)
  assert.doesNotMatch(body, /print\(\)|printHtmlDocument/)
})

test('Tờ in sao chép sang tài liệu in độc lập', () => {
  const html = wrapPrintDocument('<div class="ckinv">X</div>', 'Hóa đơn')
  assert.match(html, /^<!doctype html>/)
  assert.match(html, /<meta charset="utf-8">/)
  assert.match(html, /<body style="margin:0"><div class="ckinv">X<\/div><\/body>/)
})
