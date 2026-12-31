<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { CalendarDays, CheckCircle2, X } from '@lucide/vue'
import { addLocalDays, localMonthRange, localQuarterRange, localYearRange } from '@/utils/report-date-range'
import { maskDateInput, resolveDateInputSegmentSelection } from '@/pages/reservation/components/room-info-date-utils'

const props = defineProps({
  startDate: { type: String, default: '' },
  endDate: { type: String, default: '' },
  systemDate: { type: String, default: '' },
  requiredHighlight: { type: Boolean, default: false },
})

const emit = defineEmits(['update:startDate', 'update:endDate', 'change'])

const root = ref(null)
const popup = ref(null)
const open = ref(false)
const popupStyle = ref({})
const preset = ref('today')
const draftStart = ref('')
const draftEnd = ref('')
const startText = ref('')
const endText = ref('')
const calendarTarget = ref(null)
const calendarMonth = ref('')
let isDeletingKey = false

const toYmd = (date) => {
  const year = date.getFullYear()
  const month = String(date.getMonth() + 1).padStart(2, '0')
  const day = String(date.getDate()).padStart(2, '0')
  return `${year}-${month}-${day}`
}

const localToday = () => {
  if (/^\d{4}-\d{2}-\d{2}$/.test(props.systemDate)) return props.systemDate
  return toYmd(new Date())
}

const presets = computed(() => {
  const today = localToday()
  const baseDate = new Date(`${today}T00:00:00`)

  const day = baseDate.getDay()
  const mondayOffset = day === 0 ? -6 : 1 - day
  const weekStart = addLocalDays(today, mondayOffset)
  const previousWeekStart = addLocalDays(weekStart, -7)
  const nextWeekStart = addLocalDays(weekStart, 7)
  const [thisMonthStart, thisMonthEnd] = localMonthRange(today)
  const [previousMonthStart, previousMonthEnd] = localMonthRange(addLocalDays(thisMonthStart, -1))
  const [nextMonthStart, nextMonthEnd] = localMonthRange(addLocalDays(thisMonthEnd, 1))
  const [thisQuarterStart, thisQuarterEnd] = localQuarterRange(today)
  const [previousQuarterStart, previousQuarterEnd] = localQuarterRange(today, -1)
  const [nextQuarterStart, nextQuarterEnd] = localQuarterRange(today, 1)
  const [thisYearStart, thisYearEnd] = localYearRange(today)
  const [previousYearStart, previousYearEnd] = localYearRange(today, -1)
  const [nextYearStart, nextYearEnd] = localYearRange(today, 1)

  return [
    { value: 'today', label: 'Hôm nay', start: today, end: today },
    { value: 'this_week', label: 'Tuần này', start: weekStart, end: addLocalDays(weekStart, 6) },
    { value: 'this_month', label: 'Tháng này', start: thisMonthStart, end: thisMonthEnd },
    { value: 'this_quarter', label: 'Quý này', start: thisQuarterStart, end: thisQuarterEnd },
    { value: 'this_year', label: 'Năm nay', start: thisYearStart, end: thisYearEnd },
    { value: 'tomorrow', label: 'Ngày mai', start: addLocalDays(today, 1), end: addLocalDays(today, 1) },
    { value: 'next_week', label: 'Tuần tiếp theo', start: nextWeekStart, end: addLocalDays(nextWeekStart, 6) },
    { value: 'next_month', label: 'Tháng tiếp theo', start: nextMonthStart, end: nextMonthEnd },
    { value: 'next_quarter', label: 'Quý tiếp theo', start: nextQuarterStart, end: nextQuarterEnd },
    { value: 'next_year', label: 'Năm tiếp theo', start: nextYearStart, end: nextYearEnd },
    { value: 'yesterday', label: 'Hôm qua', start: addLocalDays(today, -1), end: addLocalDays(today, -1) },
    { value: 'previous_week', label: 'Tuần trước', start: previousWeekStart, end: addLocalDays(previousWeekStart, 6) },
    { value: 'previous_month', label: 'Tháng trước', start: previousMonthStart, end: previousMonthEnd },
    { value: 'previous_quarter', label: 'Quý trước', start: previousQuarterStart, end: previousQuarterEnd },
    { value: 'previous_year', label: 'Năm trước', start: previousYearStart, end: previousYearEnd },
    { value: 'custom', label: 'Tùy chỉnh', start: '', end: '' },
  ]
})

