import assert from 'node:assert/strict'
import { test } from 'node:test'
import {
  DEFAULT_ZOOM_SETTING,
  clampPage,
  nextZoom,
  normalizeZoomSetting,
  pageCountFor,
  paginateReportDocument,
  paperMetrics,
  printStyles,
  viewerStyles,
} from './reportPagination.js'

test('paper metrics follow template size and orientation', () => {
  const portrait = paperMetrics({ page_size: 'A4', page_orientation: 'portrait' })
  const landscape = paperMetrics({ page_size: 'A4', page_orientation: 'landscape' })
  assert.equal(portrait.widthMm, 210)
  assert.equal(landscape.widthMm, 297)
  assert.equal(paperMetrics(null).heightMm, 297)
})

test('page count includes the gap between pages', () => {
  const paper = { height: 1000 }
  assert.equal(pageCountFor(1000, paper, 16), 1)
  assert.equal(pageCountFor(2016, paper, 16), 2)
  assert.equal(pageCountFor(2017, paper, 16), 3)
  assert.equal(pageCountFor(0, paper, 0), 1)
})

test('page and zoom navigation stay in range', () => {
  assert.equal(clampPage('0', 5), 1)
  assert.equal(clampPage(9, 5), 5)
  assert.equal(DEFAULT_ZOOM_SETTING, '120')
  assert.equal(normalizeZoomSetting('150'), '150')
  assert.equal(normalizeZoomSetting('width'), 'width')
  assert.equal(normalizeZoomSetting('page'), 'page')
  assert.equal(normalizeZoomSetting('999'), '120')
  assert.equal(normalizeZoomSetting('bad'), '120')
  assert.equal(nextZoom(125, 1), 130)
  assert.equal(nextZoom(125, -1), 120)
  assert.equal(nextZoom(110, -1), 105)
  assert.equal(nextZoom(198, 1), 200)
  assert.equal(nextZoom(52, -1), 50)
  assert.equal(nextZoom(200, 1), 200)
  assert.equal(nextZoom(50, -1), 50)
})

test('single-page print clips to the requested page', () => {
  const css = printStyles({ widthMm: 210, heightMm: 297, height: 1000 }, { top: 10, right: 5, bottom: 10, left: 5 }, 2)
  assert.match(css, /size: 210mm 297mm/)
  assert.match(css, /margin-top: -2000px/)
  assert.doesNotMatch(printStyles({ widthMm: 210, heightMm: 297, height: 1000 }, { top: 0, right: 0, bottom: 0, left: 0 }), /margin-top: -/)
})

test('pagination source guards merged rowspan continuation rows against mid-group splits', async () => {
  const { readFile } = await import('node:fs/promises')
  const source = await readFile(new URL('./reportPagination.js', import.meta.url), 'utf8')
  assert.match(source, /data-pms-merged-continuation/)
  assert.match(source, /breakTarget = groupHead/)
})

test('viewerStyles clears background only on split tables, sections and spacer rows', () => {
  const css = viewerStyles({ height: 793 }, 16)
  assert.match(css, /table\[data-pms-split-table\].*background:\s*transparent\s*!important/)
  assert.match(css, /\[data-pms-split-section\]/)
  assert.match(css, /tr\.pms-page-spacer/)
  assert.doesNotMatch(css, /(^|[\s,}])table\s*\{/)
})

