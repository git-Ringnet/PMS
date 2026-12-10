<script setup>
// Task 580 (07/12): thêm nhanh người đặt phòng (bảng bookers) ngay trên màn hình đăng ký.
// Lưu xong trả người đặt vừa tạo qua sự kiện "saved" để màn đăng ký tự chọn và điền thông tin liên hệ.
import { ref, watch, nextTick, onBeforeUnmount } from 'vue'
import { useUiStore } from '@/stores/ui-store'
import { createBooker, updateBooker } from '@/services/company-service'
import { emptyBookerForm, bookerPayload, bookerToForm } from '@/utils/booker-contact'

const props = defineProps({
  show: { type: Boolean, default: false },
  // Người đặt đang chọn: có -> hộp ở chế độ sửa thông tin người này.
  booker: { type: Object, default: null },
})
const emit = defineEmits(['close', 'saved'])

const uiStore = useUiStore()
const form = ref(emptyBookerForm())
const saving = ref(false)
const nameInput = ref(null)

function onKeydown(event) {
  if (event.key !== 'Escape') return
  // Chỉ đóng hộp thêm người đặt, không để Esc đóng luôn form đăng ký phía sau.
  event.stopImmediatePropagation()
  event.preventDefault()
  emit('close')
}

watch(() => props.show, (open) => {
  if (open) {
    form.value = props.booker ? bookerToForm(props.booker) : emptyBookerForm()
    window.addEventListener('keydown', onKeydown, true)
    nextTick(() => nameInput.value?.focus())
  } else {
    window.removeEventListener('keydown', onKeydown, true)
  }
}, { immediate: true })
onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown, true))

async function save() {
  const payload = bookerPayload(form.value)
  if (!payload.name) {
    uiStore.showToast('Vui lòng nhập tên người đặt phòng', 'warning')
    return
  }
  saving.value = true
  try {
    const res = props.booker?.id != null
      ? await updateBooker(props.booker.id, payload)
      : await createBooker(payload)
    const booker = res.data?.data || res.data
    uiStore.showToast(props.booker?.id != null ? 'Cập nhật người đặt phòng thành công!' : 'Thêm người đặt phòng thành công!', 'success')
    emit('saved', booker)
  } catch (err) {
    console.error(err)
    uiStore.showToast(err.response?.data?.message || 'Có lỗi xảy ra', 'error')
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <Teleport to="body">
    <div v-if="show" class="fixed inset-0 z-[10010] flex items-center justify-center bg-black/40" data-testid="booker-quick-add">
      <div class="bg-white rounded-xl w-full max-w-md shadow-2xl overflow-hidden border border-slate-100">
        <div :style="{ background: 'var(--pms-custom-theme, #006bdb)' }" class="px-5 py-3 flex items-center justify-between text-white select-none">
          <h2 class="text-xs font-semibold tracking-wide">{{ booker ? 'Thông Tin Người Đặt Phòng' : 'Thêm Người Đặt Phòng' }}</h2>
          <button @click="emit('close')" type="button" title="Đóng (Esc)" class="text-white/80 hover:text-white bg-transparent border-none cursor-pointer text-lg font-light leading-none">✕</button>
        </div>

        <div class="p-5 flex flex-col gap-3 text-xs">
          <div class="flex flex-col gap-1">
            <span class="font-semibold text-[#000000D9]">Tên<span class="text-red-500">*</span></span>
            <div class="relative">
              <input ref="nameInput" v-model="form.name" required aria-required="true" type="text" placeholder="Nhập tên người đặt phòng..."
                class="input-required w-full h-8 rounded-lg px-2 pr-8 text-xs font-normal" @keydown.enter.prevent="save" />
              <button v-if="form.name" @click.stop="form.name = ''" type="button" class="clear-btn" title="Xóa">✕</button>
            </div>
          </div>
          <div class="grid grid-cols-2 gap-4">
            <div class="flex flex-col gap-1">
              <span class="font-semibold text-[#000000D9]">Email</span>
              <div class="relative">
                <input v-model="form.email" type="email" placeholder="email@example.com"
                  class="w-full h-8 rounded-lg border border-slate-200 px-2 pr-8 text-xs font-normal focus:border-sky-500 focus:outline-none" />
                <button v-if="form.email" @click.stop="form.email = ''" type="button" class="clear-btn" title="Xóa">✕</button>
              </div>
            </div>
            <div class="flex flex-col gap-1">
              <span class="font-semibold text-[#000000D9]">Số Điện Thoại</span>
              <div class="relative">
                <input v-model="form.phone" type="text" placeholder="0xxx xxx xxx"
                  class="w-full h-8 rounded-lg border border-slate-200 px-2 pr-8 text-xs font-normal focus:border-sky-500 focus:outline-none" />
                <button v-if="form.phone" @click.stop="form.phone = ''" type="button" class="clear-btn" title="Xóa">✕</button>
              </div>
            </div>
          </div>
          <div class="flex flex-col gap-1">
            <span class="font-semibold text-[#000000D9]">Địa Chỉ</span>
            <div class="relative">
              <textarea v-model="form.address" rows="2" placeholder="Nhập địa chỉ..."
                class="w-full border border-slate-200 rounded-lg p-2 pr-8 text-xs font-normal focus:border-sky-500 focus:outline-none resize-none"></textarea>
              <button v-if="form.address" @click.stop="form.address = ''" type="button" class="clear-btn clear-btn-top" title="Xóa">✕</button>
            </div>
          </div>
          <div class="flex flex-col gap-1">
            <span class="font-semibold text-[#000000D9]">Ghi Chú</span>
            <div class="relative">
              <textarea v-model="form.notes" rows="2" placeholder="Ghi chú..."
                class="w-full border border-slate-200 rounded-lg p-2 pr-8 text-xs font-normal focus:border-sky-500 focus:outline-none resize-none"></textarea>
              <button v-if="form.notes" @click.stop="form.notes = ''" type="button" class="clear-btn clear-btn-top" title="Xóa">✕</button>
            </div>
          </div>
        </div>

        <div class="bg-slate-50 px-5 py-3 flex items-center justify-end gap-2 border-t border-slate-100">
          <button @click="save" :disabled="saving" type="button" class="btn-pms-primary">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4" />
            </svg>
            Lưu
          </button>
        </div>
      </div>
    </div>
  </Teleport>
</template>

<style scoped>
.clear-btn {
  position: absolute;
  right: 0.5rem;
  top: 50%;
  z-index: 10;
  transform: translateY(-50%);
  border: 0;
  background: transparent;
  color: #94a3b8;
  cursor: pointer;
  font-size: 12px;
}
.clear-btn:hover { color: #475569; }
.clear-btn-top { top: 0.625rem; transform: none; }
</style>
