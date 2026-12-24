import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'

const modalSource = readFileSync(resolve(import.meta.dirname, 'TemplateEditorModal.vue'), 'utf8')

test('TemplateEditorModal exposes visible Undo and Redo buttons wired to undoDesigner and redoDesigner', () => {
  assert.match(modalSource, /Undo2\b/)
  assert.match(modalSource, /Redo2\b/)
  assert.match(modalSource, /@click="undoDesigner"/)
  assert.match(modalSource, /@click="redoDesigner"/)
  assert.match(modalSource, /:disabled="!canUndo"/)
  assert.match(modalSource, /:disabled="!canRedo"/)
  assert.match(modalSource, /Hoàn tác/)
  assert.match(modalSource, /Làm lại/)
})

test('togglePreviewReportCondition syncs parameter_ui_schema default and marks condition configuration dirty', () => {
  const start = modalSource.indexOf('const togglePreviewReportCondition =')
  const end = modalSource.indexOf('const saveReportConditionConfiguration =', start)
  assert.ok(start >= 0 && end > start, 'Missing togglePreviewReportCondition block')
  const fnSource = modalSource.slice(start, end)
  assert.match(fnSource, /parameter_ui_schema/)
  assert.match(fnSource, /schemaParam\.default\s*=\s*nextValue/)
  assert.match(fnSource, /reportConditionConfigurationDirty\.value\s*=\s*true/)
})

test('table compiler dynamically recalculates group header, group footer and tfoot colspans', () => {
  assert.match(modalSource, /alignGroupHeaderCells/)
  assert.match(modalSource, /alignCustomRowCells/)
  assert.match(modalSource, /alignGroupFooterHtml/)
})
