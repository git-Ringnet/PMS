import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { parse } from '@vue/compiler-sfc'
import { ref, computed, watch } from 'vue'

const source = readFileSync(new URL('../src/pages/housekeeping/components/CreateMenuTab.vue', import.meta.url), 'utf8')
const script = parse(source).descriptor.scriptSetup.content.replace(/^import .*$/gm, '')

function setupMenu({ windowOpen = null, importError = null, permissions = null } = {}) {
  const toasts = []
  const alerts = []
  const appendedIframes = []
  let printTriggered = false

  const fakeIframe = {
    style: {},
    setAttribute() {},
    remove() {},
    contentDocument: {
      writtenHtml: '',
      open() {},
      write(html) {
        this.writtenHtml = html
      },
      close() {},
    },
    contentWindow: {
      onafterprint: null,
      focus() {},
      print() {
        printTriggered = true
      },
    },
  }

  globalThis.window = {
    open: windowOpen,
    setTimeout(fn) {
      fn()
      return 1
    },
  }
  globalThis.document = {
    body: {
      appendChild(node) {
        appendedIframes.push(node)
      },
    },
    createElement(tag) {
      assert.equal(tag, 'iframe')
      return fakeIframe
    },
  }

  const bindings = {
    ref,
    computed,
    watch,
    onMounted: () => {},
    onUnmounted: () => {},
    storageImageUrl: (value) => value || null,
    useUiStore: () => ({
      showToast: (...args) => toasts.push(args),
      alert: (opts) => alerts.push(opts),
    }),
    useAuthStore: () => permissions === null
      ? {}
      : { isSuperAdmin: false, hasPermission: (code) => permissions.includes(code) },
    http: {
      get: async () => ({ data: [] }),
      post: async () => {
        if (importError) throw importError
        return { data: { message: 'Imported successfully' } }
      },
    },
    fetchHousekeepingOutlets: async () => ({ data: [{ code: 'MB', name: 'Minibar', is_active: true }] }),
  }

  const exposed = new Function(
    ...Object.keys(bindings),
    `${script}\nreturn { units, groups, housekeepingOutlets, activeTab, newProduct, printMenu, buildPrintMenuHtml, handleFileUpload, editProduct, updateGroupName, setEditing, saveProduct }`
  )(...Object.values(bindings))

  return {
    ...exposed,
    toasts,
    alerts,
    appendedIframes,
    getPrintTriggered: () => printTriggered,
    fakeIframe,
  }
}

test('R126: printMenu falls back to hidden iframe and prints formatted menu when popups are blocked', () => {
  const ctx = setupMenu({ windowOpen: () => null })
  ctx.housekeepingOutlets.value = [{ code: 'MB', name: 'Minibar', is_active: true }]
  ctx.activeTab.value = 'MB'
  ctx.units.value = [{ code: '005', name: 'Chai' }]
  ctx.groups.value = [
    {
      id: 1,
      name: 'Nước ngọt',
      outlet: 'MB',
      products: [
        {
          id: 10,
          name: 'Coca Cola',
          product_code: 'MB-010',
          currency: '005',
          priceNum: 25000,
          isActive: true,
          trackStock: true,
          tab: 'MB',
        },
      ],
    },
  ]

  ctx.printMenu()

  assert.equal(ctx.appendedIframes.length, 1)
  assert.equal(ctx.getPrintTriggered(), true)
  const html = ctx.fakeIframe.contentDocument.writtenHtml
  assert.match(html, /Coca Cola/)
  assert.match(html, /MB-010/)
  assert.match(html, /25,000/)
  assert.match(html, /Chai/)
  assert.equal(ctx.toasts.length, 0)
})

test('R124: handleFileUpload shows detailed row validation errors in alert and toast on 422', async () => {
  const ctx = setupMenu({
    importError: {
      response: {
        data: {
          message: 'Dữ liệu Excel không hợp lệ.',
          errors: [
            { row: 2, message: 'Mã sản phẩm MB-001 đã tồn tại.' },
            { row: 3, message: 'Mã đơn vị tính SAI không tồn tại.' },
          ],
        },
      },
    },
  })

  await ctx.handleFileUpload({ target: { files: [{ name: 'bad.xlsx' }] } })

  assert.equal(ctx.alerts.length, 1)
  assert.equal(ctx.alerts[0].title, 'Dữ liệu Excel không hợp lệ.')
  assert.match(ctx.alerts[0].message, /Dòng 2: Mã sản phẩm MB-001 đã tồn tại\./)
  assert.match(ctx.alerts[0].message, /Dòng 3: Mã đơn vị tính SAI không tồn tại\./)
  const errorToast = ctx.toasts.find((t) => t[1] === 'error')
  assert.ok(errorToast)
  assert.match(errorToast[0], /Dòng 2:/)
})

test('R117: editProduct normalizes unit code case-insensitively and clears unmatched legacy VND currency', () => {
  const ctx = setupMenu()
  ctx.units.value = [{ code: '005', name: 'Chai' }]

  ctx.editProduct({
    id: 1,
    name: 'Nước suối',
    product_category_id: 2,
    price: 20000,
    priceNum: 20000,
    original_amount: 20000,
    currency: 'chai',
    isActive: true,
    open_key: true,
    trackStock: false,
    flexiblePrice: false,
  })
  assert.equal(ctx.newProduct.value.currency, '005')

  ctx.editProduct({
    id: 2,
    name: 'Sản phẩm cũ',
    product_category_id: 2,
    price: 20000,
    priceNum: 20000,
    original_amount: 20000,
    currency: 'VNĐ',
    isActive: true,
    open_key: true,
    trackStock: false,
    flexiblePrice: false,
  })
  assert.equal(ctx.newProduct.value.currency, '')
})

test('R603: setEditing and saveProduct enforce split edit vs create permissions', async () => {
  const creatorOnly = setupMenu({ permissions: ['hk.create_menu.view', 'hk.create_menu.create'] })
  creatorOnly.groups.value = [{ id: 1, name: 'Nước ngọt', isEditing: false, products: [] }]
  creatorOnly.setEditing(1)
  assert.equal(creatorOnly.groups.value[0].isEditing, false)
  assert.ok(creatorOnly.toasts.some((t) => String(t[0]).includes('Sửa nhóm sản phẩm')))

  creatorOnly.newProduct.value = { id: 99, name: 'Coca', groupId: 1, currency: '005', price: 20000 }
  await creatorOnly.saveProduct()
  assert.ok(creatorOnly.toasts.some((t) => String(t[0]).includes('Sửa sản phẩm')))

  const editorOnly = setupMenu({ permissions: ['hk.create_menu.view', 'hk.create_menu.edit'] })
  editorOnly.groups.value = [{ id: 1, name: 'Nước ngọt', isEditing: false, products: [] }]
  editorOnly.setEditing(1)
  assert.equal(editorOnly.groups.value[0].isEditing, true)

  editorOnly.newProduct.value = { id: null, name: 'Mới', groupId: 1, currency: '005', price: 20000 }
  await editorOnly.saveProduct()
  assert.ok(editorOnly.toasts.some((t) => String(t[0]).includes('Tạo sản phẩm')))
})
