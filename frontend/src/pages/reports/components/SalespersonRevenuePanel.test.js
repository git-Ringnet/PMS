import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'

const panelSource = readFileSync(resolve(import.meta.dirname, 'SalespersonRevenuePanel.vue'), 'utf8')

test('SalespersonRevenuePanel follows H632 layout without time filter, Spa, or Showroom columns', () => {
  assert.match(panelSource, /Chọn ngày/)
  assert.match(panelSource, /Chế độ lọc/)
  assert.match(panelSource, /<option value="1">Theo ngày đến<\/option>/)
  assert.match(panelSource, /<option value="2">Theo đêm phòng ở<\/option>/)
  assert.match(panelSource, /Người Bán/)
  assert.match(panelSource, /Phòng Miễn Phí/)
  assert.match(panelSource, /Doanh Thu Không Bao Gồm Thuế/)
  assert.match(panelSource, /Người Tạo/)
  assert.match(panelSource, /Người Lớn/)
  assert.match(panelSource, /Trẻ Em/)
  assert.doesNotMatch(panelSource, /Doanh Thu Spa|Doanh thu Spa/i)
  assert.doesNotMatch(panelSource, /Doanh Thu Showroom|Doanh thu Showroom/i)
  assert.doesNotMatch(panelSource, /Xem theo khung giờ/i)
  assert.match(panelSource, /data-no-translate/)
  assert.match(panelSource, /@dblclick="handleBookingDblClick/)
})
