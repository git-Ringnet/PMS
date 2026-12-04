import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { groupProductSuggestions } from '../src/utils/hk-product-search.js'

// Dòng 551 (note 01/12): ô tìm sản phẩm ở màn Thêm DV buồng phòng
const source = readFileSync(new URL('../src/pages/housekeeping/components/PostBillHousekeepingTab.vue', import.meta.url), 'utf8')

test('row 551: suggestions are grouped by product category so same-name products are told apart', () => {
  const categories = [
    { id: 1, name: 'Nước ngọt', items: [{ id: 11, name: 'Pepsi' }] },
    { id: 2, name: 'Bia', items: [] },
    { id: 3, name: 'Minibar VIP', items: [{ id: 31, name: 'Pepsi' }, { id: 32, name: 'Sting' }] },
  ]
  assert.deepEqual(groupProductSuggestions(categories), [
    { id: 1, name: 'Nước ngọt', items: [{ id: 11, name: 'Pepsi' }] },
    { id: 3, name: 'Minibar VIP', items: [{ id: 31, name: 'Pepsi' }, { id: 32, name: 'Sting' }] },
  ])
  assert.deepEqual(groupProductSuggestions(null), [])
})

test('row 551: the search list closes when focus leaves the input or on Esc', () => {
  const input = source.match(/<input[^>]*placeholder="Tìm sản phẩm\.\.\."[\s\S]*?\/>/)?.[0] || ''
  assert.match(input, /@blur="closeProductSearch"/)
  assert.match(input, /@keydown\.esc[^=]*="closeProductSearch"/)
})

test('row 551: picking a suggestion adds the product to the bill right away', () => {
  const fn = source.match(/const selectProductSearchSuggestion = \(product\) => \{[\s\S]*?\n\}/)?.[0] || ''
  assert.match(fn, /addToCart\(product\)/)
  assert.doesNotMatch(fn, /clearProductSearch\(\)/, 'Giữ từ khóa + danh sách để chọn tiếp (note 02/12)')
  assert.match(fn, /isProductSearchOpen\.value = true/)
  assert.doesNotMatch(fn, /productSearchSelectedId\.value = product\.id/)
})

test('row 551 (02/12): clicking the already-focused search box reopens the list, group titles stand out', () => {
  const input = source.match(/<input[^>]*placeholder="Tìm sản phẩm\.\.\."[\s\S]*?\/>/)?.[0] || ''
  assert.match(input, /@click="isProductSearchOpen = true"/)
  const title = source.match(/<div[^>]*data-testid="hk-product-search-group-title"[^>]*>/)?.[0] || ''
  assert.match(title, /text-white/)
  assert.match(title, /--pms-custom-theme/)
})

test('row 551: the suggestion list renders a header per category', () => {
  assert.match(source, /v-for="group in productSearchSuggestionGroups"/)
  assert.match(source, /data-testid="hk-product-search-group"/)
})
