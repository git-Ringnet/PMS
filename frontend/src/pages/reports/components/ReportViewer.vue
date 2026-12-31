<script setup>
import { computed, nextTick, onActivated, onBeforeUnmount, onDeactivated, onMounted, ref, watch } from 'vue'
import { ChevronFirst, ChevronLast, ChevronLeft, ChevronRight, File, Files, LoaderCircle, Printer, ZoomIn, ZoomOut } from '@lucide/vue'
import { toJpeg, toPng } from 'html-to-image'
import { useAuthStore } from '@/stores/auth-store'
import { isEditMode, openReportLabelEditor } from '@/utils/translator'
import {
  DEFAULT_ZOOM_SETTING,
  PAGE_GAP,
  ZOOM_LEVELS,
  clampPage,
  nextZoom,
  normalizeZoomSetting,
  pagePitch,
  paginateReportDocument,
  paperMetrics,
  printStyles,
  scopeExportCss,
  viewerStyles,
} from './reportPagination'

const props = defineProps({
  html: { type: String, default: '' },
  template: { type: Object, default: null },
  tabKey: { type: [String, Number], default: '' },
  renderVersion: { type: Number, default: 0 },
  initialState: { type: Object, default: null },
})
const emit = defineEmits(['open-booking', 'open-report', 'update:view-state'])

const authStore = useAuthStore()

const zoomStorageKey = computed(() => `pms_report_viewer_zoom:${authStore.user?.id || authStore.user?.username || 'anon'}`)

const readStoredZoom = (key) => {
  try {
    const value = window.localStorage?.getItem(key)
    return value ? normalizeZoomSetting(value) : null
  } catch {
    return null
  }
}

const writeStoredZoom = (key, value) => {
  try {
    window.localStorage?.setItem(key, value)
  } catch {
    // Bỏ qua lỗi bộ nhớ cục bộ trong chế độ riêng tư.
  }
}

const resolveInitialZoom = () => {
  const fromSettings = authStore.settings?.report_viewer_zoom
  if (fromSettings !== undefined && fromSettings !== null && String(fromSettings).trim() !== '') {
    return normalizeZoomSetting(fromSettings)
  }
  const fromLocal = readStoredZoom(zoomStorageKey.value)
  if (fromLocal) return fromLocal
  return DEFAULT_ZOOM_SETTING
}

const normalizeViewState = (state) => ({
  scrollTop: Math.max(0, Number(state?.scrollTop) || 0),
  scrollLeft: Math.max(0, Number(state?.scrollLeft) || 0),
  currentPage: Math.max(1, Number(state?.currentPage) || 1),
  viewMode: state?.viewMode === 'single' ? 'single' : 'continuous',
})

const initialView = normalizeViewState(props.initialState)
const frame = ref(null)
const scroller = ref(null)
const stage = ref(null)
const pageCount = ref(1)
const currentPage = ref(initialView.currentPage)
const viewMode = ref(initialView.viewMode)
const zoomSetting = ref(resolveInitialZoom())
const paginating = ref(false)
const printing = ref(false)
const viewportSize = ref({ width: 0, height: 0 })
let resizeObserver = null
let contentObserver = null
let observedDoc = null
let remeasureTimer = null
let isPaginatingInternal = false
let boundImages = []
let fontDoneHandler = null
let loadToken = 0
let zoomSaveTimer = null
let scrollEmitTimer = null
let pendingViewStateEmit = null
let pendingRestoreState = props.initialState ? initialView : null
let deactivatedState = null
let isRestoringScroll = false
let lastKnownState = { ...initialView }
let lastLoadedHtml = ''
let activePrintHost = null

const paper = computed(() => paperMetrics(props.template))
const paperWidthPx = computed(() => Math.ceil(paper.value.width))
const pitch = computed(() => pagePitch(paper.value, PAGE_GAP))
const documentHeight = computed(() => pageCount.value * pitch.value - PAGE_GAP)
const zoom = computed(() => {
  const availableWidth = Math.max(200, viewportSize.value.width - 48)
  const availableHeight = Math.max(200, viewportSize.value.height - 48)
  if (zoomSetting.value === 'width') return availableWidth / paperWidthPx.value
  if (zoomSetting.value === 'page') return Math.min(availableWidth / paperWidthPx.value, availableHeight / paper.value.height)
  return Number(zoomSetting.value) / 100
})
const zoomPercent = computed(() => Math.round(zoom.value * 100))
const zoomOptions = computed(() => {
  const custom = Number(zoomSetting.value)
  if (!Number.isFinite(custom) || ZOOM_LEVELS.includes(custom)) return ZOOM_LEVELS
  return [...ZOOM_LEVELS, custom].sort((a, b) => a - b)
})
const pageOptions = computed(() => Array.from({ length: pageCount.value }, (_, index) => index + 1))

