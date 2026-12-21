import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'

const source = readFileSync(resolve(import.meta.dirname, '../src/pages/reports/components/DashboardOverview.vue'), 'utf8')

test('dòng 621: Phòng đến / Phòng đi hiện số đã đến, đã đi trên tổng như Sơ đồ phòng', () => {
  assert.match(source, /act-value">\{\{ formatNumber\(activity\.arrivals_checked_in\) \}\} <span class="act-total">\/ \{\{ formatNumber\(activity\.arrivals_total\)/)
  assert.match(source, /act-value">\{\{ formatNumber\(activity\.departures_checked_out\) \}\} <span class="act-total">\/ \{\{ formatNumber\(activity\.departures_total\)/)
})

test('dòng 635: Top 5 hiện công suất phòng giống báo cáo Công suất công ty', () => {
  assert.match(source, /formatPercent\(row\.occupancy_rate\)/)
  assert.doesNotMatch(source, /row\.share/)
})
