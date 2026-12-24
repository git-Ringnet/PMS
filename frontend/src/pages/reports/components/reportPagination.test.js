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
  scopeExportCss,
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
    get previousElementSibling() {
      const siblings = this.parentNode?.children
      if (!siblings) return null
      const idx = siblings.indexOf(this)
      return idx > 0 ? siblings[idx - 1] : null
    },
    get nextElementSibling() {
      const siblings = this.parentNode?.children
      if (!siblings) return null
      const idx = siblings.indexOf(this)
      return idx >= 0 && idx < siblings.length - 1 ? siblings[idx + 1] : null
    },
    children: [],
    isConnected: true,
    colSpan: 1,
    rowSpan: 1,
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
      copy.rowSpan = this.rowSpan
      copy._rect = { ...this._rect }
      copy._computed = { ...this._computed }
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

function createGeneralMockDoc(bodyPadding = 10) {
  const doc = {
    createElement: tag => createMockElement(tag, doc),
    documentElement: { scrollHeight: 0 },
  }
  const body = createMockElement('body', doc)
  body._computed = {
    paddingTop: `${bodyPadding}px`,
    paddingBottom: `${bodyPadding}px`,
    display: 'block',
    position: 'static',
  }
  doc.body = body

  const layoutNode = (node, startY) => {
    if (node.classList.contains('pms-page-spacer')) {
      const h = node.tagName === 'TR'
        ? parseFloat(node.firstElementChild?.style.getPropertyValue('height') || '0')
        : parseFloat(node.style.getPropertyValue('height') || '0')
      node._rect = { top: startY, height: h }
      return startY + h
    }
    if (node.classList.contains('pms-page-break')) {
      node._rect = { top: startY, height: 0 }
      return startY
    }
    if (['TABLE', 'THEAD', 'TBODY', 'TFOOT'].includes(node.tagName)) {
      let y = startY
      for (const child of node.children) y = layoutNode(child, y)
      node._rect = { top: startY, height: y - startY }
      return y
    }
    if (node.tagName === 'TR') {
      const nestedTable = node.children.find(c => c.tagName === 'TD')?.children.find(ch => ch.tagName === 'TABLE')
      if (nestedTable && node.children.length === 1) {
        let y = startY
        for (const cell of node.children) {
          let cy = y
          for (const ch of cell.children) cy = layoutNode(ch, cy)
          cell._rect = { top: y, height: cy - y }
          y = cy
        }
        node._rect = { top: startY, height: y - startY }
        return y
      }
      const h = node._baseHeight ?? node._rect.height
      node._rect = { top: startY, height: h }
      return startY + h
    }
    if (node.children.length > 0 && !node._atomicHeight) {
      let y = startY
      for (const child of node.children) y = layoutNode(child, y)
      node._rect = { top: startY, height: y - startY }
      return y
    }
    const h = node._baseHeight ?? node._rect.height
    node._rect = { top: startY, height: h }
    return startY + h
  }

  doc._relayout = () => {
    let y = bodyPadding
    for (const child of body.children) {
      y = layoutNode(child, y)
    }
    doc.documentElement.scrollHeight = y + bodyPadding
  }

  doc.querySelectorAll = selector => {
    const matches = []
    const walk = node => {
      for (const child of node.children) {
        if (selector === '.pms-page-spacer, .pms-page-repeat' && (child.classList.contains('pms-page-spacer') || child.classList.contains('pms-page-repeat'))) matches.push(child)
        else if (selector === '[data-pms-rowspan-clone]' && child.hasAttribute('data-pms-rowspan-clone')) matches.push(child)
        else if (selector === '[data-pms-orig-rowspan]' && child.hasAttribute('data-pms-orig-rowspan')) matches.push(child)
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
  return { doc, body }
}

function makeTable(doc, { headerHeight = 20, cols = 2 } = {}) {
  const table = createMockElement('table', doc)
  const thead = createMockElement('thead', doc)
  const headRow = createMockElement('tr', doc)
  headRow._baseHeight = headerHeight
  headRow._rect.height = headerHeight
  for (let c = 0; c < cols; c += 1) headRow.appendChild(createMockElement('th', doc))
  thead.appendChild(headRow)
  const tbody = createMockElement('tbody', doc)
  table.appendChild(thead)
  table.appendChild(tbody)
  return { table, thead, tbody, headRow }
}

function makeRow(doc, height, cols = 2) {
  const tr = createMockElement('tr', doc)
  tr._baseHeight = height
  tr._rect.height = height
  for (let c = 0; c < cols; c += 1) tr.appendChild(createMockElement('td', doc))
  return tr
}

test('ENGINE-01: row landing inside dead-zone [contentEnd, nextPageStart) breaks with spacer + repeated header', () => {
  const { doc, body } = createGeneralMockDoc(10)
  // paper.height = 100, gap = 16 -> pitch = 116, pageStart = 10, contentEnd = 90, page2Start = 126
  const { table, tbody } = makeTable(doc, { headerHeight: 20, cols: 2 })
  // Rows fill exactly [10..90]: thead(20) + r1(30) + r2(30) = 80 -> next row starts at top = 90 (dead-zone!)
  const r1 = makeRow(doc, 30)
  const r2 = makeRow(doc, 30)
  const r3 = makeRow(doc, 25)
  const r4 = makeRow(doc, 25)
  tbody.appendChild(r1)
  tbody.appendChild(r2)
  tbody.appendChild(r3)
  tbody.appendChild(r4)
  body.appendChild(table)
  doc._relayout()

  assert.equal(r3.getBoundingClientRect().top, 90)
  const result = paginateReportDocument(doc, { height: 100 }, 16)
  assert.equal(result.pageCount, 2)

  const spacers = tbody.children.filter(r => r.classList.contains('pms-page-spacer'))
  const repeats = tbody.children.filter(r => r.classList.contains('pms-page-repeat'))
  assert.equal(spacers.length, 1, 'dead-zone row must trigger spacer insertion')
  assert.equal(repeats.length, 1, 'dead-zone row must clone thead on page 2')
  // Repeat header starts at page 2 top (126), r3 starts right below it (146)
  assert.equal(repeats[0].getBoundingClientRect().top, 126)
  assert.equal(r3.getBoundingClientRect().top, 146)
})

test('ENGINE-01: oversized single element at pageStart does not loop and following dead-zone row still breaks cleanly', () => {
  const { doc, body } = createGeneralMockDoc(10)
  // paper.height = 100, gap = 16 -> pitch = 116, usableHeight = 80, contentEnd = 90, page2Start = 126
  const giant = createMockElement('div', doc)
  giant._baseHeight = 95
  giant._rect.height = 95 // [10..105], exceeds usableHeight (80)
  const after = createMockElement('div', doc)
  after._baseHeight = 30
  after._rect.height = 30 // starts at 105 inside dead-zone [90..126)
  body.appendChild(giant)
  body.appendChild(after)
  doc._relayout()

  const result = paginateReportDocument(doc, { height: 100 }, 16)
  assert.equal(result.pageCount, 2)
  assert.equal(giant.getBoundingClientRect().top, 10, 'oversized block stays at top of page 1')
  assert.equal(after.getBoundingClientRect().top, 126, 'following dead-zone block breaks cleanly to page 2')
})

test('ENGINE-04: group/subgroup header chain moves with its first overflowing detail row', () => {
  const { doc, body } = createGeneralMockDoc(10)
  // paper.height = 200, gap = 16 -> pitch = 216, usableHeight = 180, contentEnd = 190, page2Start = 226
  const { table, tbody } = makeTable(doc, { headerHeight: 20, cols: 2 })
  tbody.appendChild(makeRow(doc, 120)) // [30..150]
  const groupHdr = makeRow(doc, 18, 1)
  groupHdr.classList.add('pms-group-header') // [150..168]
  const subHdr = makeRow(doc, 16, 1)
  subHdr.setAttribute('data-pms-row-role', 'subgroup-header') // [168..184]
  const detail = makeRow(doc, 24) // [184..208] -> overflows contentEnd (190)
  tbody.appendChild(groupHdr)
  tbody.appendChild(subHdr)
  tbody.appendChild(detail)
  body.appendChild(table)
  doc._relayout()

  paginateReportDocument(doc, { height: 200 }, 16)
  const spacerIdx = tbody.children.findIndex(r => r.classList.contains('pms-page-spacer'))
  const repeatIdx = tbody.children.findIndex(r => r.classList.contains('pms-page-repeat'))
  const groupIdx = tbody.children.indexOf(groupHdr)
  assert.ok(spacerIdx >= 0 && repeatIdx === spacerIdx + 1)
  assert.equal(groupIdx, repeatIdx + 1, 'spacer + repeated header must precede the group header chain')
  assert.equal(groupHdr.getBoundingClientRect().top, 246) // 226 + 20 (thead)
  assert.equal(detail.getBoundingClientRect().top, 280) // 246 + 18 + 16
})

test('ENGINE-04: legacy single-cell td.date-group and section heading avoid orphan breaks', () => {
  const { doc, body } = createGeneralMockDoc(10)
  // paper.height = 200, gap = 16 -> contentEnd = 190, page2Start = 226
  const { table, tbody } = makeTable(doc, { headerHeight: 20, cols: 2 })
  tbody.appendChild(makeRow(doc, 140)) // [30..170]
  const legacyGroupRow = makeRow(doc, 15, 1)
  legacyGroupRow.cells[0].classList.add('date-group') // [170..185]
  const detail = makeRow(doc, 25) // [185..210] overflows 190
  tbody.appendChild(legacyGroupRow)
  tbody.appendChild(detail)
  body.appendChild(table)
  doc._relayout()

  paginateReportDocument(doc, { height: 200 }, 16)
  assert.equal(legacyGroupRow.getBoundingClientRect().top, 246, 'legacy td.date-group row moves with first detail row')

  // Section heading (.cashier-shift-section-title) before overflowing paragraph
  const { doc: doc2, body: body2 } = createGeneralMockDoc(10)
  const filler = createMockElement('div', doc2)
  filler._baseHeight = 160
  const heading = createMockElement('div', doc2)
  heading.classList.add('cashier-shift-section-title')
  heading._baseHeight = 16 // [170..186]
  const para = createMockElement('p', doc2)
  para._baseHeight = 25 // [186..211] overflows 190
  body2.appendChild(filler)
  body2.appendChild(heading)
  body2.appendChild(para)
  doc2._relayout()

  paginateReportDocument(doc2, { height: 200 }, 16)
  assert.equal(heading.getBoundingClientRect().top, 226, 'section title moves onto page 2 with its content')
  assert.equal(para.getBoundingClientRect().top, 242)
})

test('ENGINE-05: CSS break-inside: avoid keeps fitting block intact and recurses when taller than usableHeight', () => {
  // Case 1: Fits within usableHeight -> pushed intact
  const { doc, body } = createGeneralMockDoc(10)
  // paper.height = 120, gap = 16 -> usableHeight = 100, contentEnd = 110, page2Start = 146
  const intro = createMockElement('div', doc)
  intro._baseHeight = 70 // [10..80]
  const card = createMockElement('div', doc)
  card._computed = { display: 'block', position: 'static', 'break-inside': 'avoid' }
  const p1 = createMockElement('p', doc); p1._baseHeight = 25
  const p2 = createMockElement('p', doc); p2._baseHeight = 25
  card.appendChild(p1)
  card.appendChild(p2) // card height 50 <= 100, [80..130] overflows 110
  body.appendChild(intro)
  body.appendChild(card)
  doc._relayout()

  paginateReportDocument(doc, { height: 120 }, 16)
  assert.equal(collectSpacers(card).length, 0, 'fitting break-inside:avoid block must not split internally')
  assert.equal(card.getBoundingClientRect().top, 146)

  // Case 2: Taller than usableHeight -> recurses into children
  const { doc: doc2, body: body2 } = createGeneralMockDoc(10)
  const tallCard = createMockElement('div', doc2)
  tallCard._computed = { display: 'block', position: 'static', pageBreakInside: 'avoid' }
  const c1 = createMockElement('p', doc2); c1._baseHeight = 60
  const c2 = createMockElement('p', doc2); c2._baseHeight = 60 // total 120 > usableHeight 100
  tallCard.appendChild(c1)
  tallCard.appendChild(c2)
  body2.appendChild(tallCard)
  doc2._relayout()

  paginateReportDocument(doc2, { height: 120 }, 16)
  assert.equal(collectSpacers(tallCard).length, 1, 'oversized break-inside:avoid block must recurse and split children')
  assert.equal(c2.getBoundingClientRect().top, 146)
})

test('ENGINE-06: >1-page merged-continuation group splits cleanly without blank-page cascade and restores idempotently', () => {
  const { doc, body } = createGeneralMockDoc(10)
  // paper.height = 140, gap = 16 -> pitch = 156, usableHeight = 120, contentEnd = 130, page2Start = 166
  const { table, tbody } = makeTable(doc, { headerHeight: 20, cols: 3 })
  tbody.appendChild(makeRow(doc, 40, 3)) // [30..70] -> merged group starts mid-page 1!

  // 10-row group (10 * 25 = 250px > usableHeight - headerHeight = 100px)
  const groupRows = []
  for (let i = 0; i < 10; i += 1) {
    const tr = createMockElement('tr', doc)
    tr._baseHeight = 25
    tr._rect.height = 25
    if (i === 0) {
      const spanCell = createMockElement('td', doc)
      spanCell.setAttribute('rowspan', '10')
      spanCell.rowSpan = 10
      spanCell.classList.add('booking-cell')
      tr.appendChild(spanCell)
    } else {
      tr.setAttribute('data-pms-merged-continuation', '1')
    }
    tr.appendChild(createMockElement('td', doc))
    tr.appendChild(createMockElement('td', doc))
    tbody.appendChild(tr)
    groupRows.push(tr)
  }
  body.appendChild(table)
  doc._relayout()

  const res = paginateReportDocument(doc, { height: 140 }, 16)
  // Page 1: thead(20) + lead(40) + 2 group rows(50) = 110 <= 120 -> splits at groupRows[2]
  // Page 2: repeat(20) + 4 group rows(100) = 120 -> splits at groupRows[6]
  // Page 3: repeat(20) + 4 group rows(100) = 120
  assert.equal(res.pageCount, 3, 'must produce exactly 3 full pages with zero blank-page cascade')
  assert.equal(groupRows[0].cells.length, 3)
  assert.equal(groupRows[0].cells[0].getAttribute('rowspan'), '2', 'headRow rowspan reduced to rows remaining on page 1')
  assert.equal(groupRows[2].cells.length, 3, 'page 2 first row receives cloned spanned leading cell')
  assert.equal(groupRows[2].cells[0].getAttribute('rowspan'), '4')
  assert.equal(groupRows[2].cells[0].hasAttribute('data-pms-rowspan-clone'), true)
  assert.equal(groupRows[6].cells.length, 3, 'page 3 first row receives cloned spanned leading cell')
  assert.equal(groupRows[6].cells[0].getAttribute('rowspan'), '4')

  // Re-paginating on tall paper restores original DOM cleanly (idempotent)
  const resTall = paginateReportDocument(doc, { height: 1000 }, 16)
  assert.equal(resTall.pageCount, 1)
  assert.equal(groupRows[0].cells[0].getAttribute('rowspan'), '10')
  assert.equal(groupRows[0].cells[0].hasAttribute('data-pms-orig-rowspan'), false)
  assert.equal(groupRows[2].cells.length, 2, 'cloned rowspan cells removed on re-pagination')
  assert.equal(groupRows[6].cells.length, 2)
})

test('ENGINE-06: raw <td rowspan> without data-pms-merged-continuation keeps small groups intact and splits >1-page groups with middle spanned cells', () => {
  // Small raw rowspan group moves intact onto page 2
  const { doc, body } = createGeneralMockDoc(10)
  // paper.height = 160, gap = 16 -> usableHeight = 140, contentEnd = 150, page2Start = 186
  const { table, tbody } = makeTable(doc, { headerHeight: 20, cols: 3 })
  tbody.appendChild(makeRow(doc, 95, 3)) // [30..125]
  const r0 = createMockElement('tr', doc); r0._baseHeight = 20
  const tdSpan = createMockElement('td', doc); tdSpan.setAttribute('rowspan', '3'); tdSpan.rowSpan = 3
  r0.appendChild(tdSpan); r0.appendChild(createMockElement('td', doc)); r0.appendChild(createMockElement('td', doc))
  const r1 = makeRow(doc, 20, 2) // [145..165] -> overflows 150
  const r2 = makeRow(doc, 20, 2)
  tbody.appendChild(r0); tbody.appendChild(r1); tbody.appendChild(r2)
  body.appendChild(table)
  doc._relayout()

  paginateReportDocument(doc, { height: 160 }, 16)
  assert.equal(r0.getBoundingClientRect().top, 206, 'small raw rowspan group moves intact to page 2 (186 + 20)')
  assert.equal(tdSpan.getAttribute('rowspan'), '3', 'small raw rowspan stays unsplit')

  // Large raw rowspan group with spanned cell in column 1 (middle column) splits cleanly
  const { doc: doc2, body: body2 } = createGeneralMockDoc(10)
  const { table: t2, tbody: tb2 } = makeTable(doc2, { headerHeight: 20, cols: 3 })
  const rows = []
  for (let i = 0; i < 6; i += 1) {
    const tr = createMockElement('tr', doc2); tr._baseHeight = 30
    const c0 = createMockElement('td', doc2); c0.className = `col0-${i}`
    tr.appendChild(c0)
    if (i === 0) {
      const midSpan = createMockElement('td', doc2)
      midSpan.className = 'mid-span'
      midSpan.setAttribute('rowspan', '6')
      midSpan.rowSpan = 6
      tr.appendChild(midSpan)
    }
    const c2 = createMockElement('td', doc2); c2.className = `col2-${i}`
    tr.appendChild(c2)
    tb2.appendChild(tr)
    rows.push(tr)
  }
  body2.appendChild(t2)
  doc2._relayout()

  // paper.height = 140 -> usableHeight = 120 -> thead(20) + 3 rows(90) = 110 fit on page 1, row 3 breaks to page 2
  paginateReportDocument(doc2, { height: 140 }, 16)
  assert.equal(rows[0].cells[1].getAttribute('rowspan'), '3')
  assert.equal(rows[3].cells.length, 3)
  assert.equal(rows[3].cells[0].className, 'col0-3')
  assert.equal(rows[3].cells[1].className, 'mid-span', 'cloned middle spanned cell placed at exact column index 1')
  assert.equal(rows[3].cells[1].getAttribute('rowspan'), '3')
  assert.equal(rows[3].cells[2].className, 'col2-3')
})

test('ENGINE-07: flex container with multi-row table and layout <tr> wrapping nested multi-row table recurse for pagination', () => {
  // Flex container wrapping a multi-row table (no data-pms-keep-together)
  const { doc, body } = createGeneralMockDoc(10)
  const flexWrap = createMockElement('div', doc)
  flexWrap._computed = { display: 'flex', position: 'static' }
  const { table, tbody } = makeTable(doc, { headerHeight: 20, cols: 2 })
  for (let i = 0; i < 6; i += 1) tbody.appendChild(makeRow(doc, 30, 2))
  flexWrap.appendChild(table)
  body.appendChild(flexWrap)
  doc._relayout()

  const res = paginateReportDocument(doc, { height: 140 }, 16)
  assert.equal(res.pageCount, 2)
  assert.equal(tbody.children.filter(r => r.classList.contains('pms-page-spacer')).length, 1)
  assert.equal(tbody.children.filter(r => r.classList.contains('pms-page-repeat')).length, 1)

  // Layout <tr> directly wrapping a nested multi-row <table>
  const { doc: doc2, body: body2 } = createGeneralMockDoc(10)
  const outerTable = createMockElement('table', doc2)
  const outerTbody = createMockElement('tbody', doc2)
  const layoutTr = createMockElement('tr', doc2)
  const layoutTd = createMockElement('td', doc2)
  const { table: innerTable, tbody: innerTbody } = makeTable(doc2, { headerHeight: 20, cols: 2 })
  for (let i = 0; i < 6; i += 1) innerTbody.appendChild(makeRow(doc2, 30, 2))
  layoutTd.appendChild(innerTable)
  layoutTr.appendChild(layoutTd)
  outerTbody.appendChild(layoutTr)
  outerTable.appendChild(outerTbody)
  body2.appendChild(outerTable)
  doc2._relayout()

  const res2 = paginateReportDocument(doc2, { height: 140 }, 16)
  assert.equal(res2.pageCount, 2)
  assert.equal(innerTbody.children.filter(r => r.classList.contains('pms-page-spacer')).length, 1, 'inner table rows paginate cleanly')
  assert.equal(innerTbody.children.filter(r => r.classList.contains('pms-page-repeat')).length, 1)
})

test('ENGINE-11: printStyles disables tfoot repeat, breaks inside tfoot never clone thead, and cloneHeaderRow preserves geometry styles with !important', () => {
  const css = printStyles({ widthMm: 210, heightMm: 297, height: 1122 }, { top: 10, right: 10, bottom: 10, left: 10 })
  assert.match(css, /thead\s*\{\s*display:\s*table-row-group\s*!important;\s*\}/)
  assert.match(css, /tfoot\s*\{\s*display:\s*table-row-group\s*!important;\s*\}/)
  assert.match(css, /\.pms-page-break\s*\{[^}]*break-after:\s*auto\s*!important/)

  const { doc, body } = createGeneralMockDoc(10)
  // paper.height = 120, gap = 16 -> contentEnd = 110, page2Start = 146
  const { table, tbody, headRow } = makeTable(doc, { headerHeight: 20, cols: 2 })
  headRow.cells[0]._computed = {
    'background-color': 'rgb(240, 240, 240)',
    'white-space': 'nowrap',
    'word-break': 'break-word',
    'overflow-wrap': 'anywhere',
    width: '120px',
    'min-width': '80px',
    'max-width': '160px',
    padding: '4px 6px',
    'line-height': '16px',
  }
  tbody.appendChild(makeRow(doc, 35, 2)) // [30..65]
  tbody.appendChild(makeRow(doc, 35, 2)) // [65..100]
  const tfoot = createMockElement('tfoot', doc)
  const footRow = makeRow(doc, 25, 2) // [100..125] overflows 110!
  tfoot.appendChild(footRow)
  table.appendChild(tfoot)
  body.appendChild(table)
  doc._relayout()

  paginateReportDocument(doc, { height: 120 }, 16)
  assert.equal(tfoot.children.filter(r => r.classList.contains('pms-page-spacer')).length, 1, 'tfoot receives spacer row')
  assert.equal(tfoot.children.filter(r => r.classList.contains('pms-page-repeat')).length, 0, 'tfoot must NEVER receive cloned thead rows')
  assert.equal(footRow.getBoundingClientRect().top, 146)

  // Verify cloneHeaderRow preserves geometry styles with !important on tbody breaks
  tbody.appendChild(makeRow(doc, 35, 2))
  doc._relayout()
  paginateReportDocument(doc, { height: 120 }, 16)
  const repeat = tbody.children.find(r => r.classList.contains('pms-page-repeat'))
  assert.ok(repeat)
  for (const [prop, expected] of [
    ['white-space', 'nowrap'],
    ['word-break', 'break-word'],
    ['overflow-wrap', 'anywhere'],
    ['width', '120px'],
    ['min-width', '80px'],
    ['max-width', '160px'],
    ['padding', '4px 6px'],
    ['line-height', '16px'],
  ]) {
    assert.equal(repeat.cells[0].style.getPropertyValue(prop), expected)
    assert.equal(repeat.cells[0].style.getPropertyPriority(prop), 'important')
  }
})

test('ENGINE-12: spacer sets font-size:0/line-height:0/overflow:hidden, direct-only colSpan ignores nested tables, and drift adjusts post-clone', () => {
  const { doc, body } = createGeneralMockDoc(10)
  const { table, tbody } = makeTable(doc, { headerHeight: 20, cols: 2 })

  // Row 1 contains a nested 5-column table inside cell 0 (must NOT inflate outer spacer colSpan)
  const r1 = makeRow(doc, 55, 2)
  const nested = createMockElement('table', doc)
  const nestedTbody = createMockElement('tbody', doc)
  nestedTbody.appendChild(makeRow(doc, 10, 5))
  nested.appendChild(nestedTbody)
  r1.cells[0].appendChild(nested)
  tbody.appendChild(r1)

  const r2 = makeRow(doc, 40, 2) // [85..125] overflows contentEnd (110)
  tbody.appendChild(r2)
  body.appendChild(table)

  // Inject +3px layout drift ONLY when repeated header is inserted, proving drift runs post-clone
  const baseRelayout = doc._relayout
  doc._relayout = () => {
    baseRelayout()
    const repeat = tbody.children.find(r => r.classList.contains('pms-page-repeat'))
    if (repeat) {
      const idx = tbody.children.indexOf(repeat)
      for (let k = idx; k < tbody.children.length; k += 1) {
        tbody.children[k]._rect.top += 3
      }
    }
  }
  doc._relayout()

  paginateReportDocument(doc, { height: 120 }, 16)
  const spacer = tbody.children.find(r => r.classList.contains('pms-page-spacer'))
  const repeat = tbody.children.find(r => r.classList.contains('pms-page-repeat'))
  assert.ok(spacer && repeat)
  const cell = spacer.children[0]
  assert.equal(cell.colSpan, 2, 'nested 5-col table must not inflate outer 2-col table spacer colSpan')
  assert.equal(cell.style.getPropertyValue('font-size'), '0')
  assert.equal(cell.style.getPropertyPriority('font-size'), 'important')
  assert.equal(cell.style.getPropertyValue('line-height'), '0')
  assert.equal(cell.style.getPropertyPriority('line-height'), 'important')
  assert.equal(cell.style.getPropertyValue('overflow'), 'hidden')
  assert.equal(cell.style.getPropertyPriority('overflow'), 'important')
  // Post-clone drift (-3px) compensated so repeat sits at page2Start (146) and r2 at 166
  assert.equal(repeat.getBoundingClientRect().top, 146)
  assert.equal(r2.getBoundingClientRect().top, 166)
})

test('ENGINE-13: zero-height .pms-page-break forces page break without creating blank pages at top of page', () => {
  const { doc, body } = createGeneralMockDoc(10)
  // paper.height = 200, gap = 16 -> page2Start = 226
  const leadBreak = createMockElement('div', doc)
  leadBreak.classList.add('pms-page-break') // at pageStart (10) -> should NOT create blank page 1
  const sec1 = createMockElement('div', doc); sec1._baseHeight = 50
  const midBreak = createMockElement('div', doc)
  midBreak.classList.add('pms-page-break') // at y = 60 -> forces break to 226
  const sec2 = createMockElement('div', doc); sec2._baseHeight = 40
  body.appendChild(leadBreak)
  body.appendChild(sec1)
  body.appendChild(midBreak)
  body.appendChild(sec2)
  doc._relayout()

  assert.equal(midBreak.getBoundingClientRect().height, 0)
  const res = paginateReportDocument(doc, { height: 200 }, 16)
  assert.equal(res.pageCount, 2)
  assert.equal(collectSpacers(body).length, 1)
  assert.equal(sec1.getBoundingClientRect().top, 10)
  assert.equal(sec2.getBoundingClientRect().top, 226)
})

test('ENGINE-14 & ENGINE-15: scopeExportCss, viewerStyles, printStyles, and ReportViewer source contracts', async () => {
  // scopeExportCss handles html, body, html body, html > body, html, body cleanly
  const scoped = scopeExportCss(
    'html, body { margin: 0; } html body { font-size: 12px; } html > body > table { width: 100%; } html body .cell { color: #000; } .body-row td { padding: 2px; } @page { size: A4; }',
    'pms-export-root',
  )
  assert.doesNotMatch(scoped, /\.pms-export-root\s*[>]?\s*\.pms-export-root/)
  assert.doesNotMatch(scoped, /\.pms-export-root\s*[>]?\s*body\b/)
  assert.doesNotMatch(scoped, /@page/)
  assert.match(scoped, /\.pms-export-root\{\s*margin:\s*0;\s*\}/)
  assert.match(scoped, /\.pms-export-root\{\s*font-size:\s*12px;\s*\}/)
  assert.match(scoped, /\.pms-export-root\s*>\s*table\{\s*width:\s*100%;\s*\}/)
  assert.match(scoped, /\.pms-export-root\s+\.cell\{\s*color:\s*#000;\s*\}/)
  assert.match(scoped, /\.pms-export-root\s+\.body-row td\{\s*padding:\s*2px;\s*\}/)

  // Subpixel horizontal overflow prevention in viewerStyles and printStyles
  const vCss = viewerStyles({ height: 1122.5197 }, 16)
  assert.match(vCss, /overflow-x:\s*clip\s*!important/)
  assert.match(vCss, /max-width:\s*100%\s*!important/)
  const pCss = printStyles({ widthMm: 210, heightMm: 297, height: 1122.5197 }, { top: 0, right: 0, bottom: 0, left: 0 })
  assert.match(pCss, /overflow-x:\s*clip\s*!important/)

  // ReportViewer.vue source contracts for ENGINE-02, ENGINE-10, ENGINE-14, ENGINE-15
  const { readFile } = await import('node:fs/promises')
  const viewerSrc = await readFile(new URL('./ReportViewer.vue', import.meta.url), 'utf8')
  assert.match(viewerSrc, /html,\s*body\s*\{\s*overflow:\s*hidden\s*!important;\s*\}/, 'ENGINE-02: hidden iframe overflow hidden CSS')
  assert.match(viewerSrc, /setAttribute\('scrolling',\s*'no'\)/, 'ENGINE-02: scrolling="no" on hidden print/export iframes')
  assert.match(viewerSrc, /watch\(\s*paper,[\s\S]*\{\s*deep:\s*true\s*\}/, 'ENGINE-10: deep watch on paper')
  assert.match(viewerSrc, /viewMode\.value === 'single'[\s\S]*scroller\.value\.scrollTop = 0/, 'ENGINE-10: single-page goToPage resets scrollTop')
  assert.doesNotMatch(viewerSrc, /60000/, 'ENGINE-15: no premature 60s iframe cleanup timeout')
  assert.match(viewerSrc, /cleanupPrintHost\(\)/, 'ENGINE-15: print host cleanup helper used across print and unmount')
  assert.match(viewerSrc, /exportPaper\s*=\s*\{\s*\.\.\.paper\.value,\s*width,\s*height:\s*pageHeight\s*\}/, 'ENGINE-15: integer pageHeight consistency in exportAsImage')
})

test('ENGINE-05: honors CSS break-inside avoid on summary tables that fit within one page', () => {
  const { doc, body } = createGeneralMockDoc(10)
  // paper.height = 200, margins = 10 -> usableHeight = 180, page1 contentEnd = 190, page2Start = 226
  const lead = createMockElement('div', doc)
  lead._baseHeight = 130 // y: 10..140
  const tbl = createMockElement('table', doc)
  tbl._computed = { pageBreakInside: 'avoid', breakInside: 'avoid-page' }
  const tbody = createMockElement('tbody', doc)
  const r1 = createMockElement('tr', doc); r1._baseHeight = 40
  const r2 = createMockElement('tr', doc); r2._baseHeight = 40
  tbody.appendChild(r1)
  tbody.appendChild(r2)
  tbl.appendChild(tbody) // total height = 80 (fits on one page, overflows 140+80=220 > 190)
  body.appendChild(lead)
  body.appendChild(tbl)
  doc._relayout()

  const res = paginateReportDocument(doc, { height: 200 }, 16)
  assert.equal(res.pageCount, 2)
  assert.equal(body.children.filter(c => c.classList.contains('pms-page-spacer')).length, 1, 'summary table moves atomically as a block')
  assert.equal(tbody.children.filter(c => c.classList.contains('pms-page-spacer')).length, 0, 'summary table is not split internally')
  assert.equal(tbl.getBoundingClientRect().top, 226)
})
