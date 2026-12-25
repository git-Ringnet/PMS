// Mounted in an isolated, loopback-only Vite fixture by report-uat-browser.py.
import { createApp, h, ref } from 'vue'
import { createPinia } from 'pinia'
import '../src/style.css'
import http from '../src/services/http'
import Menu from '../src/components/ReportHeaderMenuTree.vue'
import BookingPrint from '../src/pages/reservation/components/BookingPrintPreviewModal.vue'
import { paginateReportDocument } from '../src/pages/reports/components/reportPagination'
import ReportViewer from '../src/pages/reports/components/ReportViewer.vue'

const printData = ref(null)
const pending = []
const states = []
const tab = ref('')
const menuLeft = ref(0)
const items = [{
  type: 'group',
  name: 'BÁO CÁO TÌNH HÌNH BÁN PHÒNG',
  children: Array.from({ length: 28 }, (_, i) => ({
    type: 'report', code: 'test' + i, name: 'BÁO CÁO CHI TIẾT CÔNG SUẤT CÔNG TY ' + i,
  })),
}]
http.post = (url, payload) => new Promise((resolve, reject) => pending.push({ url, payload, resolve, reject }))
const app = createApp({
  setup() {
    return () => h('div', [
      h('div', { style: { position: 'absolute', left: menuLeft.value + 'px', top: '20px' } }, [h(Menu, { items })]),
      printData.value && h(BookingPrint, { isOpen: true, printData: printData.value }),
      tab.value && h(ReportViewer, {
        tabKey: tab.value,
        html: '<body>' + '<p style="height:60px">TEST</p>'.repeat(60) + '</body>',
        style: { height: '500px' },
        'onUpdate:viewState': state => states.push(state),
      }),
    ])
  },
})
app.use(createPinia())
app.mount('#app')
window.uat = {
  pending, states, tab, menuLeft,
  booking(code) { printData.value = { booking: { booking_code: code }, services: [], rooms: [] } },
  chart(marked, priorHeight) {
    const frame = document.createElement('iframe')
    document.body.appendChild(frame)
    const doc = frame.contentDocument
    doc.body.style.cssText = 'padding:10px;margin:0;'
    doc.body.innerHTML = '<div style="height:' + priorHeight + 'px">Test</div><div class="tr-chart" data-pms-keep-together="1" style="height:70px">Chart</div>'
    const chart = doc.querySelector('.tr-chart')
    if (marked) chart.setAttribute('data-pms-page-before', '1')
    const result = [0, 1].map(() => {
      paginateReportDocument(doc, { width: 500, height: 400 }, 16)
      return chart.getBoundingClientRect().top
    })
    frame.remove()
    return result
  },
}