const stageStyle = computed(() => ({
  width: `${paperWidthPx.value * zoom.value}px`,
  height: `${(viewMode.value === 'single' ? paper.value.height : documentHeight.value) * zoom.value}px`,
}))
const frameStyle = computed(() => {
  const offset = viewMode.value === 'single' ? (currentPage.value - 1) * pitch.value * zoom.value : 0
  return {
    width: `${paperWidthPx.value}px`,
    height: `${documentHeight.value}px`,
    transform: `translateY(-${offset}px) scale(${zoom.value})`,
    transformOrigin: 'top left',
  }
})

const waitForImagesAndFonts = async (images, fonts) => {
  const pendingImages = [...(images || [])].filter(image => !image.complete)
  await Promise.all(pendingImages.map(image => new Promise(resolve => {
    image.addEventListener('load', resolve, { once: true })
    image.addEventListener('error', resolve, { once: true })
  })))
  try {
    await fonts?.ready
  } catch {
    // Font loading only affects measurement accuracy.
  }
}

const waitForAssets = async (doc) => waitForImagesAndFonts(doc.images, doc.fonts)

const bodyPadding = (doc) => {
  const style = doc.defaultView.getComputedStyle(doc.body)
  return {
    top: parseFloat(style.paddingTop) || 0,
    right: parseFloat(style.paddingRight) || 0,
    bottom: parseFloat(style.paddingBottom) || 0,
    left: parseFloat(style.paddingLeft) || 0,
  }
}

const appendStyle = (doc, css, attrName = '') => {
  const style = doc.createElement('style')
  if (attrName) style.setAttribute(attrName, '1')
  style.textContent = css
  doc.head.appendChild(style)
  return style
}

const upsertViewerStyle = (doc, css) => {
  let style = doc.head.querySelector('style[data-pms-viewer-style]')
  if (!style) {
    style = doc.createElement('style')
    style.setAttribute('data-pms-viewer-style', '1')
    doc.head.appendChild(style)
  }
  style.textContent = css
  return style
}

const cleanupPrintHost = (targetHost = activePrintHost) => {
  if (!targetHost) return
  if (targetHost.isConnected) targetHost.remove()
  if (activePrintHost === targetHost) activePrintHost = null
}

const captureCurrentState = () => ({
  scrollTop: scroller.value ? Math.max(0, scroller.value.scrollTop) : lastKnownState.scrollTop,
  scrollLeft: scroller.value ? Math.max(0, scroller.value.scrollLeft) : lastKnownState.scrollLeft,
  currentPage: currentPage.value,
  viewMode: viewMode.value,
})

const emitViewState = (overrideState = null, tabKey = props.tabKey) => {
  const snapshot = normalizeViewState(overrideState || captureCurrentState())
  if (tabKey === props.tabKey) lastKnownState = snapshot
  emit('update:view-state', { tabKey, ...snapshot })
}

const flushPendingViewStateEmit = () => {
  if (!scrollEmitTimer) return
  window.clearTimeout(scrollEmitTimer)
  scrollEmitTimer = null
  const pending = pendingViewStateEmit
  pendingViewStateEmit = null
  if (pending) emitViewState(pending.snapshot, pending.tabKey)
}

const scheduleViewStateEmit = () => {
  if (isRestoringScroll || paginating.value) return
  const capturedTabKey = props.tabKey
  const snapshot = captureCurrentState()
  lastKnownState = snapshot
  pendingViewStateEmit = { snapshot, tabKey: capturedTabKey }
  if (scrollEmitTimer) window.clearTimeout(scrollEmitTimer)
  scrollEmitTimer = window.setTimeout(() => {
    scrollEmitTimer = null
    const pending = pendingViewStateEmit
    pendingViewStateEmit = null
    if (pending) emitViewState(pending.snapshot, pending.tabKey)
  }, 120)
}

const applyScrollState = async (state) => {
  if (!state) return
  const target = normalizeViewState(state)
  isRestoringScroll = true
  try {
    viewMode.value = target.viewMode
    currentPage.value = clampPage(target.currentPage, pageCount.value)
    await nextTick()
    if (scroller.value) {
      scroller.value.scrollTop = target.scrollTop
      scroller.value.scrollLeft = target.scrollLeft
    }
    lastKnownState = {
      ...target,
      currentPage: currentPage.value,
    }
  } finally {
    window.setTimeout(() => {
      isRestoringScroll = false
    }, 50)
  }
}

// data-pms-drill = {"report": "<code>", "parameters": {...}}: mở báo cáo khác với tham số của ô được nhấp đúp.
const parseDrill = (element) => {
  try {
    const drill = JSON.parse(element?.getAttribute('data-pms-drill') || '')
    return drill?.report ? drill : null
  } catch {
    return null
  }
}

