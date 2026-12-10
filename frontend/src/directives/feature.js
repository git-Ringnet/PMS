import { shallowRef, watchEffect } from 'vue'
import { useAuthStore } from '@/stores/auth-store'
import { lockMessage, featureAllowed } from '@/utils/screen-features'

// Phân quyền màn hình 08/12: v-feature="'fo.room_map.quick_checkin'" (hoặc mã quyền thường, vd 'config.rooms.create').
// Không có quyền: nút vẫn hiện nhưng tô xám, không bấm được, rê chuột thấy "Bạn không có quyền: <chức năng>".
// Có thể truyền tên chức năng hiển thị: v-feature="['config.rooms.create', 'Thêm phòng']". Giá trị null = không xét quyền.
// v-feature.row: dòng bấm để mở Sửa -> không tô xám cả dòng, chỉ chặn bấm trên dòng (nút con trong dòng xét quyền riêng).
// 09/12: theo dõi quyền của người dùng -> admin đổi phân quyền, quyền được nạp lại thì nút đổi xám / sáng ngay.
export const FEATURE_LOCKED_CLASS = 'pms-feature-locked'
export const FEATURE_ROW_LOCKED_CLASS = 'pms-feature-row-locked'
const FORM_TAGS = ['BUTTON', 'INPUT', 'SELECT', 'TEXTAREA']

function parse(value) {
  return Array.isArray(value) ? { code: value[0], label: value[1] } : { code: value, label: '' }
}

/** Giá trị disabled do màn hình đặt trên nút (không tính phần khóa theo quyền). */
function ownDisabled(vnode) {
  const props = vnode?.props || {}
  return 'disabled' in props && props.disabled !== false && props.disabled !== null && props.disabled !== undefined
}

function apply(el, binding) {
  const { code, label } = parse(binding.value)
  const allowed = featureAllowed(useAuthStore(), code)
  el.__featureAllowed = allowed
  el.dataset.feature = code || ''
  el.classList.toggle(binding.modifiers.row ? FEATURE_ROW_LOCKED_CLASS : FEATURE_LOCKED_CLASS, !allowed)
  if (!allowed) {
    if (el.__featureTitle === undefined) el.__featureTitle = el.getAttribute('title')
    el.setAttribute('title', lockMessage(code, label))
    el.setAttribute('aria-disabled', 'true')
    if (FORM_TAGS.includes(el.tagName)) {
      el.__featureDisabled = true
      el.disabled = true
    }
  } else if (el.__featureTitle !== undefined) {
    if (el.__featureTitle === null) el.removeAttribute('title')
    else el.setAttribute('title', el.__featureTitle)
    el.removeAttribute('aria-disabled')
    el.__featureTitle = undefined
    if (el.__featureDisabled) {
      // Trả lại trạng thái :disabled do màn hình đặt (vd đang lưu, chưa chọn phòng)
      el.disabled = Boolean(el.__featureOwnDisabled)
      el.__featureDisabled = false
    }
  }
}

export const featureDirective = {
  mounted(el, binding, vnode) {
    el.__featureOwnDisabled = ownDisabled(vnode)
    el.__featureBlock = (event) => {
      // Bấm vào nút con có quyền riêng (v-feature khác) thì để nút con tự xét.
      const owner = event.target?.closest?.('[data-feature]')
      if (binding.modifiers.row && owner && owner !== el) return
      if (el.__featureAllowed === false) {
        event.stopImmediatePropagation()
        event.preventDefault()
      }
    }
    el.addEventListener('click', el.__featureBlock, true)
    el.addEventListener('mouseenter', el.__featureBlock, true)
    el.__featureBinding = shallowRef(binding)
    el.__featureStop = watchEffect(() => apply(el, el.__featureBinding.value))
  },
  updated(el, binding, vnode) {
    el.__featureOwnDisabled = ownDisabled(vnode)
    el.__featureBinding.value = binding
    apply(el, binding)
  },
  unmounted(el) {
    el.removeEventListener('click', el.__featureBlock, true)
    el.removeEventListener('mouseenter', el.__featureBlock, true)
    el.__featureStop?.()
  },
}