const formatDate = (value) => {
  if (!value) return '--/--/----'
  const [year, month, day] = String(value).split('-')
  return year && month && day ? `${day}/${month}/${year}` : value
}

const matchingPreset = () => presets.value.find(item => item.start === props.startDate && item.end === props.endDate)?.value || 'custom'

const displayText = computed(() => {
  const selected = presets.value.find(item => item.value === matchingPreset())
  return selected && selected.value !== 'custom'
    ? selected.label
    : `${formatDate(props.startDate)}  ~  ${formatDate(props.endDate)}`
})

const parseDmyToYmd = (value) => {
  const trimmed = String(value || '').trim()
  let match = trimmed.match(/^(\d{2})\/(\d{2})\/(\d{4})$/)
  if (!match) {
    const digits = trimmed.replace(/\D/g, '')
    if (digits.length === 8) {
      match = [digits, digits.slice(0, 2), digits.slice(2, 4), digits.slice(4, 8)]
    }
  }
  if (!match) return null
  const day = Number(match[1])
  const month = Number(match[2])
  const year = Number(match[3])
  if (month < 1 || month > 12 || day < 1 || day > 31) return null
  const d = new Date(year, month - 1, day)
  if (d.getFullYear() !== year || d.getMonth() !== month - 1 || d.getDate() !== day) return null
  return `${match[3]}-${match[2]}-${match[1]}`
}

const syncDraft = () => {
  draftStart.value = props.startDate || localToday()
  draftEnd.value = props.endDate || draftStart.value
  startText.value = formatDate(draftStart.value)
  endText.value = formatDate(draftEnd.value)
  preset.value = matchingPreset()
}

const selectPreset = () => {
  const item = presets.value.find(option => option.value === preset.value)
  if (!item || item.value === 'custom') return
  draftStart.value = item.start
  draftEnd.value = item.end
  startText.value = formatDate(item.start)
  endText.value = formatDate(item.end)
}

const onDateKeydown = (event) => {
  isDeletingKey = event.key === 'Backspace' || event.key === 'Delete'
}

const onDateInput = (target, event) => {
  const isDeleting = (event?.inputType && event.inputType.startsWith('delete')) || isDeletingKey
  isDeletingKey = false
  const textRef = target === 'start' ? startText : endText
  const masked = maskDateInput(event?.target?.value ?? textRef.value, isDeleting, true)
  textRef.value = masked
  if (event?.target && event.target.value !== masked) {
    event.target.value = masked
  }
  const selection = resolveDateInputSegmentSelection(masked, event?.target?.selectionStart, isDeleting, true)
  if (selection && event?.target) {
    requestAnimationFrame(() => {
      if (document.activeElement === event.target) {
        event.target.setSelectionRange(selection.start, selection.end)
      }
    })
  }
  if (masked.replace(/\D/g, '').length === 8) {
    const ymd = parseDmyToYmd(masked)
    if (ymd) {
      if (target === 'start') {
        draftStart.value = ymd
        if (draftEnd.value && draftStart.value > draftEnd.value) {
          draftEnd.value = draftStart.value
          endText.value = formatDate(draftEnd.value)
        }
      } else {
        draftEnd.value = ymd
        if (draftStart.value && draftEnd.value < draftStart.value) {
          draftStart.value = draftEnd.value
          startText.value = formatDate(draftStart.value)
        }
      }
      markCustomDate()
    }
  }
}