const handleDoubleClick = (event) => {
  const origin = event.target?.nodeType === 3 ? event.target.parentElement : event.target
  const drill = parseDrill(origin?.closest?.('[data-pms-drill]'))
  if (drill) {
    event.preventDefault()
    emit('open-report', drill)
    return
  }
  const target = origin?.closest?.('[data-pms-booking]')
  const bookingCode = target?.getAttribute('data-pms-booking')?.trim()
  if (!bookingCode) return
  event.preventDefault()
  const openInNewTab = Boolean(event.ctrlKey || event.metaKey)
  const bookingTarget = target.getAttribute('data-pms-target')?.trim() || ''
  if (bookingTarget === 'checkout') {
    const roomId = target.getAttribute('data-pms-room')?.trim() || ''
    emit('open-booking', { bookingCode, target: bookingTarget, roomId, openInNewTab })
    return
  }
  emit('open-booking', { bookingCode, openInNewTab })
}

// Chế độ dịch: bấm vào nhãn trên báo cáo để sửa bản dịch. Viền chỉ hiện trên màn hình, không in ra giấy.
const LABEL_EDIT_CSS = `@media screen {
  [data-i18n-src] { outline: 1px dashed rgba(245, 158, 11, .9); outline-offset: 1px; cursor: pointer; }
  [data-i18n-src]:hover { outline: 2px solid #f59e0b; background-color: rgba(251, 191, 36, .18); }
}`

const handleLabelClick = (event) => {
  if (!isEditMode.value) return
  const label = event.target?.closest?.('[data-i18n-src]')
  if (!label || !frame.value) return
  event.preventDefault()
  event.stopPropagation()
  const box = label.getBoundingClientRect()
  const host = frame.value.getBoundingClientRect()
  openReportLabelEditor(label.getAttribute('data-i18n-src'), props.template?.name, {
    left: host.left + box.left * zoom.value,
    top: host.top + box.top * zoom.value,
    bottom: host.top + box.bottom * zoom.value,
  })
}

const PAGINATION_CLASS_NAMES = ['pms-page-spacer', 'pms-page-repeat', 'pms-repeated-header', 'pms-page-break']

const isPaginationElement = (node) => {
  if (!node || node.nodeType !== 1) return false
  if (PAGINATION_CLASS_NAMES.some(cls => node.classList?.contains(cls))) return true
  if (node.tagName === 'STYLE' && (node.hasAttribute('data-pms-viewer-style') || node.hasAttribute('data-pms-measure-style'))) return true
  if (node.hasAttribute?.('data-pms-rowspan-clone') || node.hasAttribute?.('data-pms-split-table') || node.hasAttribute?.('data-pms-split-section')) return true
  return false
}

const isPaginationMutation = (mutation) => {
  if (mutation.type === 'childList') {
    const changed = [...mutation.addedNodes, ...mutation.removedNodes]
    return changed.length > 0 && changed.every(node => isPaginationElement(node))
  }
  if (mutation.type === 'attributes') {
    const name = String(mutation.attributeName || '')
    if (name.startsWith('data-pms-')) return true
    if (isPaginationElement(mutation.target)) return true
    if (mutation.target === observedDoc?.body && (name === 'style' || name === 'class')) return true
  }
  return false
}

const detachContentWatchers = () => {
  if (remeasureTimer) {
    window.clearTimeout(remeasureTimer)
    remeasureTimer = null
  }
  contentObserver?.disconnect()
  contentObserver = null
  for (const { img, handler } of boundImages) {
    img.removeEventListener('load', handler)
    img.removeEventListener('error', handler)
  }
  boundImages = []
  if (fontDoneHandler && observedDoc?.fonts?.removeEventListener) {
    observedDoc.fonts.removeEventListener('loadingdone', fontDoneHandler)
  }
  fontDoneHandler = null
  observedDoc = null
}

const detachFrameListeners = (doc) => {
  if (!doc) return
  doc.removeEventListener('dblclick', handleDoubleClick)
  doc.removeEventListener('click', handleLabelClick)
}

