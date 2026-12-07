import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

const src = readFileSync(new URL('../src/pages/reservation/RoomMapPage.vue', import.meta.url), 'utf8')

test('Room map vị trí chính xác: Ngang đặt phòng tại Hàng/Cột của Định nghĩa phòng', () => {
  assert.match(src, /baseStyle\.gridRow = String\(room\.grid_row\)\r?\n\s*\/\/[^\r\n]*\r?\n\s*baseStyle\.gridColumn = String\(Number\(room\.grid_column\) \+ 2\)/)
})

test('Room map vị trí chính xác: Dọc đổi trục - Hàng là cột tầng, Cột là ô thứ mấy (vd 1602 -> dòng tầng 16, ô 2)', () => {
  assert.match(src, /if \(isExactVertical\(\)\) \{[^}]*baseStyle\.gridColumn = String\(room\.grid_row\)\s*baseStyle\.gridRow = String\(Number\(room\.grid_column\) \+ 1\)/)
  assert.match(src, /gridTemplateRows: `auto repeat\(\$\{maxColumn\}, \$\{settings\.value\.roomHeight\}px\)`/)
  assert.match(src, /return \{ \.\.\.getFloorPillStyle\(\), gridRow: '1', gridColumn: String\(gridRow\) \}/)
  assert.match(src, /const rowDelta = isExactVertical\(\) \? dataColumnDelta : dataRowDelta/)
})

test('Nhãn tầng lấy đúng giá trị cột floor, không kèm số lượng phòng', () => {
  assert.match(src, /<span :style="getFloorTitleStyle\(\)">\{\{ floor \}\}<\/span>/)
  assert.doesNotMatch(src, /roomMap\.roomsCount/)
})