const onDateBlur = (target) => {
  const textRef = target === 'start' ? startText : endText
  const ymd = parseDmyToYmd(textRef.value)
  if (ymd) {
    if (target === 'start') {
      draftStart.value = ymd
      if (draftEnd.value && draftStart.value > draftEnd.value) {
        draftEnd.value = draftStart.value
        endText.value = formatDate(draftEnd.value)
      }
    } else {
      draftEnd.value = ymd
      if (draftStart.value && draftEnd.value < draftStart.value) {
        draftStart.value = draftEnd.value
        startText.value = formatDate(draftStart.value)
      }
    }
    textRef.value = formatDate(ymd)
    markCustomDate()
  } else if (textRef.value.trim() !== '') {
    textRef.value = formatDate(target === 'start' ? draftStart.value : draftEnd.value)
  }
}

const clearDraftDate = (target) => {
  if (target === 'start') {
    draftStart.value = ''
    startText.value = ''
  } else {
    draftEnd.value = ''
    endText.value = ''
  }
  markCustomDate()
}

const markCustomDate = () => {
  preset.value = 'custom'
}

const calendarMonthLabel = computed(() => {
  if (!calendarMonth.value) return ''
  const [year, month] = calendarMonth.value.split('-').map(Number)
  return new Intl.DateTimeFormat('vi-VN', { month: 'long', year: 'numeric' }).format(new Date(year, month - 1, 1))
})

const calendarCells = computed(() => {
  if (!calendarMonth.value) return []
  const [year, month] = calendarMonth.value.split('-').map(Number)
  const firstDay = new Date(year, month - 1, 1).getDay()
  const offset = firstDay === 0 ? 6 : firstDay - 1
  const daysInMonth = new Date(year, month, 0).getDate()
  return [...Array(offset).fill(null), ...Array.from({ length: daysInMonth }, (_, index) => index + 1)]
})

const calendarLeadingCells = computed(() => calendarCells.value.filter(day => day === null))
const calendarDays = computed(() => calendarCells.value.filter(day => day !== null))

const openCalendar = (target) => {
  calendarTarget.value = target
  const value = target === 'start' ? draftStart.value : draftEnd.value
  const normalized = /^\d{4}-\d{2}-\d{2}$/.test(String(value)) ? String(value) : localToday()
  calendarMonth.value = normalized.slice(0, 7)
}

const shiftCalendarMonth = (amount) => {
  const [year, month] = calendarMonth.value.split('-').map(Number)
  const date = new Date(year, month - 1 + amount, 1)
  calendarMonth.value = `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}`
}

const chooseCalendarDay = (day) => {
  if (!day || !calendarTarget.value) return
  const [year, month] = calendarMonth.value.split('-').map(Number)
  const value = `${year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`
  if (calendarTarget.value === 'start') {
    draftStart.value = value
    startText.value = formatDate(value)
    // Dòng 93 Sheet FIX FE: Nếu Từ ngày (from) > Đến ngày (to) -> mặc định chỉnh to = from
    if (draftEnd.value && draftStart.value > draftEnd.value) {
      draftEnd.value = draftStart.value
      endText.value = formatDate(draftEnd.value)
    }
  } else {
    draftEnd.value = value
    endText.value = formatDate(value)
    if (draftStart.value && draftEnd.value < draftStart.value) {
      draftStart.value = draftEnd.value
      startText.value = formatDate(draftStart.value)
    }
  }
  markCustomDate()
  calendarTarget.value = null
}

const isCalendarDaySelected = (day) => {
  if (!calendarTarget.value || !calendarMonth.value || !day) return false
  const [year, month] = calendarMonth.value.split('-').map(Number)
  const value = `${year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`
  return (calendarTarget.value === 'start' ? draftStart.value : draftEnd.value) === value
}