const scheduleRemeasure = (doc) => {
  if (!doc || doc !== frame.value?.contentDocument || isPaginatingInternal || paginating.value) return
  if (remeasureTimer) window.clearTimeout(remeasureTimer)
  remeasureTimer = window.setTimeout(() => {
    remeasureTimer = null
    if (!doc.body || doc !== frame.value?.contentDocument || isPaginatingInternal || paginating.value) return
    const savedScrollTop = scroller.value ? scroller.value.scrollTop : 0
    const savedScrollLeft = scroller.value ? scroller.value.scrollLeft : 0
    isPaginatingInternal = true
    isRestoringScroll = true
    contentObserver?.disconnect()
    try {
      const result = paginateReportDocument(doc, paper.value, PAGE_GAP)
      pageCount.value = result.pageCount
      currentPage.value = clampPage(currentPage.value, pageCount.value)
    } finally {
      if (scroller.value) {
        scroller.value.scrollTop = savedScrollTop
        scroller.value.scrollLeft = savedScrollLeft
      }
      isPaginatingInternal = false
      window.setTimeout(() => {
        isRestoringScroll = false
      }, 50)
      if (doc === observedDoc && doc.body && contentObserver) {
        contentObserver.observe(doc.body, { childList: true, subtree: true, attributes: true, characterData: true })
      }
    }
  }, 120)
}

const attachContentWatchers = (doc) => {
  detachContentWatchers()
  if (!doc?.body) return
  observedDoc = doc

  const onAssetSettled = () => scheduleRemeasure(doc)
  for (const img of [...(doc.images || [])]) {
    img.addEventListener('load', onAssetSettled)
    img.addEventListener('error', onAssetSettled)
    boundImages.push({ img, handler: onAssetSettled })
  }

  if (doc.fonts?.addEventListener) {
    fontDoneHandler = onAssetSettled
    doc.fonts.addEventListener('loadingdone', fontDoneHandler)
  }

  if (typeof MutationObserver !== 'undefined') {
    contentObserver = new MutationObserver((mutations) => {
      if (isPaginatingInternal || paginating.value) return
      if (mutations.some(m => !isPaginationMutation(m))) {
        scheduleRemeasure(doc)
      }
    })
    contentObserver.observe(doc.body, { childList: true, subtree: true, attributes: true, characterData: true })
  }
}

const handleFrameLoad = async () => {
  const doc = frame.value?.contentDocument
  if (observedDoc && observedDoc !== doc) detachFrameListeners(observedDoc)
  detachContentWatchers()
  if (!doc?.body || !props.html) return
  const token = ++loadToken
  paginating.value = true
  isPaginatingInternal = true
  try {
    upsertViewerStyle(doc, viewerStyles(paper.value, PAGE_GAP))
    await waitForAssets(doc)
    if (token !== loadToken) return
    pageCount.value = paginateReportDocument(doc, paper.value, PAGE_GAP).pageCount
    lastLoadedHtml = props.html
    detachFrameListeners(doc)
    doc.addEventListener('dblclick', handleDoubleClick)
    doc.addEventListener('click', handleLabelClick)
    if (isEditMode.value) appendStyle(doc, LABEL_EDIT_CSS)
    if (pendingRestoreState) {
      const stateToRestore = pendingRestoreState
      pendingRestoreState = null
      await applyScrollState(stateToRestore)
    } else {
      currentPage.value = clampPage(currentPage.value, pageCount.value)
    }
    attachContentWatchers(doc)
  } finally {
    isPaginatingInternal = false
    if (token === loadToken) paginating.value = false
  }
}

const repaginateLoadedFrame = async () => {
  const doc = frame.value?.contentDocument
  if (!doc?.body || !props.html || props.html !== lastLoadedHtml) return
  const token = ++loadToken
  paginating.value = true
  isPaginatingInternal = true
  contentObserver?.disconnect()
  try {
    await nextTick()
    if (token !== loadToken) return
    upsertViewerStyle(doc, viewerStyles(paper.value, PAGE_GAP))
    await waitForAssets(doc)
    if (token !== loadToken) return
    pageCount.value = paginateReportDocument(doc, paper.value, PAGE_GAP).pageCount
    currentPage.value = clampPage(currentPage.value, pageCount.value)
    await nextTick()
    if (viewMode.value === 'continuous') scrollToPage(currentPage.value)
    else if (scroller.value) scroller.value.scrollTop = 0
  } finally {
    isPaginatingInternal = false
    if (token === loadToken) paginating.value = false
    if (doc === observedDoc && doc.body && contentObserver) {
      contentObserver.observe(doc.body, { childList: true, subtree: true, attributes: true, characterData: true })
    }
  }
}

const scrollToPage = (page) => {
  if (viewMode.value !== 'continuous' || !scroller.value || !stage.value) return
  scroller.value.scrollTo({ top: stage.value.offsetTop + (page - 1) * pitch.value * zoom.value - 16 })
}

const goToPage = (page) => {
  currentPage.value = clampPage(page, pageCount.value)
  if (viewMode.value === 'single') {
    if (scroller.value) scroller.value.scrollTop = 0
  } else {
    scrollToPage(currentPage.value)
  }
  nextTick(() => emitViewState())
}

