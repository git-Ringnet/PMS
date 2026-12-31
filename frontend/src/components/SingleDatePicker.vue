<script setup>
import { ref, computed, watch } from 'vue'
import { VueDatePicker } from '@vuepic/vue-datepicker'
import '@vuepic/vue-datepicker/dist/main.css'
import { vi } from 'date-fns/locale'
import { useAuthStore } from '@/stores/auth-store'
import { maskDateInput, resolveDateInputSegmentSelection } from '@/pages/reservation/components/room-info-date-utils'

const authStore = useAuthStore()

const props = defineProps({
  modelValue: {
    type: String,
    default: ''
  },
  minDate: {
    type: [String, Date],
    default: null
  },
  maxDate: {
    type: [String, Date],
    default: null
  },
  startDate: {
    type: [String, Date],
    default: null
  },
  placeholder: {
    type: String,
    default: 'dd/mm/yyyy'
  },
  disabled: {
    type: Boolean,
    default: false
  },
  inputClass: {
    type: String,
    default: ''
  },
  textInputClass: {
    type: String,
    default: ''
  },
  fourDigitYear: {
    type: Boolean,
    default: true
  }
})

const emit = defineEmits(['update:modelValue', 'change'])

// Parse "YYYY-MM-DD" string to Date object
const dateValue = computed({
  get() {
    if (!props.modelValue) return null
    if (props.modelValue instanceof Date) return props.modelValue
    const parts = String(props.modelValue).split('-')
    if (parts.length === 3) {
      const y = parseInt(parts[0], 10)
      const m = parseInt(parts[1], 10) - 1
      const d = parseInt(parts[2], 10)
      return new Date(y, m, d)
    }
    return null
  },
  set(val) {
    if (!val) {
      emit('update:modelValue', '')
      emit('change', '')
      return
    }
    const d = new Date(val)
    if (isNaN(d.getTime())) {
      emit('update:modelValue', '')
      emit('change', '')
      return
    }
    const year = d.getFullYear()
    const month = String(d.getMonth() + 1).padStart(2, '0')
    const day = String(d.getDate()).padStart(2, '0')
    const ymd = `${year}-${month}-${day}`
    emit('update:modelValue', ymd)
    emit('change', ymd)
  }
})

// Parse minDate prop to Date object
const parsedMinDate = computed(() => {
  if (!props.minDate) return null
  if (props.minDate instanceof Date) return props.minDate
  const parts = String(props.minDate).split('-')
  if (parts.length === 3) {
    return new Date(parseInt(parts[0], 10), parseInt(parts[1], 10) - 1, parseInt(parts[2], 10))
  }
  return null
})

// Parse maxDate prop to Date object (inclusive of entire day)
const parsedMaxDate = computed(() => {
  if (!props.maxDate) return null
  if (props.maxDate instanceof Date) {
    const d = new Date(props.maxDate)
    d.setHours(23, 59, 59, 999)
    return d
  }
  const parts = String(props.maxDate).split('-')
  if (parts.length === 3) {
    return new Date(parseInt(parts[0], 10), parseInt(parts[1], 10) - 1, parseInt(parts[2], 10), 23, 59, 59, 999)
  }
  return null
})

// Parse startDate prop or fallback to authStore.systemDate
const parsedStartDate = computed(() => {
  const raw = props.startDate || authStore.systemDate || localStorage.getItem('pms_system_date')
  if (!raw) return null
  if (raw instanceof Date) return raw
  const parts = String(raw).split(/[-\/]/)
  if (parts.length === 3) {
    if (parts[0].length === 4) {
      return new Date(parseInt(parts[0], 10), parseInt(parts[1], 10) - 1, parseInt(parts[2], 10))
    } else {
      return new Date(parseInt(parts[2], 10), parseInt(parts[1], 10) - 1, parseInt(parts[0], 10))
    }
  }
  return null
})

