import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import { test } from 'node:test'
import { compileScript, parse } from '@vue/compiler-sfc'
import { computed, effectScope, nextTick, reactive, ref, watch } from 'vue'

// Run the page's actual setup and watchers with deterministic network/lifecycle
// timing. No browser, credentials, tenant database or report execution is used.
const source = await readFile(new URL('./ReportsPage.vue', import.meta.url), 'utf8')
const { descriptor } = parse(source)
const compiled = compileScript(descriptor, { id: 'report-workspace-regression' })
let setup = descriptor.scriptSetup.content
for (const node of [...compiled.scriptSetupAst].reverse()) {
  if (node.type === 'ImportDeclaration') setup = setup.slice(0, node.start) + setup.slice(node.end)
}

const clone = value => JSON.parse(JSON.stringify(value))
const deferred = () => {
  let resolve, reject
  const promise = new Promise((yes, no) => { resolve = yes; reject = no })
  return { promise, resolve, reject }
}
const armyKey = '5:8:/reports'
const navyKey = '5:10:/reports'
const schema = [{ name: 'p_date', default: '2026-08-31' }]
const report = (id = 50, code = 'REVENUE_ARMY') => ({
  id, code, name: code, parameter_ui_schema: schema,
  templates: [{ id: 4, is_default: true }],
})
const workspace = (id = 50, code = 'REVENUE_ARMY', rows = [{ Amount: 123 }]) => ({
  activeTabId: id,
  openTabs: [{
    reportId: id, code, parameters: { p_date: '2026-08-31' }, parameterOptions: {},
    selectedTemplateId: 4, templateSelections: { [code]: 4 },
    dataset: { fields: [{ name: 'Amount' }], rows }, renderedHtml: '<p>synthetic report</p>',
    executionReportCode: code,
  }],
})

const harness = ({ cached = { [armyKey]: workspace() }, query = { report: 'REVENUE_ARMY' }, hydration } = {}) => {
  const mounted = [], unmounted = [], requests = [], writes = [], toasts = [], replacements = []
  const persisted = clone(cached)
  const listeners = new Map(), timers = new Map()
  let clock = 0, timerId = 0
  const window = {
    setTimeout(fn, delay) { const id = ++timerId; timers.set(id, { fn, time: clock + delay }); return id },
    clearTimeout(id) { timers.delete(id) },
    addEventListener(name, fn) { listeners.set(name, fn) },
    removeEventListener(name, fn) { if (listeners.get(name) === fn) listeners.delete(name) },
  }
  const auth = reactive({
    user: { id: 5 }, activeBranch: { id: 8 }, systemDate: '2026-08-31',
    permissions: ['mgmt.report.view'], isSuperAdmin: false, setSystemDate() {},
  })
  const route = reactive({ path: '/reports', query: { ...query } })
  const environment = {
    computed, reactive, ref, watch, window,
    localStorage: { getItem: () => null },
    onMounted: fn => mounted.push(fn), onBeforeUnmount: fn => unmounted.push(fn),
    useAuthStore: () => auth, useRoute: () => route,
    useRouter: () => ({ replace: value => { replacements.push(clone(value)); Object.assign(route, value) } }),
    useUiStore: () => ({ showToast: (...args) => toasts.push(args) }),
    useReportStore: () => ({
      hydratePmsWorkspaces: async () => { if (hydration) await hydration.promise },
      getPmsWorkspace: key => persisted[key] || null,
      savePmsWorkspace: (key, value) => { writes.push({ key, value: clone(value) }); persisted[key] = clone(value) },
    }),
    http: {
      get(url) {
        if (url === '/system-date') return Promise.resolve({ data: { data: { system_date: '2026-08-31' } } })
        assert.equal(url, '/report-definitions', 'restoring workspace must not execute a report or query another endpoint')
        const pending = deferred()
        requests.push({ ...pending, branch: auth.activeBranch.id, user: auth.user.id })
        return pending.promise
      },
      post() { assert.fail('workspace restoration must not call execute/render/export') },
    },
  }
  const scope = effectScope()
  const page = scope.run(() => new Function(...Object.keys(environment), `${setup}\nreturn {
    openTabs, activeTabId, reports, loading, snapshotMatchesReport, createReportTab,
    saveWorkspace, flushWorkspaceSave, loadReports, closeTab, isParameterDisabled,
    dropdownSearch, dropdownKey, isSearchableSelect, filteredParameterOptions,
    multiSelectAllValues, clearMultiSelect, clearSelectValue, selectedSelectLabel,
  }`)(...Object.values(environment)))
  const settle = async () => { await Promise.resolve(); await nextTick(); await Promise.resolve(); await nextTick() }
  const mount = () => Promise.all(mounted.map(fn => fn()))
  const advance = async milliseconds => {
    const until = clock + milliseconds
    while (true) {
      const next = [...timers].filter(([, timer]) => timer.time <= until).sort((a, b) => a[1].time - b[1].time)[0]
      if (!next) break
      const [id, timer] = next; timers.delete(id); clock = timer.time; timer.fn()
      await settle()
    }
    clock = until; await settle()
  }
  const answer = async (index, reports = [report()]) => {
    requests[index].resolve({ data: { data: reports } }); await settle()
  }
  const unmount = () => { unmounted.forEach(fn => fn()); scope.stop() }
  return { page, auth, route, persisted, requests, writes, toasts, replacements, window, listeners, settle, mount, advance, answer, unmount }
}