function createMockElement(tagName, ownerDocument) {
  const attrs = new Map()
  const styles = new Map()
  const classes = new Set()
  const el = {
    tagName: tagName.toUpperCase(),
    ownerDocument,
    parentNode: null,
    get parentElement() { return this.parentNode },
    get firstElementChild() { return this.children[0] || null },
    children: [],
    isConnected: true,
    colSpan: 1,
    _rect: { top: 0, height: 0 },
    _computed: {},
    classList: {
      add: (...names) => names.forEach(n => classes.add(n)),
      contains: name => classes.has(name),
    },
    get className() { return [...classes].join(' ') },
    set className(value) { classes.clear(); String(value).split(/\s+/).filter(Boolean).forEach(n => classes.add(n)) },
    setAttribute: (k, v) => attrs.set(k, String(v)),
    getAttribute: k => (attrs.has(k) ? attrs.get(k) : null),
    hasAttribute: k => attrs.has(k),
    removeAttribute: k => attrs.delete(k),
    style: {
      setProperty: (k, v, priority = '') => {
        styles.set(k, { value: String(v), priority })
        if (k === 'height') ownerDocument._relayout?.()
      },
      getPropertyValue: k => styles.get(k)?.value || '',
      getPropertyPriority: k => styles.get(k)?.priority || '',
      _map: styles,
    },
    get cells() { return this.children.filter(c => c.tagName === 'TD' || c.tagName === 'TH') },
    get rows() {
      const out = []
      const walk = node => {
        for (const child of node.children) {
          if (child.tagName === 'TR') out.push(child)
          else if (['THEAD', 'TBODY', 'TFOOT'].includes(child.tagName)) walk(child)
        }
      }
      walk(this)
      return out
    },
    appendChild(child) {
      child.parentNode = this
      this.children.push(child)
      return child
    },
    insertBefore(child, ref) {
      child.parentNode = this
      const idx = this.children.indexOf(ref)
      if (idx === -1) this.children.push(child)
      else this.children.splice(idx, 0, child)
      ownerDocument._relayout?.()
      return child
    },
    remove() {
      if (!this.parentNode) return
      const idx = this.parentNode.children.indexOf(this)
      if (idx !== -1) this.parentNode.children.splice(idx, 1)
      this.parentNode = null
      this.isConnected = false
      ownerDocument._relayout?.()
    },
    closest(selector) {
      const target = selector.toUpperCase()
      let cur = this
      while (cur) {
        if (cur.tagName === target) return cur
        cur = cur.parentNode
      }
      return null
    },
    querySelector: () => null,
    getBoundingClientRect() { return { top: this._rect.top, bottom: this._rect.top + this._rect.height, height: this._rect.height } },
    cloneNode(deep) {
      const copy = createMockElement(this.tagName, ownerDocument)
      copy.colSpan = this.colSpan
      copy._rect = { ...this._rect }
      copy.className = this.className
      for (const [k, v] of attrs) copy.setAttribute(k, v)
      for (const [k, { value, priority }] of styles) copy.style.setProperty(k, value, priority)
      if (deep) {
        for (const child of this.children) copy.appendChild(child.cloneNode(true))
      }
      return copy
    },
  }
  return el
}

function createMockDoc({ bodyPadding = 10, rowHeights = [30, 60], headerComputed = {} }) {
  const doc = {
    createElement: tag => createMockElement(tag, doc),
    documentElement: { scrollHeight: 0 },
  }
  const body = createMockElement('body', doc)
  body._computed = { paddingTop: `${bodyPadding}px`, paddingBottom: `${bodyPadding}px`, display: 'block', position: 'static' }
  const table = createMockElement('table', doc)
  const thead = createMockElement('thead', doc)
  const headRow = createMockElement('tr', doc)
  headRow._rect.height = rowHeights[0]
  const th1 = createMockElement('th', doc)
  th1._computed = headerComputed
  headRow.appendChild(th1)
  headRow.appendChild(createMockElement('th', doc))
  thead.appendChild(headRow)

  const tbody = createMockElement('tbody', doc)
  for (let i = 1; i < rowHeights.length; i += 1) {
    const tr = createMockElement('tr', doc)
    tr._rect.height = rowHeights[i]
    tr.appendChild(createMockElement('td', doc))
    tr.appendChild(createMockElement('td', doc))
    tbody.appendChild(tr)
  }
  table.appendChild(thead)
  table.appendChild(tbody)
  body.appendChild(table)
  doc.body = body

  doc._relayout = () => {
    let y = bodyPadding
    for (const section of [thead, tbody]) {
      for (const tr of section.children) {
        const spacerH = tr.classList.contains('pms-page-spacer')
          ? parseFloat(tr.firstElementChild?.style.getPropertyValue('height') || '0')
          : null
        const h = spacerH !== null ? spacerH : tr._rect.height
        tr._rect = { top: y, height: h }
        y += h
      }
    }
    doc.documentElement.scrollHeight = y + bodyPadding
  }
  doc.querySelectorAll = selector => {
    const matches = []
    const walk = node => {
      for (const child of node.children) {
        if (selector === '.pms-page-spacer, .pms-page-repeat' && (child.classList.contains('pms-page-spacer') || child.classList.contains('pms-page-repeat'))) matches.push(child)
        else if (selector === '[data-pms-split-table]' && child.hasAttribute('data-pms-split-table')) matches.push(child)
        else if (selector === '[data-pms-split-section]' && child.hasAttribute('data-pms-split-section')) matches.push(child)
        walk(child)
      }
    }
    walk(body)
    return matches
  }
  doc.defaultView = {
    scrollY: 0,
    getComputedStyle: el => ({
      display: 'block',
      position: 'static',
      ...(el._computed || {}),
      getPropertyValue: prop => (el._computed || {})[prop] || '',
    }),
  }
  doc._relayout()
  return { doc, table, tbody, headRow }
}

