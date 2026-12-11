import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { printSlotCodeFor, buildRegistrationCardTemplateData } from '../src/utils/registration-card-template.js'

const printData = {
  hotel: { name: 'NAVY HOTEL' },
  booking: { booking_code: 'NV21', booking_name: 'Walkin Guest', company_name: '', booker_phone: '0912', special_requests: 'Tầng cao' },
  rooms: [
    { id: 1, room_class_name: 'Superior Double', room_number: '201', arrival_date: '03/09/2026', departure_date: '04/09/2026', adults: 2, children: 1, customer_name: 'Nguyễn <A>', phone: '', email: 'a@x.vn' },
    { id: 2, room_class_name: 'Deluxe Twin', room_number: '', arrival_date: '03/09/2026', departure_date: '05/09/2026', adults: 1, children: 0, customer_name: 'Trần B' },
  ],
}

test('Task 572: phiếu đăng ký khách đổ dữ liệu thật vào đúng biến của mẫu thiết kế', () => {
  const data = buildRegistrationCardTemplateData({ printData, rooms: [printData.rooms[0]] })
  assert.deepEqual(data.registration, {
    confirmation_no: 'NV21', company: 'Khách lẻ / FIT', guest_name: 'Nguyễn &lt;A&gt;', phone: '0912', email: 'a@x.vn',
    special_requests: 'Tầng cao', room_type: 'Superior Double', room_no: '201', arrival_date: '03/09/2026', departure_date: '04/09/2026',
  })
  assert.equal(data.booking.adults, '2')
  assert.equal(data.booking.children, '1')
})

test('Task 572: nhiều phòng thì mỗi phòng một dòng trong cùng ô', () => {
  const data = buildRegistrationCardTemplateData({ printData, rooms: printData.rooms })
  assert.equal(data.registration.room_type, 'Superior Double<br>Deluxe Twin')
  assert.equal(data.registration.room_no, '201<br>Chưa gán')
  assert.equal(data.registration.departure_date, '04/09/2026<br>05/09/2026')
  assert.equal(data.booking.adults, '2<br>1')
  assert.equal(data.booking.children, '1<br>0')
})

test('Task 572: xác nhận đặt phòng và phiếu đăng ký dùng đúng vị trí mẫu in; mẫu khác dùng mẫu có sẵn', () => {
  assert.equal(printSlotCodeFor('confirmation_vn'), 'BOOKING_CONFIRMATION')
  assert.equal(printSlotCodeFor('confirmation_eng'), 'BOOKING_CONFIRMATION')
  assert.equal(printSlotCodeFor('registration_card'), 'REGISTRATION_CARD')
  assert.equal(printSlotCodeFor('proforma_invoice'), null)
  const src = readFileSync(new URL('../src/pages/reservation/components/BookingPrintPreviewModal.vue', import.meta.url), 'utf8')
  assert.match(src, /buildRegistrationCardTemplateData\(/)
  assert.match(src, /!slotHtml && currentType === 'registration_card'/)
})