const apply = () => {
  const parsedStart = parseDmyToYmd(startText.value)
  if (parsedStart) draftStart.value = parsedStart
  const parsedEnd = parseDmyToYmd(endText.value)
  if (parsedEnd) draftEnd.value = parsedEnd
  if (!draftStart.value || !draftEnd.value) return
  // Dòng 93 Sheet FIX FE: Nếu Từ ngày > Đến ngày -> to = from
  if (draftStart.value > draftEnd.value) {
    draftEnd.value = draftStart.value
    endText.value = formatDate(draftEnd.value)
  }
  emit('update:startDate', draftStart.value)
  emit('update:endDate', draftEnd.value)
  emit('change', { start: draftStart.value, end: draftEnd.value })
  open.value = false
}

const updatePopupPosition = () => {
  const rect = root.value?.getBoundingClientRect()
  if (!rect) return

  const popupWidth = 320
  const viewportPadding = 8
  popupStyle.value = {
    left: `${Math.max(viewportPadding, Math.min(rect.left, window.innerWidth - popupWidth - viewportPadding))}px`,
    top: `${rect.bottom + 6}px`,
  }
}

const toggle = async () => {
  open.value = !open.value
  if (open.value) {
    await nextTick()
    updatePopupPosition()
  }
}

const onDocumentClick = (event) => {
  if (root.value?.contains(event.target) || popup.value?.contains(event.target)) return
  open.value = false
}

const onKeyDown = (event) => {
  if (event.key === 'Escape') open.value = false
}

watch(() => [props.startDate, props.endDate, props.systemDate], syncDraft, { immediate: true })
watch(open, async (isOpen) => {
  if (!isOpen) return
  await nextTick()
  updatePopupPosition()
})
onMounted(() => {
  document.addEventListener('click', onDocumentClick)
  window.addEventListener('keydown', onKeyDown)
  window.addEventListener('resize', updatePopupPosition)
  window.addEventListener('scroll', updatePopupPosition, true)
})
onBeforeUnmount(() => {
  document.removeEventListener('click', onDocumentClick)
  window.removeEventListener('keydown', onKeyDown)
  window.removeEventListener('resize', updatePopupPosition)
  window.removeEventListener('scroll', updatePopupPosition, true)
})
</script>

