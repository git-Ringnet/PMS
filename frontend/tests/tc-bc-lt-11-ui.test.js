import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import test from 'node:test'
import { maskDateInput } from '../src/pages/reservation/components/room-info-date-utils.js'

test('ReportsPage exposes Excel, PDF, Word and Print actions using h-8 toolbar buttons', async () => {
  const source = await readFile(new URL('../src/pages/reports/ReportsPage.vue', import.meta.url), 'utf8')
  assert.match(source, /@click="exportReportForTab\(activeTab, 'xlsx'\)"[^>]*class="btn-pms-secondary h-8"/)
  assert.match(source, /@click="exportReportForTab\(activeTab, 'pdf'\)"[^>]*class="btn-pms-secondary h-8"/)
  assert.match(source, /@click="exportReportForTab\(activeTab, 'docx'\)"[^>]*class="btn-pms-secondary h-8"/)
  assert.match(source, /@click="printReportForTab\(activeTab\)"[^>]*h-8/)
})

test('ReportDateRangePicker supports typed dd/mm/yyyy masking, clear buttons, and 12px FE typography', async () => {
  const source = await readFile(new URL('../src/components/ReportDateRangePicker.vue', import.meta.url), 'utf8')
  assert.match(source, /maskDateInput/)
  assert.match(source, /placeholder="dd\/mm\/yyyy"/)
  assert.match(source, /@click\.stop="clearDraftDate\('start'\)"/)
  assert.match(source, /@click\.stop="clearDraftDate\('end'\)"/)
  assert.doesNotMatch(source, /\btext-sm\b/)

  assert.equal(maskDateInput('18', false, true), '18/')
  assert.equal(maskDateInput('18/12', false, true), '18/12/')
  assert.equal(maskDateInput('18/5', false, true), '18/05/')
  assert.equal(maskDateInput('18/15', false, true), '18/12/')
})
