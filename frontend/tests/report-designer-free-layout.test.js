import test from 'node:test'
import assert from 'node:assert/strict'
import {
  clampFrame, compileFreeBlock, findFreeSpot, framesOverlap, freeHeight, freeImageHeight, layoutFreeGrid, snapFrame
} from '../src/utils/report-designer-free-layout.js'

const item = (id, x, y, w, h, extra = {}) => ({ id, type: 'text', content: id, style: {}, frame: { x, y, w, h }, ...extra })
const block = (items, height = 80) => ({ type: 'free', height, columns: [{ blocks: items }] })

/** Dựng lại vị trí từng phần từ lưới bảng, đồng thời kiểm tra lưới kín, không ô nào chồng nhau. */
const positions = grid => {
  const edges = grid.widths.reduce((all, width) => [...all, all[all.length - 1] + width], [0])
  const used = grid.rows.map(() => grid.widths.map(() => false))
  const found = {}
  let y = 0
  grid.rows.forEach((row, r) => {
    let c = 0
    row.cells.forEach(cell => {
      while (used[r][c]) c += 1
      for (let i = r; i < r + cell.rowspan; i += 1) for (let j = c; j < c + cell.colspan; j += 1) {
        assert.equal(used[i][j], false, 'ô chồng nhau')
        used[i][j] = true
      }
      if (cell.item) found[cell.item.id] = { x: edges[c], y: y + cell.offset, w: edges[c + cell.colspan] - edges[c] }
      c += cell.colspan
    })
    y += row.height
  })
  assert.ok(used.flat().every(Boolean), 'lưới bị hở')
  return found
}

test('lưới in giữ đúng vị trí từng phần', () => {
  const items = [item('logo', 0, 5, 20, 60), item('ten', 30, 0, 70, 18), item('dc', 30, 22, 40, 16), item('ngay', 75, 24, 25, 16), item('ke', 0, 70, 100, 6)]
  const found = positions(layoutFreeGrid(items, 90))
  items.forEach(({ id, frame }) => {
    assert.ok(Math.abs(found[id].x - frame.x) < 0.1 && Math.abs(found[id].w - frame.w) < 0.1, id)
    assert.equal(found[id].y, frame.y, id)
  })
})

test('bố trí ngẫu nhiên: lưới luôn kín, đủ phần, đúng chỗ', () => {
  let seed = 7
  const random = max => { seed = (seed * 1103515245 + 12345) % 2147483648; return seed % max }
  for (let round = 0; round < 300; round += 1) {
    const items = []
    for (let i = 0; i < 1 + random(9); i += 1) {
      const frame = findFreeSpot({ x: random(80), y: random(150), w: 5 + random(50), h: 5 + random(50) }, items.map(entry => entry.frame))
      items.push({ id: `i${i}`, type: 'text', style: {}, frame })
    }
    const grid = layoutFreeGrid(items, 100)
    const found = positions(grid)
    items.forEach(({ id, frame }) => assert.ok(Math.abs(found[id].x - frame.x) < 0.2 && found[id].y === frame.y, `${round} ${id}`))
    assert.equal(grid.rows.reduce((sum, row) => sum + row.height, 0), freeHeight(block(items, 100)))
  }
})

test('các phần lệch nhau chút ít vẫn chung một hàng bảng', () => {
  assert.equal(layoutFreeGrid([item('a', 0, 0, 40, 20), item('b', 50, 3, 40, 20)], 30).rows.length, 1)
})

test('phần bị đè tự xuống dưới, không mất nội dung', () => {
  const found = positions(layoutFreeGrid([item('a', 0, 0, 50, 20), item('b', 10, 5, 50, 20)], 20))
  assert.equal(found.b.y, 20)
})

test('khung vị trí: không ra ngoài trang; chạm mép không tính là đè', () => {
  assert.deepEqual(clampFrame({ x: 90, y: -5, w: 30, h: 1 }), { x: 70, y: 0, w: 30, h: 4 })
  assert.equal(framesOverlap({ x: 0, y: 0, w: 50, h: 10 }, { x: 50, y: 0, w: 50, h: 10 }), false)
  assert.equal(framesOverlap({ x: 0, y: 0, w: 51, h: 10 }, { x: 50, y: 0, w: 50, h: 10 }), true)
})

test('hít vào mép phần khác', () => {
  const { frame, guides } = snapFrame({ x: 20.4, y: 32, w: 10, h: 10 }, [{ x: 20, y: 0, w: 30, h: 30 }], { height: 80 })
  assert.equal(frame.x, 20)
  assert.equal(frame.y, 30)
  assert.deepEqual(guides, { x: 20, y: 30 })
})

test('HTML in: đường kẻ thành viền ô, phần ẩn không in, không dùng vị trí tuyệt đối', () => {
  const html = compileFreeBlock(block([
    item('a', 0, 0, 40, 20), item('an', 50, 0, 40, 20, { visible: false }),
    item('ke', 0, 30, 100, 6, { type: 'divider', content: '<hr style="border: 0; border-top: 2px solid #111;">' }),
  ]), entry => `[${entry.id}]`)
  assert.match(html, /\[a\]/)
  assert.doesNotMatch(html, /\[an\]|absolute/)
  assert.match(html, /border-top: 2px solid #111/)
})

test('ảnh có khoảng đệm: chiều cao ảnh trừ phần đệm, không làm khung cao thêm', () => {
  assert.equal(freeImageHeight({ style: { paddingTop: '4px', paddingBottom: '4px' } }, 69), 61)
  assert.equal(freeImageHeight({}, 40), 40)
})
