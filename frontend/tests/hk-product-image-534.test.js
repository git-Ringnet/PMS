import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

import { productDisplayImage, outletImage } from '../src/utils/hk-product-image.js'

const read = (path) => readFileSync(new URL(path, import.meta.url), 'utf8')

test('Dòng 534: sản phẩm có ảnh riêng dùng ảnh của sản phẩm', () => {
  assert.equal(productDisplayImage({ image: 'products/coca.png' }, { image: 'outlets/mb.png' }), '/storage/products/coca.png')
})

test('Dòng 534: sản phẩm chưa có ảnh dùng ảnh outlet (giống màn Tạo menu)', () => {
  assert.equal(productDisplayImage({ image: null }, { image: 'outlets/mb.png' }), '/storage/outlets/mb.png')
  assert.equal(productDisplayImage({ image: '' }, { image_url: 'http://x/storage/outlets/mb.png' }), '/storage/outlets/mb.png')
})

test('Dòng 534: không có ảnh nào thì trả null để hiện icon mặc định', () => {
  assert.equal(productDisplayImage({ image: null }, { image: null }), null)
  assert.equal(productDisplayImage({}, null), null)
})

test('Dòng 534: ảnh outlet cho thanh outlet', () => {
  assert.equal(outletImage({ image: 'outlets/mb.png' }), '/storage/outlets/mb.png')
  assert.equal(outletImage({}), null)
})

test('Dòng 534: Tạo menu hiển thị ảnh tab outlet và fallback icon khi ảnh lỗi 404', () => {
  const sfc = read('../src/pages/housekeeping/components/CreateMenuTab.vue')
  assert.match(sfc, /create-menu-outlet-image-/)
  assert.match(sfc, /brokenOutletTabImages\[outlet\.code\] = true/)
  assert.match(sfc, /v-if="getProductImage\(product\) && !brokenProductImages\[product\.id\]"/)
  assert.match(sfc, /@error="brokenProductImages\[product\.id\] = true"/)
  assert.doesNotMatch(sfc, /\$event\.target\.style\.display = 'none'/)
})

test('Dòng 534: Định nghĩa menu buồng phòng fallback khi ảnh lỗi và khóa nút theo quyền', () => {
  const sfc = read('../src/pages/config/components/HousekeepingMenuDefinition.vue')
  assert.match(sfc, /brokenTableImages\[item\.id\] = true/)
  assert.match(sfc, /brokenFormImage = true/)
  assert.match(sfc, /v-feature="\['config\.housekeeping\.create', 'Thêm định nghĩa buồng phòng'\]"/)
  assert.match(sfc, /v-feature="\[editing \? 'config\.housekeeping\.edit' : 'config\.housekeeping\.create'/)
})

test('Dòng 534: Thêm DV buồng phòng reset trạng thái ảnh lỗi khi tải lại danh sách', () => {
  const sfc = read('../src/pages/housekeeping/components/PostBillHousekeepingTab.vue')
  assert.match(sfc, /if \(typeof brokenImages !== 'undefined'\) brokenImages\.value = \{\}/)
  assert.match(sfc, /if \(typeof brokenOutletImages !== 'undefined'\) Object\.keys\(brokenOutletImages\)\.forEach/)
})
