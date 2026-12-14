import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

const menu = readFileSync(new URL('../src/components/ReportHeaderMenuTree.vue', import.meta.url), 'utf8')
const layout = readFileSync(new URL('../src/layouts/MainLayout.vue', import.meta.url), 'utf8')

test('Task 586: menu báo cáo tự giãn theo tên dài nhất', () => {
  assert.match(menu, /\.pms-report-menu \{ width: max-content;/)
  assert.match(menu, /max-width: min\(560px, calc\(100vw - 28px\)\)/)
})

test('Task 586: khung chứa menu báo cáo không bị giới hạn 240px', () => {
  assert.match(layout, /item\.reportSlot \? '' : 'max-w-\[240px\]'/)
})
