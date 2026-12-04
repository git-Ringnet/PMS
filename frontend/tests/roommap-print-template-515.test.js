import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { worksheetPagesHtml, supervisorChecklistHtml, hkPrintRoomFromRoomMap } from '../src/utils/hk-print-templates.js'

// Dòng 515 (note 01/12): in từ Room map (dạng lưới) phải dùng đúng mẫu của màn Phân công phòng.
const roomMap = readFileSync(new URL('../src/pages/reservation/RoomMapPage.vue', import.meta.url), 'utf8')
const printTasks = readFileSync(new URL('../src/pages/housekeeping/components/PrintTasksTab.vue', import.meta.url), 'utf8')

const symbols = { hk: { vacant_dirty: { code: 'VD', label: 'Vacant dirty' }, occupied_ready: { code: 'OR', label: 'Occupied ready' } }, booking: {} }

test('row 515: room map rooms map to the same print row as the assignment screen (real-time status, EB, back-to-back)', () => {
  const row = hkPrintRoomFromRoomMap({ id: 7, room_number: '305', floor: 3, room_class: { name: 'Superior' }, room_status_code: 'vacant_dirty' }, '2026-09-06', symbols)
  assert.deepEqual(row, { room_id: 7, room_number: '305', room_type: 'Superior', floor: 3, status: 'VD', isDirty: true })
})

test('row 515: the worksheet and supervisor templates keep the assignment-screen layout with an empty attendant', () => {
  const rooms = [{ room_number: '305', room_type: 'Superior', floor: 3, status: 'VD', isDirty: true }]
  const ws = worksheetPagesHtml({ sheets: [{ staffNames: '', rooms }], cols: [{ label: 'STT', is_fixed: true }, { label: 'Phòng', is_fixed: true }], engShiftName: 'WORK', dateStr: '06/09/2026', legendHtml: '' }).join('')
  assert.match(ws, /ROOM ATTENDANT WORK WORKSHEET/)
  assert.match(ws, /HOUSEKEEPING ATTENDANT: <span style="display:inline-block;width:220px;border-bottom:1px solid #475569;">&nbsp;<\/span>/)
  assert.match(ws, />305</)
  const sup = supervisorChecklistHtml({ rooms, cols: [{ label: 'Room' }, { label: 'Type' }, { label: 'Status' }, { label: 'Remark' }], engShiftName: 'WORK', dateStr: '06/09/2026', legendHtml: '', printedAt: 'x' })
  assert.match(sup, /FL \/ SUPERVISOR CHECK LIST/)
  assert.match(sup, /TOTAL ROOMS: <strong style="font-size:12px;color:#0f172a;">1<\/strong>/)
})

test('row 515: room map and the assignment screen both print through the shared templates', () => {
  for (const source of [roomMap, printTasks]) {
    assert.match(source, /worksheetPagesHtml\(/)
    assert.match(source, /supervisorChecklistHtml\(/)
  }
  assert.doesNotMatch(roomMap, /PHIẾU KIỂM TRA SUPERVISOR/)
})
