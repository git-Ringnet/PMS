"""Run from frontend with Python Playwright + Chromium; uses only synthetic data."""
import os
import subprocess
import tempfile
import unittest
from pathlib import Path
from playwright.sync_api import sync_playwright

SERVER = """
import { createServer } from 'vite'
const server = await createServer({
  cacheDir: process.env.PMS_TEST_VITE_CACHE,
  server: { host: '127.0.0.1', port: 0, hmr: false },
})
await server.listen()
console.log('READY:' + server.resolvedUrls.local[0])
process.stdin.on('data', async () => { await server.close(); process.exit(0) })
"""


class ReportBrowser(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cache = tempfile.TemporaryDirectory()
        cls.addClassCleanup(cache.cleanup)
        server = subprocess.Popen(
            ['node', '--input-type=module', '-e', SERVER],
            cwd=Path(__file__).resolve().parents[1],
            env={**os.environ, 'PMS_TEST_VITE_CACHE': cache.name},
            stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True,
            creationflags=getattr(subprocess, 'CREATE_NO_WINDOW', 0),
        )
        cls.addClassCleanup(server.communicate, 'stop\n', timeout=20)
        cls.origin = next(line.strip()[6:] for line in server.stdout if line.startswith('READY:'))
        cls.pw = sync_playwright().start()
        cls.addClassCleanup(cls.pw.stop)
        cls.browser = cls.pw.chromium.launch(executable_path=os.environ.get('PMS_TEST_CHROMIUM'))
        cls.addClassCleanup(cls.browser.close)

    def setUp(self):
        page = self.page = self.browser.new_page(viewport={'width': 1100, 'height': 650})
        self.addCleanup(page.close)
        page.set_default_timeout(12000)
        def intercept(route):
            url = route.request.url
            if url == self.origin:
                return route.fulfill(content_type='text/html', body='<div id="app"></div>'
                                     '<script type="module" src="/tests/report-uat-572-581-586-595.js"></script>')
            if not url.startswith(self.origin) or url.startswith(self.origin + 'api/'):
                return route.abort()
            return route.continue_()
        page.route('**/*', intercept)
        page.on('pageerror', lambda e: print(e))
        page.goto(self.origin)
        page.wait_for_function('!!window.uat')

    def test_572_selected_template_is_never_replaced_by_stale_booking(self):
        p = self.page
        p.evaluate("uat.booking('T1')")
        p.wait_for_function('uat.pending.length === 1')
        button = p.locator('button[title^="In ra máy in"]')
        self.assertTrue(button.is_disabled())
        self.assertTrue(p.get_by_test_id('print-export-xlsx').is_disabled())
        self.assertEqual(p.locator('.template-confirmation-vn').count(), 0)
        p.evaluate("uat.pending[0].resolve({data:{html:'<p>T1</p>', template:{name:'Sample'}}})")
        p.wait_for_function("document.querySelector('iframe')?.contentDocument.body.innerText === 'T1'")
        p.wait_for_function("!document.querySelector('button[title^=\"In ra máy in\"]').disabled")
        p.evaluate("uat.booking('T2')")
        p.wait_for_function('uat.pending.length === 2')
        self.assertTrue(button.is_disabled())
        self.assertEqual(p.locator('iframe').count(), 0)
        p.evaluate("uat.booking('T3')")
        p.wait_for_function('uat.pending.length === 3')
        p.evaluate("uat.pending[2].resolve({data:{html:'<p>T3</p>', template:{name:'Sample'}}})")
        p.evaluate("uat.pending[1].resolve({data:{html:'<p>T2</p>'}})")
        p.wait_for_function("document.querySelector('iframe')?.contentDocument.body.innerText === 'T3'")

    def test_572_only_unassigned_template_allows_fallback(self):
        p = self.page
        p.evaluate("uat.booking('Test')")
        p.wait_for_function('uat.pending.length === 1')
        p.evaluate("uat.pending[0].reject({response:{status:500}})")
        self.assertEqual(p.locator('.template-confirmation-vn').count(), 0)
        self.assertTrue(p.get_by_test_id('print-export-pdf').is_disabled())
        p.evaluate("uat.booking('Empty')")
        p.wait_for_function('uat.pending.length === 2')
        p.evaluate("uat.pending[1].reject({response:{status:422, data:{errors:{template_id:['missing']}}}})")
        p.locator('.template-confirmation-vn').wait_for()
        self.assertTrue(p.get_by_test_id('print-export-pdf').is_enabled())
        p.evaluate("uat.booking('BadData')")
        p.wait_for_function('uat.pending.length === 3')
        p.evaluate("uat.pending[2].reject({response:{status:422, data:{errors:{data:['invalid']}}}})")
        p.wait_for_function("document.body.innerText.includes('Không thể tải mẫu in đã chọn')")
        self.assertEqual(p.locator('.template-confirmation-vn').count(), 0)
        self.assertTrue(p.get_by_test_id('print-export-pdf').is_disabled())

    def test_586_long_submenu_stays_in_view_on_both_sides(self):
        p = self.page
        for left in [5, 845]:
            p.mouse.move(1, 620)
            p.evaluate('x => uat.menuLeft.value = x', left)
            p.locator('.pms-report-root button').first.hover()
            sub = p.locator('.pms-report-submenu')
            sub.wait_for()
            box = sub.bounding_box()
            self.assertGreaterEqual(box['x'], 0)
            self.assertLessEqual(box['x'] + box['width'], 1100)
            self.assertLessEqual(box['y'] + box['height'], 650)
            self.assertLessEqual(sub.locator('button span').first.bounding_box()['height'], 19)
            self.assertTrue(sub.evaluate('el => el.scrollHeight > el.clientHeight'))

    def test_595_only_marked_chart_starts_new_page(self):
        for marked, height, target in [(False, 80, 90), (True, 80, 426), (True, 0, 10), (True, 330, 426)]:
            self.assertEqual(self.page.evaluate('([m,h]) => uat.chart(m,h)', [marked, height]), [target] * 2)

    def test_581_flushing_pending_view_state_when_viewer_closes(self):
        p = self.page
        p.evaluate("uat.tab.value='A'")
        p.wait_for_function("document.querySelector('select[title=\"Chọn trang\"]')?.options.length > 1")
        p.wait_for_function("!document.querySelector('button[title=\"Trang cuối\"]').disabled")
        p.evaluate("""() => {
            const scroller = document.querySelector('iframe').parentElement.parentElement
            scroller.scrollTop = 312
            scroller.dispatchEvent(new Event('scroll'))
            uat.tab.value = ''
        }""")
        self.assertTrue(p.evaluate("uat.states.some(s=>s.tabKey==='A' && s.scrollTop===312)"))


if __name__ == '__main__':
    unittest.main(verbosity=2)
