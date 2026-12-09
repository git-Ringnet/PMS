import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { bookerPayload, applyBookerToContact, upsertBooker, emptyBookerForm, bookerToForm } from '../src/utils/booker-contact.js'

test('Task 580: dữ liệu gửi lên khi thêm người đặt phòng bỏ khoảng trắng, ô trống thành null', () => {
  assert.deepEqual(bookerPayload({ name: '  Nguyen Van A ', email: ' ', phone: '0905 ', address: '', notes: undefined }), {
    name: 'Nguyen Van A', email: null, phone: '0905', address: null, notes: null,
  })
  assert.deepEqual(emptyBookerForm(), { name: '', email: '', phone: '', address: '', notes: '' })
})

test('Task 580: lưu người đặt mới -> tự chọn và điền tên / email / sđt liên hệ của booking', () => {
  const form = { bookerId: null, contactName: 'cu', contactEmail: 'cu@x.vn', contactPhone: '01' }
  applyBookerToContact(form, { id: 9, name: 'Tran B', email: null, phone: '0912' })
  assert.deepEqual(form, { bookerId: 9, contactName: 'Tran B', contactEmail: '', contactPhone: '0912' })
})

test('Task 580: người đặt mới được thêm vào danh sách chọn, không trùng', () => {
  const list = [{ id: 1, name: 'A' }]
  assert.deepEqual(upsertBooker(list, { id: 2, name: 'B' }).map(b => b.id), [1, 2])
  assert.deepEqual(upsertBooker([...list, { id: 2, name: 'B' }], { id: 2, name: 'B2' }).map(b => b.name), ['A', 'B2'])
})

test('Task 580: icon cạnh ô Người đặt phòng mở hộp thêm người đặt và nhận kết quả lưu', () => {
  const src = readFileSync(new URL('../src/pages/reservation/CreateRegistrationPage.vue', import.meta.url), 'utf8')
  assert.match(src, /@click="showBookerQuickAdd = true"[^>]*title="[^"]*người đặt"/)
  assert.match(src, /<BookerQuickAddModal :show="showBookerQuickAdd" :booker="selectedBooker" @close="showBookerQuickAdd = false" @saved="handleBookerQuickAdded" \/>/)
  const modal = readFileSync(new URL('../src/pages/reservation/components/BookerQuickAddModal.vue', import.meta.url), 'utf8')
  assert.match(modal, /createBooker\(payload\)/)
  assert.match(modal, /emit\('saved', booker\)/)
})

test('Task 580 (9/12): mở lại icon khi đã chọn người đặt -> hiện thông tin người đó để sửa và lưu bằng updateBooker', () => {
  assert.deepEqual(bookerToForm({ id: 3, name: 'A', email: 'a@x.vn', phone: null, address: 'HN', notes: undefined }),
    { name: 'A', email: 'a@x.vn', phone: '', address: 'HN', notes: '' })
  assert.deepEqual(bookerToForm(null), emptyBookerForm())
  const modal = readFileSync(new URL('../src/pages/reservation/components/BookerQuickAddModal.vue', import.meta.url), 'utf8')
  assert.match(modal, /props\.booker \? bookerToForm\(props\.booker\)/)
  assert.match(modal, /updateBooker\(props\.booker\.id, payload\)/)
})