test('paginateReportDocument marks split table, uses hidden side borders on spacer, preserves repeated header styles, and resets cleanly', () => {
  const { doc, table, tbody } = createMockDoc({
    bodyPadding: 10,
    rowHeights: [24, 50, 50],
    headerComputed: { 'background-color': 'rgb(217, 222, 234)', color: 'rgb(17, 17, 17)', 'font-weight': '700' },
  })
  paginateReportDocument(doc, { height: 100 }, 16)

  assert.equal(table.getAttribute('data-pms-split-table'), '1')
  assert.equal(tbody.getAttribute('data-pms-split-section'), '1')

  const spacer = tbody.children.find(r => r.classList.contains('pms-page-spacer'))
  assert.ok(spacer)
  assert.equal(spacer.style.getPropertyValue('background'), 'transparent')
  const td = spacer.children[0]
  assert.equal(td.colSpan, 2)
  assert.equal(td.style.getPropertyValue('border-left'), '0 hidden transparent')
  assert.equal(td.style.getPropertyPriority('border-left'), 'important')
  assert.equal(td.style.getPropertyValue('border-right'), '0 hidden transparent')
  assert.equal(td.style.getPropertyValue('border-top'), '0 none transparent')
  assert.equal(td.style.getPropertyValue('border-bottom'), '0 none transparent')

  const repeat = tbody.children.find(r => r.classList.contains('pms-page-repeat'))
  assert.ok(repeat)
  assert.equal(repeat.cells[0].style.getPropertyValue('background-color'), 'rgb(217, 222, 234)')
  assert.equal(repeat.cells[0].style.getPropertyValue('font-weight'), '700')

  // Re-paginating on a taller paper removes stale split attributes
  paginateReportDocument(doc, { height: 500 }, 16)
  assert.equal(table.hasAttribute('data-pms-split-table'), false)
  assert.equal(tbody.hasAttribute('data-pms-split-section'), false)
})

test('paginateReportDocument pushes data-pms-keep-together block intact when it fits on one page', () => {
  const { doc, body } = (() => {
    const d = { createElement: tag => createMockElement(tag, d), documentElement: { scrollHeight: 0 } }
    const b = createMockElement('body', d)
    b._computed = { paddingTop: '10px', paddingBottom: '10px', display: 'block', position: 'static' }
    const topBlock = createMockElement('div', d)
    topBlock._rect.height = 60
    const keepBlock = createMockElement('div', d)
    keepBlock.setAttribute('data-pms-keep-together', '1')
    keepBlock._rect.height = 50
    const inner = createMockElement('p', d)
    inner._rect.height = 20
    keepBlock.appendChild(inner)
    keepBlock.querySelector = () => inner
    b.appendChild(topBlock)
    b.appendChild(keepBlock)
    d.body = b
    d._relayout = () => {
      let y = 10
      for (const ch of b.children) {
        const h = ch.classList.contains('pms-page-spacer') ? parseFloat(ch.style.getPropertyValue('height') || '0') : ch._rect.height
        ch._rect = { top: y, height: h }
        y += h
      }
      d.documentElement.scrollHeight = y + 10
    }
    d.querySelectorAll = () => []
    d.defaultView = { scrollY: 0, getComputedStyle: el => ({ display: 'block', position: 'static', ...(el._computed || {}) }) }
    d._relayout()
    return { doc: d, body: b }
  })()

  paginateReportDocument(doc, { height: 100 }, 16)
  const spacer = body.children.find(c => c.classList.contains('pms-page-spacer'))
  assert.ok(spacer)
  const keepIdx = body.children.findIndex(c => c.hasAttribute('data-pms-keep-together'))
  assert.equal(body.children.indexOf(spacer), keepIdx - 1)
  assert.equal(body.children[keepIdx].children.length, 1)
})

function attachBlockQuerySelector(node) {
  node.querySelector = selector => {
    const tags = new Set(
      String(selector)
        .split(',')
        .map(part => part.trim().toUpperCase())
        .filter(Boolean),
    )
    const walk = current => {
      for (const child of current.children) {
        if (tags.has(child.tagName)) return child
        const nested = walk(child)
        if (nested) return nested
      }
      return null
    }
    return walk(node)
  }
  for (const child of node.children) attachBlockQuerySelector(child)
}

function collectSpacers(root) {
  const found = []
  const walk = node => {
    for (const child of node.children) {
      if (child.classList.contains('pms-page-spacer')) found.push(child)
      walk(child)
    }
  }
  walk(root)
  return found
}