// Ngày hiện tại của PMS = ngày hệ thống (không phải ngày máy tính)
const isSystemToday = (date) => {
  const base = parsedStartDate.value
  if (!base || !date) return false
  const d = new Date(date)
  return d.getFullYear() === base.getFullYear() && d.getMonth() === base.getMonth() && d.getDate() === base.getDate()
}

const formatDateDMY = (dateStr) => {
  if (!dateStr) return ''
  const parts = String(dateStr).split(/[-\/]/)
  if (parts.length === 3) {
    if (parts[0].length === 4) {
      // YYYY-MM-DD
      const year = props.fourDigitYear ? parts[0] : parts[0].slice(-2)
      return `${parts[2].padStart(2, '0')}/${parts[1].padStart(2, '0')}/${year}`
    } else if (parts[2].length === 4) {
      const year = props.fourDigitYear ? parts[2] : parts[2].slice(-2)
      return `${parts[0].padStart(2, '0')}/${parts[1].padStart(2, '0')}/${year}`
    } else if (parts[2].length === 2) {
      if (props.fourDigitYear) {
        const yy = parseInt(parts[2], 10)
        const fullYear = yy >= 50 ? 1900 + yy : 2000 + yy
        return `${parts[0].padStart(2, '0')}/${parts[1].padStart(2, '0')}/${fullYear}`
      }
      return `${parts[0].padStart(2, '0')}/${parts[1].padStart(2, '0')}/${parts[2]}`
    }
  }
  return dateStr
}
const textInput = ref(formatDateDMY(props.modelValue))
const datepickerRef = ref(null)

watch(() => props.modelValue, (newVal) => {
  textInput.value = formatDateDMY(newVal)
})

function parseDateInput(str) {
  if (!str) return ''
  const trimmed = str.trim()
  if (!trimmed) return ''

  // 1. Check DD/MM/YY or DD-MM-YY (only when not fourDigitYear)
  if (!props.fourDigitYear) {
    const twoDigitYearMatch = trimmed.match(/^(\d{1,2})[\/\-\.](\d{1,2})[\/\-\.](\d{2})$/)
    if (twoDigitYearMatch) {
      const day = parseInt(twoDigitYearMatch[1], 10)
      const month = parseInt(twoDigitYearMatch[2], 10)
      const yy = parseInt(twoDigitYearMatch[3], 10)
      if (month >= 1 && month <= 12 && day >= 1 && day <= 31) {
        const year = yy >= 50 ? 1900 + yy : 2000 + yy
        return `${year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`
      }
    }
  }

  // 2. Check DD/MM/YYYY or D/M/YYYY or DD-MM-YYYY
  const slashMatch = trimmed.match(/^(\d{1,2})[\/\-\.](\d{1,2})[\/\-\.](\d{4})$/)
  if (slashMatch) {
    const day = parseInt(slashMatch[1], 10)
    const month = parseInt(slashMatch[2], 10)
    const year = parseInt(slashMatch[3], 10)
    if (month >= 1 && month <= 12 && day >= 1 && day <= 31) {
      return `${year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`
    }
  }

  // 3. Check 6 digits DDMMYY (e.g. 181226) - only when not fourDigitYear
  if (!props.fourDigitYear) {
    const sixDigits = trimmed.match(/^(\d{2})(\d{2})(\d{2})$/)
    if (sixDigits) {
      const day = parseInt(sixDigits[1], 10)
      const month = parseInt(sixDigits[2], 10)
      const yy = parseInt(sixDigits[3], 10)
      if (month >= 1 && month <= 12 && day >= 1 && day <= 31) {
        const year = yy >= 50 ? 1900 + yy : 2000 + yy
        return `${year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`
      }
    }
  }

  // 4. Check 8 digits DDMMYYYY (e.g. 18122026)
  const eightDigits = trimmed.match(/^(\d{2})(\d{2})(\d{4})$/)
  if (eightDigits) {
    const day = parseInt(eightDigits[1], 10)
    const month = parseInt(eightDigits[2], 10)
    const year = parseInt(eightDigits[3], 10)
    if (month >= 1 && month <= 12 && day >= 1 && day <= 31) {
      return `${year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`
    }
  }

  // 5. Check YYYY-MM-DD
  const isoMatch = trimmed.match(/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})$/)
  if (isoMatch) {
    const year = parseInt(isoMatch[1], 10)
    const month = parseInt(isoMatch[2], 10)
    const day = parseInt(isoMatch[3], 10)
    if (month >= 1 && month <= 12 && day >= 1 && day <= 31) {
      return `${year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`
    }
  }

  return null
}

