import assert from 'node:assert/strict'
import { test } from 'node:test'
import { clearSessionDate, hasRolledSinceLogin, isSignalForBranch, isStaleAuditSignal, readSessionDate } from './night-audit-session.js'

const memoryStorage = () => {
  const data = new Map()
  return {
    getItem: key => data.get(key) ?? null,
    setItem: (key, value) => data.set(key, value),
    removeItem: key => data.delete(key),
  }
}

test('máy lỡ tín hiệu: ngày server mới hơn lúc đăng nhập thì phải đăng xuất, tải lại trang vẫn nhớ', () => {
  const storage = memoryStorage()
  assert.equal(hasRolledSinceLogin(storage, 'HKT1', '2026-09-06'), false)
  assert.equal(hasRolledSinceLogin(storage, 'HKT1', '2026-09-06'), false)
  assert.equal(hasRolledSinceLogin(storage, 'HKT1', '2026-09-07'), true)
  assert.equal(hasRolledSinceLogin(storage, 'HKT1', '2026-09-07'), true)
})

test('đăng nhập lại hoặc đổi chi nhánh thì lấy mốc mới, không đăng xuất nhầm', () => {
  const storage = memoryStorage()
  hasRolledSinceLogin(storage, 'HKT2', '2026-08-31')
  assert.equal(hasRolledSinceLogin(storage, 'HKT1', '2026-09-07'), false)
  assert.equal(readSessionDate(storage, 'hkt1'), '2026-09-07')
  clearSessionDate(storage)
  assert.equal(hasRolledSinceLogin(storage, 'HKT1', '2026-09-08'), false)
})

test('không có ngày hoặc ngày lùi lại thì không đăng xuất', () => {
  const storage = memoryStorage()
  hasRolledSinceLogin(storage, 'HKT1', '2026-09-07')
  assert.equal(hasRolledSinceLogin(storage, 'HKT1', null), false)
  assert.equal(hasRolledSinceLogin(storage, 'HKT1', '2026-09-05'), false)
  assert.equal(hasRolledSinceLogin(storage, 'HKT1', '2026-09-06'), true)
})

test('chỉ nhận tín hiệu của đúng chi nhánh', () => {
  assert.equal(isSignalForBranch({ branch_code: 'HKT2' }, 'HKT1'), false)
  assert.equal(isSignalForBranch({ branch_code: 'hkt1' }, 'HKT1'), true)
  assert.equal(isSignalForBranch({}, 'HKT1'), false)
  assert.equal(isSignalForBranch({}, null), false)
})

test('bỏ qua tín hiệu của lần sang ngày trước khi đăng nhập', () => {
  assert.equal(isStaleAuditSignal({ target_date: '2026-09-07' }, '2026-09-07'), true)
  assert.equal(isStaleAuditSignal({ target_date: '2026-09-08' }, '2026-09-07'), false)
  assert.equal(isStaleAuditSignal({ target_date: '2026-09-08' }, null), false)
  assert.equal(isStaleAuditSignal({}, '2026-09-07'), false)
})