test('pagehide before hydration or during initial catalogue load preserves cached workspace', async t => {
  const hydration = deferred()
  const h = harness({ hydration }); t.after(h.unmount)
  const mounting = h.mount()
  h.listeners.get('pagehide')()
  assert.deepEqual(h.persisted[armyKey], workspace())
  hydration.resolve(); await h.settle()
  assert.equal(h.requests.length, 1)
  await h.advance(100)
  h.listeners.get('pagehide')()
  assert.deepEqual(h.persisted[armyKey], workspace())
  await h.answer(0); await mounting
  assert.deepEqual(h.page.openTabs.value[0].dataset.rows, [{ Amount: 123 }])
})

test('Army -> Navy -> Army reload at 100ms never writes transitional empty tabs into the destination', async t => {
  const cached = { [armyKey]: workspace(), [navyKey]: workspace(60, 'NAVY_REPORT', [{ Amount: 456 }]) }
  const h = harness({ cached }); t.after(h.unmount)
  const mounting = h.mount(); await h.settle(); await h.answer(0); await mounting
  h.page.openTabs.value[0].parameters.p_date = '2026-08-30'; await h.settle()
  h.auth.activeBranch = { id: 10 }; await h.settle()
  assert.equal(h.requests[1].branch, 10)
  await h.advance(100); h.listeners.get('pagehide')()
  assert.deepEqual(h.persisted[navyKey], cached[navyKey])
  assert.equal(h.persisted[armyKey].openTabs[0].parameters.p_date, '2026-08-30')
  // Finish the target load, then model returning with another in-flight load.
  h.route.query = { report: 'NAVY_REPORT' }
  await h.answer(1, [report(60, 'NAVY_REPORT')])
  assert.deepEqual(h.page.openTabs.value[0].dataset.rows, [{ Amount: 456 }])
  h.auth.activeBranch = { id: 8 }; await h.settle()
  await h.advance(200); h.listeners.get('pagehide')()
  assert.deepEqual(h.persisted[armyKey].openTabs[0].dataset.rows, [{ Amount: 123 }])
  const persistedAfterReload = clone(h.persisted)
  const reloaded = harness({ cached: persistedAfterReload }); t.after(reloaded.unmount)
  const remounting = reloaded.mount(); await reloaded.settle(); await reloaded.answer(0); await remounting
  assert.deepEqual(reloaded.page.openTabs.value[0].dataset.rows, [{ Amount: 123 }])
  assert.equal(reloaded.page.openTabs.value[0].renderedHtml, '<p>synthetic report</p>')
})