function createTotalRevenueChartMockDoc({
  bodyPadding = 30,
  dataRowCount = 17,
  dataRowHeight = 28,
  chartDisplay = 'flex',
  legendRowCount = 18,
  keepTogether = true,
}) {
  const doc = {
    createElement: tag => {
      const el = createMockElement(tag, doc)
      attachBlockQuerySelector(el)
      return el
    },
    documentElement: { scrollHeight: 0 },
  }

  const body = createMockElement('body', doc)
  body._computed = {
    paddingTop: `${bodyPadding}px`,
    paddingBottom: `${bodyPadding}px`,
    display: 'block',
    position: 'static',
  }

  const dataTable = createMockElement('table', doc)
  dataTable.className = 'tr-table'
  const thead = createMockElement('thead', doc)
  const headRow = createMockElement('tr', doc)
  headRow._rect.height = 44
  headRow.appendChild(createMockElement('th', doc))
  headRow.appendChild(createMockElement('th', doc))
  thead.appendChild(headRow)

  const tbody = createMockElement('tbody', doc)
  for (let i = 0; i < dataRowCount; i += 1) {
    const tr = createMockElement('tr', doc)
    tr._rect.height = dataRowHeight
    tr.appendChild(createMockElement('td', doc))
    tr.appendChild(createMockElement('td', doc))
    tbody.appendChild(tr)
  }
  dataTable.appendChild(thead)
  dataTable.appendChild(tbody)

  const summary = createMockElement('div', doc)
  summary.className = 'tr-summary'
  summary._computed = { display: 'flex', position: 'static' }
  summary._rect.height = 68

  const chart = createMockElement('div', doc)
  chart.className = 'tr-chart'
  if (keepTogether) chart.setAttribute('data-pms-keep-together', '1')
  chart._computed = { display: chartDisplay, position: 'static' }

  const chartImage = createMockElement('div', doc)
  chartImage.className = 'tr-chart-image'
  chartImage._computed = { display: chartDisplay === 'table' ? 'table-cell' : 'block', position: 'static' }
  chartImage._rect.height = 180
  const img = createMockElement('img', doc)
  img.className = 'total-revenue-pie'
  img._rect.height = 180
  chartImage.appendChild(img)

  const legendTable = createMockElement('table', doc)
  legendTable.className = 'tr-legend'
  legendTable._computed = { display: chartDisplay === 'table' ? 'table-cell' : 'table', position: 'static' }
  const legendTbody = createMockElement('tbody', doc)
  legendTbody._computed = {
    display: chartDisplay === 'table' ? 'table-row-group' : 'grid',
    position: 'static',
  }
  const legendRowHeight = 18
  for (let i = 0; i < legendRowCount; i += 1) {
    const tr = createMockElement('tr', doc)
    tr._rect.height = legendRowHeight
    tr.appendChild(createMockElement('td', doc))
    legendTbody.appendChild(tr)
  }
  legendTable.appendChild(legendTbody)

  chart.appendChild(chartImage)
  chart.appendChild(legendTable)

  body.appendChild(dataTable)
  body.appendChild(summary)
  body.appendChild(chart)
  attachBlockQuerySelector(body)
  doc.body = body

  doc._relayout = () => {
    let y = bodyPadding
    for (const child of body.children) {
      if (child.classList.contains('pms-page-spacer')) {
        const h = parseFloat(child.style.getPropertyValue('height') || '0')
        child._rect = { top: y, height: h }
        y += h
        continue
      }
      if (child === dataTable) {
        const start = y
        for (const section of [thead, tbody]) {
          const secStart = y
          for (const tr of section.children) {
            const h = tr.classList.contains('pms-page-spacer')
              ? parseFloat(tr.firstElementChild?.style.getPropertyValue('height') || '0')
              : tr._rect.height
            tr._rect = { top: y, height: h }
            y += h
          }
          section._rect = { top: secStart, height: y - secStart }
        }
        dataTable._rect = { top: start, height: y - start }
        continue
      }
      if (child === chart) {
        const chartTop = y
        chartImage._rect = { top: chartTop, height: 180 }
        img._rect = { top: chartTop, height: 180 }
        let ly = chartTop
        if (chartDisplay === 'table') {
          for (const tr of legendTbody.children) {
            const h = tr.classList.contains('pms-page-spacer')
              ? parseFloat(tr.firstElementChild?.style.getPropertyValue('height') || '0')
              : tr._rect.height
            tr._rect = { top: ly, height: h }
            ly += h
          }
        } else {
          // 2-column grid layout for the 18 legend items (~195px total height)
          const rows = legendTbody.children
          const gridRows = Math.ceil(rows.length / 2)
          for (let i = 0; i < rows.length; i += 1) {
            const rowIdx = Math.floor(i / 2)
            rows[i]._rect = { top: chartTop + 6 + rowIdx * 20, height: 20 }
          }
          ly = chartTop + 12 + gridRows * 20
        }
        const legendH = ly - chartTop
        legendTbody._rect = { top: chartTop, height: legendH }
        legendTable._rect = { top: chartTop, height: legendH }
        const chartH = Math.max(180, legendH)
        chart._rect = { top: chartTop, height: chartH }
        y += chartH
        continue
      }
      child._rect = { top: y, height: child._rect.height }
      y += child._rect.height
    }
    doc.documentElement.scrollHeight = y + bodyPadding
  }

  doc.querySelectorAll = selector => {
    const matches = []
    const walk = node => {
      for (const child of node.children) {
        if (selector === '.pms-page-spacer' && child.classList.contains('pms-page-spacer')) matches.push(child)
        else if (
          selector === '.pms-page-spacer, .pms-page-repeat'
          && (child.classList.contains('pms-page-spacer') || child.classList.contains('pms-page-repeat'))
        ) matches.push(child)
        else if (selector === '[data-pms-split-table]' && child.hasAttribute('data-pms-split-table')) matches.push(child)
        else if (selector === '[data-pms-split-section]' && child.hasAttribute('data-pms-split-section')) matches.push(child)
        walk(child)
      }
    }
    walk(body)
    return matches
  }

  doc.defaultView = {
    scrollY: 0,
    getComputedStyle: el => ({
      display: 'block',
      position: 'static',
      ...(el._computed || {}),
      getPropertyValue: prop => (el._computed || {})[prop] || '',
    }),
  }

  doc._relayout()
  return { doc, body, dataTable, chart, legendTbody }
}

