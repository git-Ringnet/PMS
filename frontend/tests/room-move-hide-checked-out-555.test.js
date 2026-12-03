import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

// Dòng 555 (note 02/12): màn chọn khách xác nhận chuyển phòng không hiện khách đã check out (status 2).
const source = readFileSync(new URL('../src/components/RoomMoveModal.vue', import.meta.url), 'utf8')

test('row 555: the guest selection list of the room move hides early checked-out guests', () => {
  assert.match(source, /const guests = toArray\(currentRoom\.value\?\.guests\)\.filter\(g => Number\(g\?\.status\) !== 2\)/)
})
