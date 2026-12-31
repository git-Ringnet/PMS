import test from 'node:test'
import assert from 'node:assert/strict'

import { exportCellValue } from '../src/utils/general-search-export.js'

const helpers = { date: value => `D:${value}`, statusText: value => `S:${value}` }

test('xuất excel: cột loại phòng, tình trạng, ngày, công ty giống trên bảng', () => {
  const room = { room_class: { code: 'SUP' }, original_room_class: { code: 'DLX' }, room_status: 0, arrival_date: '2026-09-03', children: 0 }
  assert.equal(exportCellValue(room, 'actual_room_class', helpers), 'SUP')
  assert.equal(exportCellValue(room, 'original_room_class', helpers), 'DLX')
  assert.equal(exportCellValue(room, 'room_status', helpers), 'S:0')
  assert.equal(exportCellValue(room, 'arrival_date', helpers), 'D:2026-09-03')
  assert.equal(exportCellValue(room, 'children', helpers), 0)
  assert.equal(exportCellValue({ operation_status: 1 }, 'operation_status', helpers), 'S:1')
  assert.equal(exportCellValue({ company: null }, 'company', helpers), 'KHÁCH LẺ')
  assert.equal(exportCellValue({ dob: null }, 'dob', helpers), '')
})
