<script setup>
import { computed } from 'vue'
import { ChevronRight } from '@lucide/vue'

defineOptions({ name: 'ReportHeaderMenuTree' })

const props = defineProps({ items: { type: Array, default: () => [] }, depth: { type: Number, default: 0 } })
const emit = defineEmits(['select', 'context'])

// Chỉ cuộn danh sách lá để không cắt menu con đang mở sang ngang.
const isLeafList = computed(() => props.items.every(item => item.type === 'report'))

// Task 586: tự đảo hướng trái/phải và giới hạn chiều cao theo viewport để menu con dài không tràn khung nhìn.
function positionSubmenu(event) {
  const itemEl = event.currentTarget
  const submenuEl = itemEl?.querySelector?.(':scope > .pms-report-submenu')
  if (!submenuEl || typeof window === 'undefined') return

  const pad = 8
  const gap = 4
  const vw = window.innerWidth
  const vh = window.innerHeight
  const itemRect = itemEl.getBoundingClientRect()

  submenuEl.style.left = ''
  submenuEl.style.right = ''
  submenuEl.style.marginLeft = ''
  submenuEl.style.marginRight = ''
  submenuEl.style.maxWidth = ''
  submenuEl.style.top = ''
  submenuEl.style.maxHeight = ''
  submenuEl.style.overflowY = ''

  const subWidth = submenuEl.offsetWidth || submenuEl.getBoundingClientRect().width || 220
  const rightSpace = vw - itemRect.right - gap - pad
  const leftSpace = itemRect.left - gap - pad

  if (subWidth <= rightSpace || rightSpace >= leftSpace) {
    submenuEl.style.left = '100%'
    submenuEl.style.right = 'auto'
    submenuEl.style.marginLeft = `${gap}px`
    submenuEl.style.marginRight = '0'
    if (subWidth > rightSpace) {
      submenuEl.style.maxWidth = `${Math.max(180, Math.floor(rightSpace))}px`
    }
  } else {
    submenuEl.style.right = '100%'
    submenuEl.style.left = 'auto'
    submenuEl.style.marginRight = `${gap}px`
    submenuEl.style.marginLeft = '0'
    if (subWidth > leftSpace) {
      submenuEl.style.maxWidth = `${Math.max(180, Math.floor(leftSpace))}px`
    }
  }

  const availableBelow = Math.floor(vh - itemRect.top - pad)
  const maxAllowedHeight = Math.max(120, Math.min(vh - pad * 2, availableBelow))
  if (submenuEl.classList.contains('pms-report-menu--scrollable')) {
    submenuEl.style.maxHeight = `${Math.min(vh - 64, maxAllowedHeight)}px`
  } else if (submenuEl.scrollHeight > maxAllowedHeight) {
    submenuEl.style.maxHeight = `${maxAllowedHeight}px`
    submenuEl.style.overflowY = 'auto'
  }
}
</script>

<template>
  <div
    class="pms-report-menu"
    :class="[
      depth ? 'pms-report-submenu' : 'pms-report-root',
      { 'pms-report-menu--scrollable': isLeafList }
    ]"
  >
    <div
      v-for="item in items"
      :key="item.type === 'group' ? `${depth}-${item.name}` : item.code"
      class="relative group/report-item"
      @mouseenter="item.type === 'group' && positionSubmenu($event)"
      @focusin="item.type === 'group' && positionSubmenu($event)"
    >
      <button type="button" class="pms-report-menu-item" @click="(event) => { if (item.type === 'report') { event.currentTarget?.blur?.(); emit('select', item) } }" @contextmenu="item.type === 'report' && emit('context', $event, item)">
        <span>{{ item.name }}</span>
        <ChevronRight v-if="item.type === 'group'" class="h-3.5 w-3.5 shrink-0 text-slate-400" />
      </button>
      <ReportHeaderMenuTree
        v-if="item.type === 'group' && item.children?.length"
        :items="item.children"
        :depth="depth + 1"
        class="invisible absolute top-0 left-full z-[110] opacity-0 transition-all duration-150 group-hover/report-item:visible group-hover/report-item:opacity-100 group-focus-within/report-item:visible group-focus-within/report-item:opacity-100"
        @select="emit('select', $event)"
        @context="(event, report) => emit('context', event, report)"
      />
    </div>
  </div>
</template>

<style scoped>
.pms-report-menu { width: max-content; min-width: 220px; max-width: min(560px, calc(100vw - 28px)); border: 1px solid rgb(226 232 240 / .9); border-radius: 8px; background: #fff; padding: 4px; box-shadow: 0 12px 24px rgb(15 23 42 / .16); }
.pms-report-menu--scrollable { max-height: calc(100vh - 64px); overflow-y: auto; overscroll-behavior: contain; }
.pms-report-menu-item { display: flex; width: 100%; align-items: center; justify-content: space-between; gap: 12px; border: 0; border-radius: 6px; background: transparent; padding: 6px 10px; color: #334155; cursor: pointer; font-size: 12px; line-height: 18px; text-align: left; }
.pms-report-menu-item > span { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.pms-report-menu-item:hover { background: #f0f9ff; color: #0369a1; }
.pms-report-submenu { margin-left: 4px; }
</style>