let isDeletingKey = false

function handleKeydown(e) {
  if (e.key === 'Backspace' || e.key === 'Delete') {
    isDeletingKey = true
  } else {
    isDeletingKey = false
  }
}

function handleTextInput(e) {
  if (props.disabled) return
  const isDeleting = (e && e.inputType && e.inputType.startsWith('delete')) || isDeletingKey
  isDeletingKey = false

  const raw = textInput.value || ''
  const masked = maskDateInput(raw, isDeleting, props.fourDigitYear)
  textInput.value = masked
  if (e && e.target && e.target.value !== masked) {
    e.target.value = masked
  }
  const selection = resolveDateInputSegmentSelection(masked, e?.target?.selectionStart, isDeleting, props.fourDigitYear)
  if (selection && e?.target) {
    requestAnimationFrame(() => {
      if (document.activeElement === e.target) e.target.setSelectionRange(selection.start, selection.end)
    })
  }

  const digits = textInput.value.replace(/\D/g, '')
  const requiredLength = props.fourDigitYear ? 8 : 6
  if (digits.length === requiredLength) {
    const parsedYmd = parseDateInput(textInput.value)
    if (parsedYmd) {
      emit('update:modelValue', parsedYmd)
      emit('change', parsedYmd)
    }
  }
}

function handleTextBlur() {
  if (props.disabled) return
  if (!textInput.value || textInput.value.trim() === '') {
    textInput.value = ''
    emit('update:modelValue', '')
    emit('change', '')
    return
  }

  const parsedYmd = parseDateInput(textInput.value)
  if (parsedYmd) {
    textInput.value = formatDateDMY(parsedYmd)
    emit('update:modelValue', parsedYmd)
    emit('change', parsedYmd)
  } else {
    // Revert to current valid modelValue
    textInput.value = formatDateDMY(props.modelValue)
  }
}

function handleClear() {
  if (props.disabled) return
  textInput.value = ''
  emit('update:modelValue', '')
  emit('change', '')
}

function handleInputClick() {
  if (!props.disabled && datepickerRef.value) {
    try {
      datepickerRef.value.openMenu()
    } catch (e) {
      // ignore
    }
  }
}
</script>