const syncCurrentPage = () => {
  if (viewMode.value !== 'continuous' || !scroller.value || !stage.value) return
  const position = scroller.value.scrollTop - stage.value.offsetTop + scroller.value.clientHeight * 0.3
  currentPage.value = clampPage(Math.floor(position / (pitch.value * zoom.value)) + 1, pageCount.value)
}

const handleScroll = () => {
  if (isRestoringScroll) return
  syncCurrentPage()
  scheduleViewStateEmit()
}

const persistZoomSetting = (next) => {
  const normalized = normalizeZoomSetting(next)
  zoomSetting.value = normalized
  writeStoredZoom(zoomStorageKey.value, normalized)
  if (zoomSaveTimer) window.clearTimeout(zoomSaveTimer)
  zoomSaveTimer = window.setTimeout(async () => {
    zoomSaveTimer = null
    if (typeof authStore.updateUserSettings !== 'function') return
    try {
      await authStore.updateUserSettings({ report_viewer_zoom: String(normalized) })
    } catch {
      // Giữ nguyên tỷ lệ đang xem nếu không thể đồng bộ lên server.
    }
  }, 400)
}

const changeZoom = (direction) => {
  persistZoomSetting(nextZoom(zoomPercent.value, direction))
}

const setViewMode = async (mode) => {
  viewMode.value = mode
  await nextTick()
  if (mode === 'continuous') scrollToPage(currentPage.value)
  else scroller.value?.scrollTo({ top: 0 })
  await nextTick()
  emitViewState()
}

const MEASURE_IFRAME_CSS = 'html, body { overflow: hidden !important; } body { box-sizing: border-box !important; margin: 0 !important; }'

const exportAsImage = async (fileBase = 'report', mode = 'all', format = 'png') => {
  if (!props.html) return false
  const isJpg = ['jpg', 'jpeg'].includes(String(format || '').toLowerCase())
  const ext = isJpg ? 'jpg' : 'png'
  const renderImage = isJpg ? toJpeg : toPng
  const width = Math.ceil(paper.value.width)
  const pageHeight = Math.ceil(paper.value.height)
  const exportPaper = { ...paper.value, width, height: pageHeight }
  const hostIframe = document.createElement('iframe')
  hostIframe.setAttribute('aria-hidden', 'true')
  hostIframe.setAttribute('scrolling', 'no')
  hostIframe.tabIndex = -1
  Object.assign(hostIframe.style, {
    position: 'fixed',
    left: '-10000px',
    top: '0',
    width: `${width}px`,
    height: `${pageHeight}px`,
    border: '0',
  })

  let outerHost = null
  try {
    await new Promise((resolve) => {
      hostIframe.addEventListener('load', resolve, { once: true })
      hostIframe.srcdoc = props.html
      document.body.appendChild(hostIframe)
    })
    const doc = hostIframe.contentDocument
    if (!doc?.body) return false
    // Chặn thanh cuộn dọc 15-17px làm hẹp bảng trong iframe ẩn trước khi đo phân trang.
    appendStyle(doc, MEASURE_IFRAME_CSS, 'data-pms-measure-style')
    await waitForAssets(doc)

    const padding = bodyPadding(doc)
    const computedBody = doc.defaultView.getComputedStyle(doc.body)
    const { pageCount: exportPages } = paginateReportDocument(doc, exportPaper, 0)
    const targetPages = Math.max(1, exportPages)
    const pageIndex = clampPage(currentPage.value, targetPages) - 1
    const captureCurrentOnly = mode === 'current' && targetPages > 1
    const captureHeight = captureCurrentOnly
      ? pageHeight
      : targetPages * pageHeight
    const pixelRatio = captureHeight * 2 > 15000 ? 1.5 : 2

    const scopeClass = `pms-img-export-${Date.now()}`
    outerHost = document.createElement('div')
    outerHost.setAttribute('aria-hidden', 'true')
    Object.assign(outerHost.style, {
      position: 'fixed',
      left: '-10000px',
      top: '0',
      width: `${width}px`,
      height: `${captureHeight}px`,
      overflow: 'hidden',
      pointerEvents: 'none',
      zIndex: '-1',
    })

    // Use Light DOM (not Shadow DOM) so html-to-image cloneNode serializes all children and scoped styles.
    const captureHost = document.createElement('div')
    Object.assign(captureHost.style, {
      position: 'static',
      width: `${width}px`,
      height: `${captureHeight}px`,
      overflow: 'hidden',
      background: '#ffffff',
      margin: '0',
      padding: '0',
      boxSizing: 'border-box',
    })

    for (const styleTag of [...doc.querySelectorAll('style:not([data-pms-measure-style])')]) {
      const clonedStyle = document.createElement('style')
      clonedStyle.textContent = scopeExportCss(styleTag.textContent, scopeClass)
      captureHost.appendChild(clonedStyle)
    }

    const exportBody = document.createElement('div')
    exportBody.className = scopeClass
    Object.assign(exportBody.style, {
      width: `${width}px`,
      minHeight: `${captureHeight}px`,
      margin: '0',
      boxSizing: 'border-box',
      background: '#ffffff',
      padding: `${padding.top}px ${padding.right}px ${padding.bottom}px ${padding.left}px`,
      fontFamily: computedBody.fontFamily || 'Roboto, Arial, sans-serif',
      fontSize: computedBody.fontSize || '12px',
      lineHeight: computedBody.lineHeight || '1.4',
      color: computedBody.color || '#000000',
    })

    const explicitPages = [...doc.querySelectorAll('.pms-report-page')]
    if (captureCurrentOnly && explicitPages.length > 1 && explicitPages[pageIndex]) {
      exportBody.appendChild(document.importNode(explicitPages[pageIndex], true))
    } else {
      for (const child of [...doc.body.childNodes]) {
        exportBody.appendChild(document.importNode(child, true))
      }
      if (captureCurrentOnly) {
        exportBody.style.marginTop = `-${pageIndex * pageHeight}px`
      }
    }

    captureHost.appendChild(exportBody)
    outerHost.appendChild(captureHost)
    document.body.appendChild(outerHost)

    await waitForImagesAndFonts(captureHost.querySelectorAll('img'), document.fonts)
    await new Promise(resolve => window.requestAnimationFrame(() => resolve()))

    const captureOptions = {
      backgroundColor: '#ffffff',
      pixelRatio,
      width,
      height: captureHeight,
      cacheBust: true,
      ...(isJpg ? { quality: 0.92 } : {}),
    }
    let dataUrl
    try {
      dataUrl = await renderImage(captureHost, captureOptions)
    } catch {
      dataUrl = await renderImage(captureHost, { ...captureOptions, skipFonts: true })
    }

    const cleanBase = String(fileBase || 'report').replace(/\.(png|jpe?g)$/i, '') || 'report'
    const suffix = captureCurrentOnly ? `_page${pageIndex + 1}` : ''
    const anchor = document.createElement('a')
    anchor.href = dataUrl
    anchor.download = `${cleanBase}${suffix}.${ext}`
    document.body.appendChild(anchor)
    anchor.click()
    anchor.remove()
    return true
  } finally {
    outerHost?.remove()
    hostIframe.remove()
  }
}

