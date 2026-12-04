import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { hkInvoiceDetailRows } from '../src/utils/hk-invoice-detail.js'

// Dòng 550 (note 01/12): Tìm kiếm hóa đơn buồng phòng › Chi tiết hóa đơn
const source = readFileSync(new URL('../src/pages/housekeeping/components/SearchInvoiceTab.vue', import.meta.url), 'utf8')

test('row 550: unit price is the product sale price after tax, not the pre-tax rate', () => {
  const [row] = hkInvoiceDetailRows([{
    DescriptionServive: 'Sprite', Quantity: 1, OriginalRate: 173160.17, product_unit_price: 200000,
    DiscountAmount: 0, Amount: 200000,
  }])
  assert.equal(row.rate, 200000)
  assert.equal(row.discountAmount, 0)
  assert.equal(row.amount, 200000)
})

test('row 550: a 100% discounted line keeps the product price, shows the discount and amount = price x qty - discount', () => {
  const [row] = hkInvoiceDetailRows([{
    DescriptionServive: 'Pepsi', Quantity: 3, OriginalRate: 0, product_unit_price: 150000,
    Discount: 100, DiscountAmount: 450000, Amount: 0,
  }])
  assert.equal(row.rate, 150000)
  assert.equal(row.discount, 100)
  assert.equal(row.discountAmount, 450000)
  assert.equal(row.amount, 0)
})

test('row 550: a free bill without a stored discount shows the whole line as discount', () => {
  const [row] = hkInvoiceDetailRows([{
    DescriptionServive: 'Coca Cola', Quantity: 2, product_original_price: 20000, DiscountAmount: 0, Amount: 0,
  }], { isFree: true })
  assert.equal(row.rate, 20000)
  assert.equal(row.discountAmount, 40000)
  assert.equal(row.amount, 0)
})

test('row 550: surcharge is added to the amount', () => {
  const [row] = hkInvoiceDetailRows([{
    DescriptionServive: 'Áo vest', Quantity: 1, product_unit_price: 15000, Increase: 10, IncreaseAmount: 1500, Amount: 16500,
  }])
  assert.equal(row.amount, 16500)
})

test('row 550: the detail panel is wider and drops the service charge / special tax / VAT columns', () => {
  const drawer = source.slice(source.indexOf('<!-- Drawer Chi Tiết Hóa Đơn -->'), source.indexOf('<!-- Drawer Chi Tiết Hóa Đơn -->') + 6000)
  assert.doesNotMatch(drawer, /max-w-\[560px\]/)
  assert.doesNotMatch(drawer, />Phí DV</)
  assert.doesNotMatch(drawer, />Thuế ĐB</)
  assert.doesNotMatch(drawer, />VAT</)
  assert.match(source, /hkInvoiceDetailRows\(/)
})