<template>
  <div ref="root" class="relative mt-1">
    <button type="button" class="flex w-full items-center justify-between rounded-lg border border-slate-200 bg-white px-3 py-2 text-left text-xs font-medium text-slate-700 hover:border-sky-300" :class="requiredHighlight ? 'input-required' : ''" :aria-expanded="open" @click="toggle">
      <span class="truncate">{{ displayText }}</span>
      <CalendarDays class="h-4 w-4 shrink-0 cursor-pointer text-sky-400" title="Mở bộ chọn ngày" @click.stop="open ? (open = false) : toggle()" />
    </button>

    <Teleport to="body">
    <div v-if="open" ref="popup" class="fixed z-[1000] w-[320px] rounded-lg border border-slate-300 bg-white p-3 shadow-xl" :style="popupStyle" @click.stop>
      <label class="block text-xs font-semibold text-[#000000D9]">
        Phạm vi ngày
        <select v-model="preset" class="mt-1 h-8 w-full rounded-lg border border-slate-200 bg-white px-3 text-xs font-normal text-[#000000D9]" @change="selectPreset">
          <option v-for="item in presets" :key="item.value" :value="item.value">{{ item.label }}</option>
        </select>
      </label>

      <div class="mt-3 grid grid-cols-2 gap-2">
        <div class="text-xs font-semibold text-[#000000D9]">Từ ngày
          <div class="mt-1 flex h-8 items-center gap-1 rounded-lg border border-slate-200 bg-white px-2 focus-within:border-sky-400">
            <input
              :value="startText"
              type="text"
              inputmode="numeric"
              maxlength="10"
              placeholder="dd/mm/yyyy"
              class="min-w-0 flex-1 border-none bg-transparent text-xs font-normal text-[#000000D9] placeholder:text-[#A8B0BF] focus:outline-none"
              @keydown="onDateKeydown"
              @keydown.enter.prevent="apply"
              @input="onDateInput('start', $event)"
              @blur="onDateBlur('start')"
            />
            <button v-if="startText" type="button" class="shrink-0 border-none bg-transparent p-0.5 text-slate-400 hover:text-slate-600" title="Xóa ngày bắt đầu" aria-label="Xóa ngày bắt đầu" @click.stop="clearDraftDate('start')"><X class="h-3 w-3" /></button>
            <button type="button" class="shrink-0 border-none bg-transparent p-0.5 text-sky-500 hover:text-sky-600" title="Chọn ngày từ lịch" @click.stop="openCalendar('start')"><CalendarDays class="h-4 w-4" /></button>
          </div>
        </div>
        <div class="text-xs font-semibold text-[#000000D9]">Đến ngày
          <div class="mt-1 flex h-8 items-center gap-1 rounded-lg border border-slate-200 bg-white px-2 focus-within:border-sky-400">
            <input
              :value="endText"
              type="text"
              inputmode="numeric"
              maxlength="10"
              placeholder="dd/mm/yyyy"
              class="min-w-0 flex-1 border-none bg-transparent text-xs font-normal text-[#000000D9] placeholder:text-[#A8B0BF] focus:outline-none"
              @keydown="onDateKeydown"
              @keydown.enter.prevent="apply"
              @input="onDateInput('end', $event)"
              @blur="onDateBlur('end')"
            />
            <button v-if="endText" type="button" class="shrink-0 border-none bg-transparent p-0.5 text-slate-400 hover:text-slate-600" title="Xóa ngày kết thúc" aria-label="Xóa ngày kết thúc" @click.stop="clearDraftDate('end')"><X class="h-3 w-3" /></button>
            <button type="button" class="shrink-0 border-none bg-transparent p-0.5 text-sky-500 hover:text-sky-600" title="Chọn ngày từ lịch" @click.stop="openCalendar('end')"><CalendarDays class="h-4 w-4" /></button>
          </div>
        </div>
      </div>

      <div v-if="calendarTarget" class="mt-2 rounded-lg border border-slate-200 bg-white p-2 shadow-lg" @click.stop>
        <div class="mb-2 flex items-center justify-between">
          <button type="button" class="rounded border-none bg-transparent px-2 py-1 text-slate-500 hover:bg-slate-100" @click="shiftCalendarMonth(-1)">‹</button>
          <span class="text-xs font-bold capitalize text-slate-700">{{ calendarMonthLabel }}</span>
          <button type="button" class="rounded border-none bg-transparent px-2 py-1 text-slate-500 hover:bg-slate-100" @click="shiftCalendarMonth(1)">›</button>
        </div>
        <div class="mb-1 grid grid-cols-7 text-center text-xs font-semibold text-slate-500"><span v-for="day in ['T2','T3','T4','T5','T6','T7','CN']" :key="day">{{ day }}</span></div>
        <div class="grid grid-cols-7 gap-1 text-center text-xs">
          <span v-for="(day, index) in calendarLeadingCells" :key="`${calendarMonth}-empty-${index}`" class="h-7"></span>
          <button v-for="day in calendarDays" :key="day" type="button" class="h-7 rounded border-none bg-transparent text-slate-700 hover:bg-sky-100" :class="isCalendarDaySelected(day) ? '!bg-sky-500 !text-white' : ''" @click="chooseCalendarDay(day)">{{ day }}</button>
        </div>
      </div>

      <div class="mt-3 flex justify-end border-t border-slate-200 pt-3">
        <button type="button" class="inline-flex items-center gap-2 rounded-lg border-none bg-blue-500 px-4 py-2 text-xs font-bold text-white hover:bg-blue-600" @click="apply">
          <CheckCircle2 class="h-4 w-4" /> Áp dụng
        </button>
      </div>
    </div>
    </Teleport>
  </div>
</template>