const printReport = async (pageIndex = null) => {
  if (!props.html || printing.value) return
  cleanupPrintHost()
  printing.value = true
  const host = document.createElement('iframe')
  host.setAttribute('aria-hidden', 'true')
  host.setAttribute('scrolling', 'no')
  host.tabIndex = -1
  Object.assign(host.style, {
    position: 'fixed',
    left: '-10000px',
    top: '0',
    width: `${Math.ceil(paper.value.width)}px`,
    height: `${Math.ceil(paper.value.height)}px`,
    border: '0',
  })
  activePrintHost = host
  const cleanup = () => cleanupPrintHost(host)
  try {
    await new Promise((resolve) => {
      host.addEventListener('load', resolve, { once: true })
      host.srcdoc = props.html
      document.body.appendChild(host)
    })
    if (activePrintHost !== host) return
    const doc = host.contentDocument
    if (!doc?.body) {
      cleanup()
      return
    }
    // Chặn thanh cuộn dọc trong iframe ẩn trước khi đo phân trang in.
    appendStyle(doc, MEASURE_IFRAME_CSS, 'data-pms-measure-style')
    await waitForAssets(doc)
    if (activePrintHost !== host) return
    const padding = bodyPadding(doc)
    paginateReportDocument(doc, paper.value, 0)
    doc.body.style.removeProperty('min-height')
    appendStyle(doc, printStyles(paper.value, padding, pageIndex))
    host.contentWindow.addEventListener('afterprint', () => window.setTimeout(cleanup, 0), { once: true })
    host.contentWindow.focus()
    host.contentWindow.print()
  } catch (error) {
    cleanup()
    throw error
  } finally {
    printing.value = false
  }
}

const printAll = () => printReport(null)
const printCurrentPage = () => printReport(currentPage.value - 1)

watch(() => authStore.settings?.report_viewer_zoom, (value) => {
  if (value === undefined || value === null || String(value).trim() === '') return
  if (zoomSaveTimer) return
  const normalized = normalizeZoomSetting(value)
  zoomSetting.value = normalized
  writeStoredZoom(zoomStorageKey.value, normalized)
})

watch(zoomStorageKey, () => {
  if (zoomSaveTimer) return
  zoomSetting.value = resolveInitialZoom()
})

