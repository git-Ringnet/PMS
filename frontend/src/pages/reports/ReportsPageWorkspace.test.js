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

const harness = ({ cached = { [armyKey]: workspace() }, query = { report: 'REVENUE_ARMY' }, path = '/reports', hydration, canOpen = () => true, settings = {}, lang, dictionary = { version: '' }, onGet, onPost } = {}) => {
  const mounted = [], unmounted = [], activated = [], deactivated = [], requests = [], postCalls = [], getCalls = [], writes = [], toasts = [], replacements = [], pushes = [], openedUrls = [], settingUpdates = []
  const persisted = clone(cached)
  const localStore = new Map(lang ? [['pms_lang', lang]] : [])
  const listeners = new Map(), timers = new Map()
  let clock = 0, timerId = 0
  const window = {
    setTimeout(fn, delay) { const id = ++timerId; timers.set(id, { fn, time: clock + delay }); return id },
    clearTimeout(id) { timers.delete(id) },
    addEventListener(name, fn) { listeners.set(name, fn) },
    removeEventListener(name, fn) { if (listeners.get(name) === fn) listeners.delete(name) },
    open(href) { openedUrls.push(href) },
  }
  const auth = reactive({
    user: { id: 5 }, activeBranch: { id: 8 }, systemDate: '2026-08-31',
    permissions: ['mgmt.report.view'], isSuperAdmin: false, settings: reactive({ ...settings }),
    setSystemDate() {},
    updateUserSettings: async (patch) => { settingUpdates.push(clone(patch)); Object.assign(auth.settings, patch) },
  })
  const route = reactive({ path, query: { ...query } })
  const resolveModulePath = (p) => {
    const value = String(p || '')
    if (value.startsWith('/frontdesk')) return '/frontdesk'
    if (value.startsWith('/housekeeping')) return '/housekeeping'
    if (value.startsWith('/reports')) return '/reports'
    return '/reservation'
  }
  const isEditMode = ref(false), dictionaryRevision = ref(0)
  const environment = {
    isEditMode, dictionaryRevision, dictionaryVersion: () => dictionary.version,
    computed, reactive, ref, watch, window,
    localStorage: {
      getItem: k => localStore.has(k) ? localStore.get(k) : null,
      setItem: (k, v) => localStore.set(k, String(v)),
    },
    onMounted: fn => mounted.push(fn), onBeforeUnmount: fn => unmounted.push(fn),
    onActivated: fn => activated.push(fn), onDeactivated: fn => deactivated.push(fn),
    resolveModulePath,
    frontdeskModulePath: (p) => resolveModulePath(p) === '/reports' ? '/reports' : '/frontdesk',
    canOpenScreen: (a, p, q) => canOpen(a, p, q),
    useAuthStore: () => auth, useRoute: () => route,
    useRouter: () => ({
      replace: value => { replacements.push(clone(value)); Object.assign(route, value) },
      push: value => { pushes.push(clone(value)); Object.assign(route, value) },
      resolve: value => ({ href: `${value.path}?${new URLSearchParams(value.query || {}).toString()}` }),
    }),
    useUiStore: () => ({ showToast: (...args) => toasts.push(args) }),
    useReportStore: () => ({
      hydratePmsWorkspaces: async () => { if (hydration) await hydration.promise },
      getPmsWorkspace: key => persisted[key] || null,
      savePmsWorkspace: (key, value) => { writes.push({ key, value: clone(value) }); persisted[key] = clone(value) },
    }),
    http: {
      get(url) {
        getCalls.push(url)
        if (url === '/system-date') return Promise.resolve({ data: { data: { system_date: '2026-08-31' } } })
        if (onGet) {
          const handled = onGet(url)
          if (handled !== undefined) return handled
        }
        assert.equal(url, '/report-definitions', 'restoring workspace must not execute a report or query another endpoint')
        const pending = deferred()
        requests.push({ ...pending, branch: auth.activeBranch.id, user: auth.user.id })
        return pending.promise
      },
      post(url, payload, config) {
        postCalls.push({ url, payload: clone(payload), headers: config?.headers })
        if (onPost) return onPost(url, payload)
        assert.fail('workspace restoration must not call execute/render/export')
      },
    },
  }
  const scope = effectScope()
  const page = scope.run(() => new Function(...Object.keys(environment), `${setup}\nreturn {
    openTabs, activeTabId, reports, loading, snapshotMatchesReport, createReportTab,
    defaultParametersForReport, saveWorkspace, flushWorkspaceSave, loadReports, closeTab,
    selectTab, handleTemplateSaved,
    isParameterDisabled, dropdownSearch, dropdownKey, isSearchableSelect, filteredParameterOptions,
    multiSelectAllValues, clearMultiSelect, clearSelectValue, selectedSelectLabel,
    sidebarCollapsed, toggleSidebarCollapsed, openBookingFromReport, handleViewerStateUpdate,
    isSalespersonInteractiveTab,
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
  return { isEditMode, dictionaryRevision, page, auth, route, persisted, requests, postCalls, getCalls, writes, toasts, replacements, pushes, openedUrls, settingUpdates, window, listeners, settle, mount, advance, answer, unmount }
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

test('openBookingFromReport routes in same tab preserving active module, checks permissions, and supports Ctrl+dblclick new tab', t => {
  // 1. /reports stays in /reports
  const hReports = harness({ path: '/reports' }); t.after(hReports.unmount)
  hReports.page.openBookingFromReport({ bookingCode: 'BK100', target: 'checkout', roomId: 'R101' })
  assert.equal(hReports.openedUrls.length, 0)
  assert.equal(hReports.pushes.length, 1)
  assert.equal(hReports.pushes[0].path, '/reports')
  assert.equal(hReports.pushes[0].query.tab, 'checkout')
  assert.equal(hReports.pushes[0].query.bookingCode, 'BK100')
  assert.equal(hReports.pushes[0].query.roomId, 'R101')

  // 2. /reservation keeps checkout in /reservation (Sale read-only mode)
  const hRes = harness({ path: '/reservation', query: { tab: 'reports' } }); t.after(hRes.unmount)
  hRes.page.openBookingFromReport({ bookingCode: 'BK200', target: 'checkout', roomId: 'R202' })
  assert.equal(hRes.pushes[0].path, '/reservation')
  assert.equal(hRes.pushes[0].query.tab, 'checkout')

  // 3. /frontdesk keeps booking in /frontdesk
  const hFd = harness({ path: '/frontdesk', query: { tab: 'reports' } }); t.after(hFd.unmount)
  hFd.page.openBookingFromReport({ bookingCode: 'BK300', target: 'booking' })
  assert.equal(hFd.pushes[0].path, '/frontdesk')
  assert.equal(hFd.pushes[0].query.tab, 'create-res')

  // 4. /housekeeping falls back to /frontdesk if permitted, otherwise shows warning toast
  const hHkAllowed = harness({ path: '/housekeeping', query: { tab: 'reports' } }); t.after(hHkAllowed.unmount)
  hHkAllowed.page.openBookingFromReport({ bookingCode: 'BK400', target: 'checkout', roomId: 'R404' })
  assert.equal(hHkAllowed.pushes[0].path, '/frontdesk')
  assert.equal(hHkAllowed.pushes[0].query.tab, 'checkout')

  const hHkDenied = harness({ path: '/housekeeping', query: { tab: 'reports' }, canOpen: () => false }); t.after(hHkDenied.unmount)
  hHkDenied.page.openBookingFromReport({ bookingCode: 'BK401', target: 'checkout', roomId: 'R405' })
  assert.equal(hHkDenied.pushes.length, 0)
  assert.equal(hHkDenied.toasts.length, 1)

  // 5. Ctrl/Cmd + dblclick explicitly opens new tab
  hReports.page.openBookingFromReport({ bookingCode: 'BK500', target: 'checkout', roomId: 'R500', openInNewTab: true })
  assert.equal(hReports.openedUrls.length, 1)
  assert.match(hReports.openedUrls[0], /tab=checkout/)
})

test('toggleSidebarCollapsed persists per-user setting and defaultParametersForReport honors template non-date defaults', async t => {
  const h = harness({ settings: { report_sidebar_collapsed: false } }); t.after(h.unmount)
  assert.equal(h.page.sidebarCollapsed.value, false)
  h.page.toggleSidebarCollapsed()
  assert.equal(h.page.sidebarCollapsed.value, true)
  await h.advance(350)
  assert.equal(h.settingUpdates.length, 1)
  assert.equal(h.settingUpdates[0].report_sidebar_collapsed, true)

  const rep = {
    ...report(63, 'SERVICE_REVENUE_DETAIL'),
    parameter_ui_schema: [
      { name: 'p_from_date', control: 'date-range', range_end_parameter: 'p_to_date', default: '$today' },
      { name: 'p_to_date', control: 'hidden', default: '$today' },
      { name: 'p_view_free', control: 'checkbox', default: true },
    ],
    templates: [{ id: 66, is_default: true, parameter_defaults: { p_from_date: '2025-01-01', p_view_free: false } }],
  }
  const defaults = h.page.defaultParametersForReport(rep, 66)
  // Date keeps $today (systemDate), non-date parameter honors template.parameter_defaults
  assert.equal(defaults.p_from_date, '2026-08-31')
  assert.equal(defaults.p_view_free, false)

  // Per-tab viewerState preservation
  const tab = h.page.createReportTab(rep)
  h.page.handleViewerStateUpdate(tab, { scrollTop: 420, scrollLeft: 12, currentPage: 3, viewMode: 'single' })
  assert.deepEqual(tab.viewerState, { scrollTop: 420, scrollLeft: 12, currentPage: 3, viewMode: 'single' })
})

test('ENGINE-10: switching report tabs does not spuriously re-render selectedTemplateId, while changing template on active tab does', async t => {
  const repA = {
    ...report(50, 'REPORT_A'),
    templates: [{ id: 10, is_default: true }, { id: 11, is_default: false }],
  }
  const repB = {
    ...report(60, 'REPORT_B'),
    templates: [{ id: 20, is_default: true }],
  }
  const cached = {
    [armyKey]: {
      activeTabId: 50,
      openTabs: [
        { ...workspace(50, 'REPORT_A').openTabs[0], selectedTemplateId: 10, templateSelections: { REPORT_A: 10 } },
        { ...workspace(60, 'REPORT_B').openTabs[0], selectedTemplateId: 20, templateSelections: { REPORT_B: 20 } },
      ],
    },
  }
  const h = harness({
    cached,
    query: { report: 'REPORT_A' },
    onPost: (url) => Promise.resolve({ data: { html: `<p>rendered ${url}</p>`, template: { id: 11 } } }),
  })
  t.after(h.unmount)

  const mounting = h.mount(); await h.settle(); await h.answer(0, [repA, repB]); await mounting
  assert.equal(h.postCalls.length, 0)

  // Switch Tab A (template 10) -> Tab B (template 20) -> Tab A (template 10): ZERO /render calls!
  h.page.selectTab(60); await h.settle()
  h.page.selectTab(50); await h.settle()
  assert.equal(h.postCalls.length, 0, 'tab switching must never trigger changeTemplateForTab')

  // Explicitly changing template on active Tab A (10 -> 11) DOES call /render once
  h.page.openTabs.value[0].selectedTemplateId = 11
  await h.settle()
  assert.equal(h.postCalls.length, 1)
  assert.equal(h.postCalls[0].url, '/report-definitions/50/render')
  assert.equal(h.postCalls[0].payload.template_id, 11)
})

test('ENGINE-10: toggling p_show_room_details on EXPECTED_BREAKFAST runs execute without racing render', async t => {
  const breakfastReport = {
    id: 70,
    code: 'EXPECTED_BREAKFAST',
    name: 'Expected Breakfast',
    parameter_ui_schema: [
      { name: 'p_show_room_details', control: 'checkbox', default: false },
    ],
    report_data_source: { parameter_schema: [{ name: 'p_show_room_details' }] },
    templates: [
      { id: 701, name: 'Tổng hợp', report: 'EXPECTED_BREAKFAST_SUMMARY', is_default: true },
      { id: 702, name: 'Chi tiết', report: 'EXPECTED_BREAKFAST_DETAIL', is_default: false },
    ],
  }
  const cached = {
    [armyKey]: {
      activeTabId: 70,
      openTabs: [{
        reportId: 70,
        code: 'EXPECTED_BREAKFAST',
        parameters: { p_show_room_details: false },
        parameterOptions: {},
        selectedTemplateId: 701,
        templateSelections: { EXPECTED_BREAKFAST: 701 },
        dataset: { fields: [{ name: 'Room' }], rows: [{ Room: '101' }], summary: { row_count: 1 } },
        renderedHtml: '<p>summary</p>',
        executionReportCode: 'EXPECTED_BREAKFAST',
      }],
    },
  }
  const h = harness({
    cached,
    query: { report: 'EXPECTED_BREAKFAST' },
    onPost: (url) => Promise.resolve({
      data: {
        data: { fields: [{ name: 'Room' }], rows: [{ Room: '101' }], summary: { row_count: 1 } },
        html: `<p>ok ${url}</p>`,
        template: { id: 702 },
      },
    }),
  })
  t.after(h.unmount)

  const mounting = h.mount(); await h.settle(); await h.answer(0, [breakfastReport]); await mounting
  h.page.openTabs.value[0].parameters.p_show_room_details = true
  await h.settle()

  assert.equal(h.page.openTabs.value[0].selectedTemplateId, 702)
  assert.deepEqual(
    h.postCalls.map(c => c.url),
    ['/report-definitions/70/execute'],
    'must execute once without firing a racing /render call',
  )
})

test('ENGINE-10: handleTemplateSaved refreshes and re-renders linked report tabs cleanly', async t => {
  const mainReport = {
    id: 80,
    code: 'MAIN_RPT',
    name: 'Main Report',
    parameter_ui_schema: [
      { name: 'p_detail', control: 'checkbox', ui_only: true, view_mode: true, linked_report_code: 'LINKED_RPT', default: false },
    ],
    templates: [{ id: 801, name: 'Main Tpl', is_default: true }],
  }
  const linkedReport = {
    id: 81,
    code: 'LINKED_RPT',
    name: 'Linked Report',
    parameter_ui_schema: [],
    templates: [{ id: 811, name: 'Linked Tpl', is_default: true }],
  }
  const refreshedLinked = {
    ...linkedReport,
    templates: [{ id: 811, name: 'Linked Tpl Updated', page_orientation: 'landscape', is_default: true }],
  }
  const cached = {
    [armyKey]: {
      activeTabId: 80,
      openTabs: [{
        reportId: 80,
        code: 'MAIN_RPT',
        parameters: { p_detail: true },
        parameterOptions: {},
        selectedTemplateId: 811,
        templateSelections: { MAIN_RPT: 801, LINKED_RPT: 811 },
        dataset: { fields: [{ name: 'Amount' }], rows: [{ Amount: 99 }] },
        renderedHtml: '<p>old linked</p>',
        executionReportCode: 'LINKED_RPT',
      }],
    },
  }
  const h = harness({
    cached,
    query: { report: 'MAIN_RPT' },
    onGet: (url) => {
      if (url === '/report-definitions/81') return Promise.resolve({ data: { data: refreshedLinked } })
      return undefined
    },
    onPost: () => Promise.resolve({
      data: { html: '<p>fresh linked</p>', template: refreshedLinked.templates[0] },
    }),
  })
  t.after(h.unmount)

  const mounting = h.mount(); await h.settle(); await h.answer(0, [mainReport, linkedReport]); await mounting
  await h.page.handleTemplateSaved({ detail: { templateId: 811 } })
  await h.settle()

  assert.ok(h.getCalls.includes('/report-definitions/81'), 'linked report definition must be refreshed')
  assert.equal(h.postCalls.length, 1)
  assert.equal(h.postCalls[0].url, '/report-definitions/81/render')
  assert.equal(h.page.openTabs.value[0].renderedHtml, '<p>fresh linked</p>')
  assert.equal(
    h.page.reports.value.find(r => r.id === 81).templates[0].page_orientation,
    'landscape',
  )
})

test('đổi ngôn ngữ: tab khôi phục dựng lại HTML theo ngôn ngữ đang chọn, không chạy lại store', async t => {
  const cached = workspace()
  cached.openTabs[0].renderedLang = 'vi'
  const h = harness({ cached: { [armyKey]: cached }, lang: 'en', onPost: async () => ({ data: { html: '<p>english</p>', template: { id: 4 } } }) }); t.after(h.unmount)
  const mounting = h.mount(); await h.settle(); await h.answer(0); await mounting; await h.settle()
  assert.deepEqual(h.postCalls.map(call => call.url), ['/report-definitions/50/render'])
  assert.deepEqual(h.postCalls[0].payload.data.rows, [{ Amount: 123 }])
  assert.equal(h.page.openTabs.value[0].renderedHtml, '<p>english</p>')
  await h.advance(150)
  assert.equal(h.persisted[armyKey].openTabs[0].renderedLang, 'en')

  // Tải lại lần nữa cùng ngôn ngữ thì dùng HTML đã lưu (harness báo lỗi nếu có gọi API).
  const again = harness({ cached: clone(h.persisted), lang: 'en' }); t.after(again.unmount)
  const remounting = again.mount(); await again.settle(); await again.answer(0); await remounting
  assert.equal(again.page.openTabs.value[0].renderedHtml, '<p>english</p>')
})

test('đổi ngôn ngữ: workspace cũ chưa ghi ngôn ngữ coi là tiếng Việt; tab nền chỉ dựng lại khi được mở', async t => {
  const cached = workspace()
  cached.openTabs.push(workspace(60, 'NAVY_REPORT', [{ Amount: 456 }]).openTabs[0])
  const h = harness({ cached: { [armyKey]: cached }, lang: 'en', onPost: async url => ({ data: { html: `<p>${url}</p>`, template: { id: 4 } } }) }); t.after(h.unmount)
  const mounting = h.mount(); await h.settle(); await h.answer(0, [report(), report(60, 'NAVY_REPORT')]); await mounting; await h.settle()
  assert.deepEqual(h.postCalls.map(call => call.url), ['/report-definitions/50/render'])
  h.page.selectTab(60); await h.settle()
  assert.deepEqual(h.postCalls.map(call => call.url), ['/report-definitions/50/render', '/report-definitions/60/render'])
})

test('sửa bản dịch hoặc bật Chế độ dịch thì báo cáo đang mở dựng lại ngay, không chạy lại store', async t => {
  const cached = workspace()
  cached.openTabs[0].renderedLang = 'en|v1'
  const dictionary = { version: 'v1' }
  const h = harness({ cached: { [armyKey]: cached }, lang: 'en', dictionary, onPost: async () => ({ data: { html: '<p>new</p>', template: { id: 4 } } }) }); t.after(h.unmount)
  const mounting = h.mount(); await h.settle(); await h.answer(0); await mounting; await h.settle()
  assert.equal(h.postCalls.length, 0)

  h.isEditMode.value = true; await h.settle()
  assert.equal(h.postCalls.length, 1)
  assert.deepEqual(h.postCalls[0].headers, { 'X-Translation-Edit': '1' })

  dictionary.version = 'v2'; h.dictionaryRevision.value++; await h.settle()
  assert.equal(h.postCalls.length, 2)

  h.isEditMode.value = false; await h.settle()
  assert.deepEqual(h.postCalls[2].headers, {})
  assert.ok(h.postCalls.every(call => call.url === '/report-definitions/50/render'))
  assert.equal(h.page.openTabs.value[0].renderedLang, 'en|v2')
})
