import { readFileSync } from 'node:fs'
import { test } from 'node:test'
import assert from 'node:assert/strict'
import { runInNewContext } from 'node:vm'

// Execute the Vue handler itself. Replace its API boundary and Vue refs with fakes.
const page = readFileSync(new URL('../../../frontend/src/pages/frontdesk/CheckoutPage.vue', import.meta.url), 'utf8')
const handler = page.match(/^const submitCheckout = async \(\) => \{[\s\S]*?^\}/m)
assert.ok(handler, 'Không tìm thấy submitCheckout trong CheckoutPage.vue')

async function submit(eligible, failed) {
  const ref = value => ({ value })
  const calls = []
  const ctx = {
    denySaleInvoiceMutation: () => false,
    selectedRoomItem: ref(null),
    selectedBooking: ref({ bookingId: 'booking' }),
    selectedCheckoutRooms: ref(['A', 'B'].map(id => ({ room: { id } }))),
    checkoutGuestSelections: ref({ A: ['a', 'inactive'], B: ['b'] }),
    activeCheckoutGuests: room => [{ id: room.id.toLowerCase() }],
    checkoutError: ref(''), checkoutUnpaidRooms: ref([]), earlyCheckoutData: ref(null),
    isGuestRestoreCheckout: ref(false), isRestoreCheckout: ref(false),
    isServiceOperationLoading: ref(false), showCheckoutModal: ref(true), checkoutPreview: ref(null),
    previewCheckoutRooms: async (booking, ids) => {
      calls.push(['preview', booking, ...ids])
      const rooms = ['A', 'B', 'C'].map(room_id => ({ room_id, eligible: eligible.includes(room_id) }))
      return { data: { data: { rooms } } }
    },
    checkoutRoom: async (id, guests) => {
      calls.push(['room', id, ...guests])
      if (id === failed) throw new Error('Lỗi trả phòng')
    },
    checkoutBooking: async () => calls.push(['master']),
    resetCheckoutSelection: () => calls.push(['reset']),
    refreshCheckoutData: async () => calls.push(['refresh']),
    uiStore: { showToast() {} },
  }
  await runInNewContext(handler[0] + '\nsubmitCheckout()', ctx)
  assert.equal(ctx.isServiceOperationLoading.value, false)
  return { calls, message: ctx.checkoutError.value, open: ctx.showCheckoutModal.value }
}

const preview = ['preview', 'booking', 'A', 'B']

test('Preview loại B, C không được chọn, chỉ trả khách đang ở của A', async () => {
  const result = await submit(['A', 'C'])
  assert.deepEqual(result.calls, [preview, ['room', 'A', 'a'], ['reset'], ['refresh']])
  assert.equal(result.open, false)
  assert.equal(result.message, '')
})

test('Không có phòng đã chọn hợp lệ thì không trả phòng nào', async () => {
  const result = await submit([])
  assert.deepEqual(result.calls, [preview])
  assert.equal(result.open, true)
  assert.match(result.message, /Không có phòng nào đủ điều kiện/)
})

test('A thành công và B lỗi khi gửi, tải lại và thông báo kết quả từng phần', async () => {
  const result = await submit(['A', 'B'], 'B')
  assert.deepEqual(result.calls, [preview, ['room', 'A', 'a'], ['room', 'B', 'b'], ['refresh']])
  assert.equal(result.open, true)
  assert.match(result.message, /Đã checkout 1 phòng.*Còn 1 phòng chưa checkout/)
})