<template>
  <div
    class="w-full flex items-center justify-between px-2.5 py-1.5 border border-slate-200 rounded-lg text-xs font-semibold bg-white text-gray-900 transition-colors shadow-2xs"
    :class="[disabled ? 'bg-slate-100 opacity-60 cursor-not-allowed' : 'hover:border-sky-400 focus-within:border-sky-500', inputClass]"
  >
    <input
      type="text"
      v-model="textInput"
      :maxlength="fourDigitYear ? 10 : 8"
      :disabled="disabled"
      :placeholder="placeholder"
      @keydown="handleKeydown"
      @input="handleTextInput"
      @blur="handleTextBlur"
      @keydown.enter.prevent="handleTextBlur"
      @click="handleInputClick"
      class="w-full bg-transparent border-none outline-none text-xs font-semibold text-gray-900 placeholder:text-slate-400 placeholder:font-normal p-0 cursor-pointer"
      :class="[disabled ? 'cursor-not-allowed text-slate-500' : '', textInputClass]"
      autocomplete="off"
    />
    <div class="flex items-center shrink-0 ml-1">
      <button
        v-if="!disabled && modelValue"
        type="button"
        @click.stop="handleClear"
        class="p-0.5 text-slate-400 hover:text-red-500 shrink-0 bg-transparent border-none cursor-pointer flex items-center justify-center transition-colors mr-1"
        title="Xóa ngày"
        aria-label="Xóa ngày"
      >
        <i class="fa-solid fa-xmark" :class="fourDigitYear ? 'text-xs' : 'text-[11px]'"></i>
      </button>
      <VueDatePicker
        ref="datepickerRef"
        v-model="dateValue"
        :start-date="parsedStartDate"
        :locale="vi"
        :enable-time-picker="false"
        :min-date="parsedMinDate"
        :max-date="parsedMaxDate"
        :disabled="disabled"
        :teleport="true"
        auto-apply
        :format="fourDigitYear ? 'dd/MM/yyyy' : 'dd/MM/yy'"
        menu-class-name="custom-datepicker-menu"
        class="custom-single-datepicker shrink-0"
      >
        <template #day="{ day, date }">
          <span class="pms-day" :class="isSystemToday(date) ? 'pms-system-today' : ''">{{ day }}</span>
        </template>
        <template #trigger>
          <button
            type="button"
            :disabled="disabled"
            class="p-0.5 text-slate-400 hover:text-sky-600 shrink-0 bg-transparent border-none cursor-pointer flex items-center justify-center transition-colors"
            :class="disabled ? 'cursor-not-allowed' : ''"
            title="Chọn từ lịch"
          >
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
              <rect x="3" y="4" width="18" height="18" rx="2" ry="2" />
              <line x1="16" y1="2" x2="16" y2="6" />
              <line x1="8" y1="2" x2="8" y2="6" />
              <line x1="3" y1="10" x2="21" y2="10" />
            </svg>
          </button>
        </template>
      </VueDatePicker>
    </div>
  </div>
</template>

<style>
.dp__menu.custom-datepicker-menu {
  border-radius: 12px !important;
  box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.15), 0 8px 10px -6px rgba(0, 0, 0, 0.08) !important;
  border: 1px solid #e2e8f0 !important;
  font-family: inherit !important;
  /* Lịch được teleport ra body: phải nằm trên mọi modal (có modal dùng
     z-[1000000] như Khóa phòng, z-[9999999]), nếu không sẽ bị nền mờ che. */
  z-index: 2147483000 !important;
}

/* Khi teleport, thư viện bọc menu trong .dp--menu-wrapper (z-index 99999).
   Lớp bọc này tạo stacking context riêng nên phải nâng chính nó lên. */
.dp--menu-wrapper {
  z-index: 2147483000 !important;
}

.dp__theme_light {
  --dp-primary-color: #0284c7 !important;
  --dp-hover-color: #f0f9ff !important;
  --dp-hover-text-color: #0369a1 !important;
  --dp-hover-icon-color: #0284c7 !important;
  --dp-primary-text-color: #ffffff !important;
  --dp-secondary-color: #cbd5e1 !important;
  --dp-border-color: #e2e8f0 !important;
  --dp-menu-border-color: #e2e8f0 !important;
}

.custom-datepicker-menu .dp__calendar_header_item {
  font-weight: 700 !important;
  font-size: 11px !important;
  color: #475569 !important;
}

/* Thư viện v14 dùng class dp--*. Bỏ viền "hôm nay" theo ngày máy tính, thay bằng ngày hệ thống */
.dp--cell-inner.dp--today:has(> .pms-day) {
  border-color: transparent;
}

.pms-day {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 100%;
  height: 100%;
  border-radius: 6px;
}

.pms-day.pms-system-today {
  background: #e0f2fe;
  color: #0369a1;
  font-weight: 800;
  box-shadow: inset 0 0 0 1.5px #0284c7;
}

.dp--cell-inner.dp--active .pms-day.pms-system-today {
  background: transparent;
  color: #fff;
  box-shadow: none;
}

.custom-datepicker-menu .dp__cell_inner {
  font-size: 12px !important;
  border-radius: 6px !important;
  font-weight: 600 !important;
}
</style>