for (const chartDisplay of ['flex', 'table']) {
  test(`Task 595: paginateReportDocument moves .tr-chart (display:${chartDisplay}) intact onto page 2 with zero inner spacers`, () => {
    const paper = paperMetrics({ page_size: 'A4', page_orientation: 'landscape' })
    const gap = 16
    const bodyPadding = 30
    const { doc, body, chart, legendTbody } = createTotalRevenueChartMockDoc({
      bodyPadding,
      dataRowCount: 17,
      dataRowHeight: 28,
      chartDisplay,
      legendRowCount: 18,
      keepTogether: true,
    })

    const usableHeight = paper.height - bodyPadding * 2
    assert.ok(chart.getBoundingClientRect().height <= usableHeight, 'chart must fit within one page usable height')
    assert.ok(chart.getBoundingClientRect().bottom > paper.height - bodyPadding, 'chart must overflow page 1 initially')

    const result = paginateReportDocument(doc, paper, gap)
    assert.equal(result.pageCount, 2)

    const allSpacers = collectSpacers(body)
    assert.equal(allSpacers.length, 1, 'exactly one spacer must be inserted before .tr-chart')
    const spacer = allSpacers[0]
    assert.equal(spacer.tagName, 'DIV')

    const chartIdx = body.children.indexOf(chart)
    assert.equal(body.children.indexOf(spacer), chartIdx - 1, 'spacer must sit directly before .tr-chart')
    assert.equal(collectSpacers(chart).length, 0, 'zero spacers may be inserted inside .tr-chart')
    assert.equal(collectSpacers(legendTbody).length, 0, 'zero spacers may be inserted inside .tr-legend tbody')

    const expectedPage2Top = paper.height + gap + bodyPadding
    assert.ok(
      Math.abs(chart.getBoundingClientRect().top - expectedPage2Top) < 1,
      `expected .tr-chart top (${chart.getBoundingClientRect().top}) to align with page 2 top margin (${expectedPage2Top})`,
    )
  })
}

test('Task 595: paginateReportDocument keeps 1-day Total Revenue report with .tr-chart on page 1 with zero spacers', () => {
  const paper = paperMetrics({ page_size: 'A4', page_orientation: 'landscape' })
  const gap = 16
  const bodyPadding = 30
  const { doc, body, chart } = createTotalRevenueChartMockDoc({
    bodyPadding,
    dataRowCount: 6,
    dataRowHeight: 24,
    chartDisplay: 'flex',
    legendRowCount: 18,
    keepTogether: true,
  })

  assert.ok(chart.getBoundingClientRect().bottom <= paper.height - bodyPadding, 'short report must fit on page 1')

  const result = paginateReportDocument(doc, paper, gap)
  assert.equal(result.pageCount, 1)
  assert.equal(collectSpacers(body).length, 0)
})
