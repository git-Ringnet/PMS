import test from 'node:test'
import assert from 'node:assert/strict'
import { isResidenceRowVisible, stayStartRoom } from '../src/utils/residence-room-visibility.js'

const day = d => new Date(2026, 8, d).getTime()
const rows = (rooms, target, filters = {}) => rooms.filter(room => {
  const start = stayStartRoom(rooms, room)
  return isResidenceRowVisible({
    status: room.status,
    arrTime: day(room.arr),
    depTime: day(room.dep),
    isStayedThenMoved: start !== room && start.arr < room.arr,
    isSameDayMoved: start !== room && start.arr === room.arr,
  }, day(target), filters)
}).map(room => room.no)

// Dòng 650: 603 đến 05/09, ngày 06/09 chuyển sang 703 rồi chuyển tiếp sang 803.
const chain = [
  { id: 1, no: '603', status: 100, arr: 5, dep: 6, move_room: 2 },
  { id: 2, no: '703', status: 100, arr: 6, dep: 6, move_room: 3 },
  { id: 3, no: '803', status: 1, arr: 6, dep: 8, move_room: null },
]

test('dòng 650: chuyển nhiều lần trong ngày, 803 chỉ hiện khi tick Phòng chuyển', () => {
  assert.deepEqual(rows(chain, 5), ['603'])
  assert.deepEqual(rows(chain, 6), [])
  assert.deepEqual(rows(chain, 6, { roomMove: true }), ['803'])
  assert.deepEqual(rows(chain, 7, { inHouse: true }), ['803'])
})

test('phòng giữa chuỗi có ở qua đêm cũng là phòng chuyển', () => {
  const stayed = [chain[0], { ...chain[1], dep: 7 }, { ...chain[2], arr: 7 }]
  assert.deepEqual(rows(stayed, 6), [])
  assert.deepEqual(rows(stayed, 6, { roomMove: true }), ['703'])
  assert.deepEqual(rows(stayed, 7), [])
  assert.deepEqual(rows(stayed, 7, { roomMove: true }), ['803'])
})

test('note 20/11: vừa check in rồi chuyển nhiều lần trong ngày đến vẫn hiện, không cần tick', () => {
  const sameDay = [{ ...chain[0], arr: 6 }, chain[1], chain[2]]
  assert.deepEqual(rows(sameDay, 6), ['803'])
})

test('dữ liệu chuyển phòng vòng lặp không làm treo màn hình', () => {
  const loop = [{ id: 1, move_room: 2 }, { id: 2, move_room: 1 }]
  assert.ok(stayStartRoom(loop, loop[0]))
})
