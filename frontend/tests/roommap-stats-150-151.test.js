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