test('out-of-order branch catalogue responses cannot replace current tabs, route or loading state', async t => {
  const h = harness(); t.after(h.unmount)
  const mounting = h.mount(); await h.settle(); await h.answer(0); await mounting
  h.auth.activeBranch = { id: 10 }; await h.settle()
  h.auth.activeBranch = { id: 8 }; await h.settle()
  await h.answer(1, [report(60, 'STALE_NAVY')])
  assert.equal(h.page.loading.value, true)
  assert.deepEqual(h.page.openTabs.value, [])
  await h.answer(2)
  assert.deepEqual(h.page.openTabs.value[0].dataset.rows, [{ Amount: 123 }])
  assert.equal(h.page.reports.value[0].code, 'REVENUE_ARMY')
  assert.equal(h.page.loading.value, false)
  assert.equal(h.route.query.report, 'REVENUE_ARMY')
  h.auth.activeBranch = { id: 10 }; await h.settle()
  h.auth.activeBranch = { id: 8 }; await h.settle()
  await h.answer(4)
  await h.answer(3, [report(60, 'LATE_NAVY')])
  assert.equal(h.page.reports.value[0].code, 'REVENUE_ARMY')
  assert.deepEqual(h.page.openTabs.value[0].dataset.rows, [{ Amount: 123 }])
  assert.equal(h.route.query.report, 'REVENUE_ARMY')
})

test('failed or unmounted catalogue requests preserve the target snapshot', async t => {
  const h = harness(); t.after(h.unmount)
  const mounting = h.mount(); await h.settle()
  h.requests[0].reject(new Error('synthetic network failure')); await mounting
  h.listeners.get('pagehide')()
  assert.deepEqual(h.persisted[armyKey], workspace())
  assert.equal(h.toasts.length, 1)
  const loading = h.page.loadReports(); await h.settle()
  h.unmount(); await h.answer(1); await loading
  assert.deepEqual(h.persisted[armyKey], workspace())
  assert.equal(h.page.openTabs.value.length, 0)
  assert.equal(h.listeners.size, 0)
})

test('successful restore on dashboard/embedded routes persists edits and intentionally closed tabs', async t => {
  for (const path of ['/reports', '/frontdesk', '/housekeeping', '/reservation']) {
    const rows = path === '/housekeeping' ? [] : [{ Amount: 123 }]
    const h = harness({ cached: { [armyKey]: workspace(50, 'REVENUE_ARMY', rows) }, query: path === '/reports' ? {} : { tab: 'reports' } }); t.after(h.unmount)
    h.route.path = path
    const mounting = h.mount(); await h.settle(); await h.answer(0); await mounting
    assert.equal(h.page.openTabs.value[0].renderedHtml, '<p>synthetic report</p>')
    assert.deepEqual(h.page.openTabs.value[0].dataset.rows, rows)
    h.page.openTabs.value[0].parameters.p_date = '2026-08-29'; await h.settle(); await h.advance(150)
    assert.equal(h.persisted[armyKey].openTabs[0].parameters.p_date, '2026-08-29')
    h.page.closeTab(50); await h.settle(); await h.advance(150)
    assert.deepEqual(h.persisted[armyKey], { activeTabId: null, openTabs: [] })
  }
})

test('user-key switch during hydration does not load early or leak the previous user workspace', async t => {
  const hydration = deferred()
  const otherKey = '6:8:/reports'
  const other = workspace(60, 'OTHER_USER', [{ Amount: 456 }])
  const h = harness({ cached: { [armyKey]: workspace(), [otherKey]: other }, hydration }); t.after(h.unmount)
  const mounting = h.mount(); h.auth.user = { id: 6 }; await h.settle()
  assert.equal(h.requests.length, 0)
  h.listeners.get('pagehide')()
  assert.deepEqual(h.persisted[otherKey], other)
  hydration.resolve(); await h.settle(); await h.answer(0, [report(60, 'OTHER_USER')]); await mounting
  assert.deepEqual(h.page.openTabs.value[0].dataset.rows, [{ Amount: 456 }])
  h.listeners.get('pagehide')()
  assert.deepEqual(h.persisted[armyKey], workspace())
})