watch(
  () => [props.tabKey, props.renderVersion],
  ([nextTabKey, nextVersion], [prevTabKey, prevVersion]) => {
    if (scrollEmitTimer) {
      window.clearTimeout(scrollEmitTimer)
      scrollEmitTimer = null
      pendingViewStateEmit = null
    }
    if (nextTabKey !== prevTabKey) {
      if (prevTabKey !== '' && prevTabKey !== undefined && prevTabKey !== null) {
        emitViewState(captureCurrentState(), prevTabKey)
      }
      const restored = normalizeViewState(props.initialState)
      viewMode.value = restored.viewMode
      currentPage.value = restored.currentPage
      pendingRestoreState = restored
      lastKnownState = restored
      // Iframe còn cao theo tab trước thì báo cáo ngắn hơn bị đo thừa trang; đưa về 1 trang để đo lại khi tải xong.
      if (props.html !== lastLoadedHtml) pageCount.value = 1
      nextTick(() => {
        if (pendingRestoreState && props.html && props.html === lastLoadedHtml && !paginating.value) {
          const stateToRestore = pendingRestoreState
          pendingRestoreState = null
          applyScrollState(stateToRestore)
        }
      })
      return
    }
    if (nextVersion !== prevVersion) {
      const resetState = { scrollTop: 0, scrollLeft: 0, currentPage: 1, viewMode: viewMode.value }
      currentPage.value = 1
      // HTML giống hệt lần trước thì iframe không tải lại: giữ số trang đã chia, nếu đặt về 1 sẽ kẹt ở 1/1.
      const sameDocument = Boolean(props.html) && props.html === lastLoadedHtml
      if (!sameDocument) pageCount.value = 1
      pendingRestoreState = sameDocument ? null : resetState
      lastKnownState = resetState
      scroller.value?.scrollTo({ top: 0, left: 0 })
      emitViewState(resetState, nextTabKey)
    }
  },
)

watch(() => props.html, () => {
  if (props.tabKey === '' && props.renderVersion === 0) {
    currentPage.value = 1
    pageCount.value = 1
    scroller.value?.scrollTo({ top: 0, left: 0 })
  }
})

watch(
  paper,
  (nextPaper, prevPaper) => {
    if (!prevPaper) return
    if (
      nextPaper.width === prevPaper.width
      && nextPaper.height === prevPaper.height
      && nextPaper.widthMm === prevPaper.widthMm
      && nextPaper.heightMm === prevPaper.heightMm
    ) return
    repaginateLoadedFrame()
  },
  { deep: true },
)

watch(
  () => [
    props.template?.margins,
    props.template?.margin_top,
    props.template?.margin_right,
    props.template?.margin_bottom,
    props.template?.margin_left,
  ],
  (nextVals, prevVals) => {
    if (!prevVals) return
    if (JSON.stringify(nextVals) === JSON.stringify(prevVals)) return
    repaginateLoadedFrame()
  },
  { deep: true },
)

watch(zoom, (nextVal, prevVal) => {
  if (isRestoringScroll || paginating.value || !prevVal || nextVal === prevVal) return
  nextTick(() => scrollToPage(currentPage.value))
})

onMounted(() => {
  if (!scroller.value) return
  resizeObserver = new ResizeObserver(([entry]) => {
    viewportSize.value = { width: entry.contentRect.width, height: entry.contentRect.height }
  })
  resizeObserver.observe(scroller.value)
})

onDeactivated(() => {
  if (scrollEmitTimer) {
    window.clearTimeout(scrollEmitTimer)
    scrollEmitTimer = null
    pendingViewStateEmit = null
  }
  deactivatedState = captureCurrentState()
  emitViewState(deactivatedState, props.tabKey)
})

onActivated(async () => {
  const stateToRestore = deactivatedState || (props.initialState ? normalizeViewState(props.initialState) : null)
  deactivatedState = null
  if (!stateToRestore) return
  await nextTick()
  await applyScrollState(stateToRestore)
})

onBeforeUnmount(() => {
  if (zoomSaveTimer) window.clearTimeout(zoomSaveTimer)
  flushPendingViewStateEmit()
  cleanupPrintHost()
  detachContentWatchers()
  resizeObserver?.disconnect()
  detachFrameListeners(frame.value?.contentDocument)
})

defineExpose({ printAll, printCurrentPage, exportAsImage, getPageCount: () => pageCount.value })
</script>

