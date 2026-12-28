import assert from 'node:assert/strict'
import { after, beforeEach, test } from 'node:test'
import { fileURLToPath } from 'node:url'
import { createServer } from 'vite'

// Chạy store thật, chỉ thay lớp mạng và trình duyệt.
const data = new Map()
const storage = {
  getItem: key => data.get(key) ?? null,
  setItem: (key, value) => data.set(key, String(value)),
  removeItem: key => data.delete(key),
}
const location = { pathname: '/frontdesk', search: '', hash: '', host: 'localhost', hostname: 'localhost', protocol: 'http:', origin: 'http://localhost', href: '' }
const history = { state: {}, replaceState() {}, pushState() {} }
Object.assign(globalThis, { localStorage: storage, sessionStorage: storage, location, history })
globalThis.window = { location, history, localStorage: storage, sessionStorage: storage, addEventListener() {}, removeEventListener() {} }
globalThis.document = { createElement: () => ({ style: {}, setAttribute() {}, appendChild() {} }), addEventListener() {}, removeEventListener() {}, querySelector: () => null, documentElement: { style: {}, classList: { add() {}, remove() {} } } }

const vite = await createServer({
  root: fileURLToPath(new URL('../../', import.meta.url)),
  server: { middlewareMode: true, hmr: false, ws: false, watch: null },
  appType: 'custom', logLevel: 'error', optimizeDeps: { noDiscovery: true },
})
after(() => vite.close())

const { createPinia, setActivePinia } = await vite.ssrLoadModule('pinia')
const { default: http } = await vite.ssrLoadModule('/src/services/http.js')
const { default: router } = await vite.ssrLoadModule('/src/router/index.js')
const { useAuthStore } = await vite.ssrLoadModule('/src/stores/auth-store.js')
const { useNightAuditStore } = await vite.ssrLoadModule('/src/stores/night-audit-store.js')
router.push = async () => {}

let server, calls
http.defaults.adapter = async config => {
  calls.push(config.url)
  if (server.offline) throw new Error('Network Error')
  const body = {
    '/system-date': { success: true, data: { system_date: server.date } },
    '/night-audit/check-status': { success: true, data: { system_date: server.date, is_running: server.running, latest_run: server.run } },
    '/night-audit/run': { success: true, target_date: '2026-09-07' },
  }[config.url] || {}
  return { data: body, status: 200, statusText: 'OK', headers: {}, config }
}

let auth, audit
const login = async () => {
  auth.token = 'token'
  storage.setItem('selected_branch_code', 'HKT1')
  await audit.checkSystemDate()
}
beforeEach(async () => {
  data.clear()
  calls = []
  server = { date: '2026-09-06', running: false, run: null, offline: false }
  setActivePinia(createPinia())
  auth = useAuthStore()
  audit = useNightAuditStore()
  await login()
})
const settle = async () => { for (let i = 0; i < 20; i++) await new Promise(resolve => setImmediate(resolve)) }
const rollServer = date => {
  server.date = date
  server.run = { status: 'succeeded', username: 'letan', target_system_date: date, finished_at: '2026-12-25T15:07:55+07:00' }
}

test('máy lỡ tín hiệu tự đăng xuất, đăng nhập lại cùng tab vẫn tự kiểm tra được lần sau', async t => {
  t.mock.timers.enable({ apis: ['setTimeout'] })
  await audit.checkSystemDate()
  assert.equal(audit.auditRunStatus, 'idle')

  for (const date of ['2026-09-07', '2026-09-08']) {
    rollServer(date)
    await audit.checkSystemDate()
    assert.equal(audit.auditRunStatus, 'succeeded')
    assert.match(audit.finishStepText, /25-12-2026 .*letan/)
    t.mock.timers.tick(3000)
    await settle()
    assert.equal(auth.token, null)
    assert.equal(audit.auditRunStatus, 'idle')
    await login()
    assert.equal(audit.auditRunStatus, 'idle')
  }
})

test('sang ngày ở chi nhánh khác không ảnh hưởng, đúng chi nhánh thì đăng xuất', async t => {
  t.mock.timers.enable({ apis: ['setTimeout'] })
  const payload = { target_date: '2026-09-07', step_order: 3 }
  for (const status of ['started', 'progress', 'completed', 'failed']) {
    audit.handleRealtimeEvent({ status, branch_code: 'HKT2', payload })
    assert.equal(audit.showModal, false)
  }
  audit.handleRealtimeEvent({ status: 'completed', branch_code: 'HKT1', payload: { target_date: '2026-09-06' } })
  assert.equal(audit.showModal, false, 'tín hiệu của lần sang ngày trước khi đăng nhập')

  audit.handleRealtimeEvent({ status: 'progress', branch_code: 'HKT1', payload })
  assert.equal(audit.auditRunStatus, 'running')
  audit.handleRealtimeEvent({ status: 'completed', branch_code: 'HKT1', payload })
  t.mock.timers.tick(3000)
  await settle()
  assert.equal(auth.token, null)
})

test('thấy tiến trình nhưng lỡ tín hiệu kết thúc thì không bị kẹt', async t => {
  t.mock.timers.enable({ apis: ['setTimeout'] })
  audit.handleRealtimeEvent({ status: 'progress', branch_code: 'HKT1', payload: { target_date: '2026-09-07', step_order: 3 } })
  rollServer('2026-09-07')
  await audit.checkSystemDate()
  assert.equal(audit.auditRunStatus, 'succeeded')
})

test('mất mạng hoặc chưa đăng nhập thì không đăng xuất nhầm', async () => {
  server.offline = true
  await audit.checkSystemDate()
  assert.equal(audit.auditRunStatus, 'idle')
  assert.equal(auth.token, 'token')

  server.offline = false
  rollServer('2026-09-07')
  auth.token = null
  calls = []
  await audit.checkSystemDate()
  assert.deepEqual(calls, [])
})

test('máy bấm sang ngày đăng xuất như cũ', async t => {
  t.mock.timers.enable({ apis: ['setTimeout'] })
  assert.equal((await audit.triggerNightAudit()).success, true)
  t.mock.timers.tick(3000)
  await settle()
  assert.equal(auth.token, null)
  assert.equal(audit.isInitiator, false)
})
