import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

// Dòng 150 (note 27/11) và 151 (note 01/12): thống kê Room map.
const source = readFileSync(new URL('../src/pages/reservation/RoomMapPage.vue', import.meta.url), 'utf8')

test('row 151: future view tiles show arrived / departed counts (0 when nothing happened yet)', () => {
  const arrivals = source.match(/const checkinStats = computed\(\(\) => \{[\s\S]*?\n\}\)/)?.[0] || ''
  const departures = source.match(/const checkoutStats = computed\(\(\) => \{[\s\S]*?\n\}\)/)?.[0] || ''
  assert.match(arrivals, /stats\.arrivals_checked_in\}\/\$\{stats\.arrivals_total/)
  assert.doesNotMatch(arrivals, /arrivals_assigned/)
  assert.match(departures, /stats\.departures_checked_out\}\/\$\{stats\.departures_total/)
  assert.doesNotMatch(departures, /departures_pending/)
})

test('row 150: Phòng đến = phòng còn chờ đến; Phòng đã trả / Trả phòng sớm / Khách vãng lai có số khách', () => {
  assert.match(source, /arrivalsRooms: apiStat\('arrivals_pending'/)
  for (const key of ['checkedOutPax', 'earlyCheckoutPax', 'walkInPax']) {
    assert.match(source, new RegExp(`\{\{ roomMapStatistics\.${key} \}\}`))
  }
})

test('row 150: Gia hạn lưu trú displays both Room and Pax from statistics', () => {
  assert.match(source, /extendedStayRooms: apiStat\('extended_stays'\)/)
  assert.match(source, /extendedStayPax: apiStat\('extended_stays_pax'\)/)
  assert.match(source, /Gia hạn lưu trú[\s\S]*?\{\{ roomMapStatistics\.extendedStayRooms \}\}[\s\S]*?\{\{ roomMapStatistics\.extendedStayPax \}\}/)
})

test('row 501: popup uses its own statistics and the eligible room list', () => {
  const statistics = source.match(/const roomMapStatistics = computed\(\(\) => \{[\s\S]*?\n\}\)/)?.[0] || ''
  assert.match(source, /view: 'room_map_popup'/)
  assert.match(statistics, /const stats = popupStats\.value/)
  assert.match(statistics, /physical_room_numbers/)
  assert.doesNotMatch(statistics, /roomStore\.stats/)
})

test('row 501: popup binds Room/Pax for day rooms and same-day bookings and closes on Esc with theme header', () => {
  assert.match(source, /Phòng ở theo giờ[\s\S]*?\{\{ roomMapStatistics\.hourlyRooms \}\}[\s\S]*?\{\{ roomMapStatistics\.hourlyPax \}\}/)
  assert.match(source, /Đặt phòng trong ngày[\s\S]*?\{\{ roomMapStatistics\.sameDayBookings \}\}[\s\S]*?\{\{ roomMapStatistics\.sameDayPax \}\}/)
  assert.match(source, /if \(showStatsModal\.value\)\s*\{\s*showStatsModal\.value = false/)
  assert.match(source, /var\(--pms-custom-theme, #006bdb\)[\s\S]*?>Thống kê<\/h3>/)
})