<template>
  <section class="relative flex min-h-0 min-w-0 flex-1 flex-col bg-slate-200">
    <div class="flex h-11 shrink-0 flex-wrap items-center justify-center gap-1 border-b border-slate-300 bg-white px-3 text-xs text-slate-700">
      <slot name="toolbar-left" />
      <button type="button" class="report-viewer-icon" :disabled="currentPage <= 1" title="Trang đầu" @click="goToPage(1)"><ChevronFirst class="h-4 w-4" /></button>
      <button type="button" class="report-viewer-icon" :disabled="currentPage <= 1" title="Trang trước" @click="goToPage(currentPage - 1)"><ChevronLeft class="h-4 w-4" /></button>
      <select :value="currentPage" class="h-8 w-28 rounded-lg border border-slate-200 bg-white px-2 text-xs font-normal text-[#000000D9]" title="Chọn trang" @change="goToPage($event.target.value)">
        <option v-for="page in pageOptions" :key="page" :value="page">{{ page }} / {{ pageCount }}</option>
      </select>
      <button type="button" class="report-viewer-icon" :disabled="currentPage >= pageCount" title="Trang kế tiếp" @click="goToPage(currentPage + 1)"><ChevronRight class="h-4 w-4" /></button>
      <button type="button" class="report-viewer-icon" :disabled="currentPage >= pageCount" title="Trang cuối" @click="goToPage(pageCount)"><ChevronLast class="h-4 w-4" /></button>

      <span class="mx-2 h-5 w-px bg-slate-200" />
      <button type="button" class="report-viewer-icon" :class="viewMode === 'single' ? 'report-viewer-icon-active' : ''" title="Xem từng trang" @click="setViewMode('single')"><File class="h-4 w-4" /></button>
      <button type="button" class="report-viewer-icon" :class="viewMode === 'continuous' ? 'report-viewer-icon-active' : ''" title="Xem nhiều trang" @click="setViewMode('continuous')"><Files class="h-4 w-4" /></button>

      <span class="mx-2 h-5 w-px bg-slate-200" />
      <button type="button" class="report-viewer-icon" :disabled="zoomPercent <= ZOOM_LEVELS[0]" title="Thu nhỏ" @click="changeZoom(-1)"><ZoomOut class="h-4 w-4" /></button>
      <select :value="zoomSetting" class="h-8 w-32 rounded-lg border border-slate-200 bg-white px-2 text-xs font-normal text-[#000000D9]" title="Tỷ lệ hiển thị" @change="persistZoomSetting($event.target.value)">
        <option v-for="level in zoomOptions" :key="level" :value="String(level)">{{ `${level}%` }}</option>
        <option value="width">Vừa chiều rộng</option>
        <option value="page">Vừa trang</option>
      </select>
      <button type="button" class="report-viewer-icon" :disabled="zoomPercent >= ZOOM_LEVELS[ZOOM_LEVELS.length - 1]" title="Phóng to" @click="changeZoom(1)"><ZoomIn class="h-4 w-4" /></button>

      <span class="mx-2 h-5 w-px bg-slate-200" />
      <button type="button" class="btn-pms-secondary h-8" :disabled="printing || paginating" @click="printAll"><Printer class="h-4 w-4" /> In tất cả</button>
      <button type="button" class="btn-pms-secondary h-8" :disabled="printing || paginating" @click="printCurrentPage"><Printer class="h-4 w-4" /> In trang đang xem</button>
      <slot name="toolbar-actions" />
    </div>

    <div ref="scroller" class="relative min-h-0 flex-1 overflow-auto p-6" @scroll="handleScroll">
      <div v-if="paginating" class="pointer-events-none absolute right-4 top-4 z-10 flex items-center gap-2 rounded-lg bg-white/90 px-3 py-1.5 text-xs text-slate-600 shadow">
        <LoaderCircle class="h-4 w-4 animate-spin text-sky-600" /> Đang chia trang...
      </div>
      <div ref="stage" class="relative mx-auto overflow-hidden" :style="stageStyle">
        <iframe
          ref="frame"
          :srcdoc="html"
          scrolling="no"
          title="Nội dung báo cáo"
          class="absolute left-0 top-0 block border-0 bg-transparent [filter:drop-shadow(0_1px_4px_rgba(15,23,42,0.25))]"
          :style="frameStyle"
          @load="handleFrameLoad"
        />
      </div>
    </div>
  </section>
</template>

<style scoped>
.report-viewer-icon {
  display: inline-flex;
  height: 2rem;
  width: 2rem;
  align-items: center;
  justify-content: center;
  border-radius: 0.5rem;
  border: 1px solid transparent;
  background: transparent;
  color: #334155;
  cursor: pointer;
}
.report-viewer-icon:hover:not(:disabled) {
  background: #f1f5f9;
}
.report-viewer-icon:disabled {
  cursor: default;
  opacity: 0.35;
}
.report-viewer-icon-active {
  border-color: #bae6fd;
  background: #e0f2fe;
  color: #0369a1;
}
</style>