test('restoration still invalidates datasets for genuinely changed parameter schemas', t => {
  const h = harness(); t.after(h.unmount)
  const snapshot = workspace().openTabs[0]
  assert.equal(h.page.snapshotMatchesReport(report(), snapshot), true)
  assert.equal(h.page.createReportTab(report(), snapshot).renderedHtml, '<p>synthetic report</p>')
  for (const parameter_ui_schema of [[], [...schema, { name: 'p_new' }]]) {
    const changed = { ...report(), parameter_ui_schema }
    assert.equal(h.page.snapshotMatchesReport(changed, snapshot), false)
    assert.equal(h.page.createReportTab(changed, snapshot).dataset, null)
    assert.equal(h.page.createReportTab(changed, snapshot).renderedHtml, '')
  }
})

test('disabled_when evaluates parameter conditions cleanly on time and conditional inputs', t => {
  const h = harness(); t.after(h.unmount)
  const tab = h.page.createReportTab({
    ...report(99, 'TOTAL_REVENUE'),
    parameter_ui_schema: [
      { name: 'p_view_by_time', label: 'Theo giờ', control: 'checkbox', default: false },
      { name: 'p_from_time', label: 'Từ giờ', control: 'time', default: '00:00', disabled_when: { parameter: 'p_view_by_time', truthy: false } },
      { name: 'p_extra', label: 'Ghi chú', control: 'text', default: '', disabled_when: { parameter: 'p_mode', equals: 'LOCKED' } },
    ],
  })
  assert.equal(h.page.isParameterDisabled(tab, { name: 'p_from_time', disabled_when: { parameter: 'p_view_by_time', truthy: false } }), true)
  tab.parameters.p_view_by_time = true
  assert.equal(h.page.isParameterDisabled(tab, { name: 'p_from_time', disabled_when: { parameter: 'p_view_by_time', truthy: false } }), false)
  tab.parameters.p_mode = 'LOCKED'
  assert.equal(h.page.isParameterDisabled(tab, { name: 'p_extra', disabled_when: { parameter: 'p_mode', equals: 'LOCKED' } }), true)
})

test('searchable select and universal multi-select filter, select all, and clear cleanly', t => {
  const h = harness(); t.after(h.unmount)
  const companyParam = {
    name: 'p_company_id',
    label: 'Công ty',
    control: 'select',
    options_source: 'companies',
    options: [
      { value: '0', label: 'Tất cả' },
      { value: '1', label: 'Công ty TNHH Du lịch HKT' },
      { value: '2', label: 'Saigontourist' },
    ],
  }
  const smallSelect = {
    name: 'p_order',
    label: 'Thứ tự',
    control: 'select',
    options: [{ value: 'ASC', label: 'Tăng dần' }, { value: 'DESC', label: 'Giảm dần' }],
  }
  const serviceParam = {
    name: 'p_services',
    label: 'Dịch vụ',
    control: 'multi-select',
    options: [
      { value: 'RM', label: 'Tiền phòng' },
      { value: 'MB', label: 'Minibar' },
      { value: 'LA', label: 'Giặt ủi' },
    ],
  }
  const tab = h.page.createReportTab({
    ...report(88, 'COMPANY_DEBT'),
    parameter_ui_schema: [companyParam, smallSelect, serviceParam],
  })

  assert.equal(h.page.isSearchableSelect(tab, companyParam), true)
  assert.equal(h.page.isSearchableSelect(tab, smallSelect), false)

  // Vietnamese diacritic-insensitive search
  h.page.dropdownSearch[h.page.dropdownKey(tab, companyParam)] = 'du lich'
  const filteredCompanies = h.page.filteredParameterOptions(tab, companyParam)
  assert.equal(filteredCompanies.length, 1)
  assert.equal(filteredCompanies[0].value, '1')

  tab.parameters.p_company_id = '1'
  assert.equal(h.page.selectedSelectLabel(tab, companyParam), 'Công ty TNHH Du lịch HKT')
  h.page.clearSelectValue(tab, companyParam)
  assert.equal(tab.parameters.p_company_id, '0')

  // Multi-select select-all & quick clear
  assert.deepEqual(h.page.multiSelectAllValues(tab, serviceParam), ['RM', 'MB', 'LA'])
  tab.parameters.p_services = h.page.multiSelectAllValues(tab, serviceParam)
  h.page.clearMultiSelect(tab, serviceParam)
  assert.deepEqual(tab.parameters.p_services, [])
})
